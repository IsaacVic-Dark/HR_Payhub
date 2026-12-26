<?php

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Services\DB;
use App\Services\LoanPolicy;

/**
 * Third-party (bank / SACCO) check-off loans. Stored in `loans` with
 * loan_source = 'check_off'. balance_remaining is what payroll still has to
 * remit (monthly deduction x months), so it includes the lender's interest.
 *
 * pending -> approved -> repaid | stopped, or pending -> rejected
 */
class CheckoffLoanController
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** POST (multipart) /organizations/{org_id}/loans/check-off */
    public function store(int $orgId): mixed
    {
        $path = null;
        try {
            $user = $this->user($orgId);
            if (!$user) return $this->fail('Access denied', 403);

            $employeeId = $user['user_type'] === 'employee'
                ? (int) (AuthMiddleware::getCurrentEmployee()['id'] ?? 0)
                : (int) ($_POST['employee_id'] ?? 0);

            $employee = DB::raw(
                "SELECT id FROM employees WHERE id = :e AND organization_id = :o AND status IN ('active','on_probation')",
                [':e' => $employeeId, ':o' => $orgId]
            );
            if (empty($employee)) return $this->fail('Active employee not found', 404);

            $terms = $this->terms($_POST);
            if (is_string($terms)) return $this->fail($terms);

            $lender = trim($_POST['lender_name'] ?? '');
            $start  = $_POST['start_date'] ?? '';
            if ($lender === '' || mb_strlen($lender) > 120) return $this->fail("Enter the lender's name");
            $date = \DateTime::createFromFormat('Y-m-d', $start);
            if (!$date || $date->format('Y-m-d') !== $start) return $this->fail('Enter a valid start date');
            if ($this->duplicate($orgId, $lender, $terms['number'])) {
                return $this->fail('This loan number is already recorded for this lender', 409);
            }

            $percent = LoanPolicy::settings($orgId)['max_percent'];
            $problem = LoanPolicy::check($employeeId, $terms['monthly'], $percent, null, true);
            if ($problem) return $this->fail($problem['message'], 422, ['max_monthly_deduction' => $problem['max']]);

            $file = $_FILES['form'] ?? null;
            if (!$file || $file['error'] !== UPLOAD_ERR_OK) return $this->fail('Attach the check-off form');
            if ($file['size'] > self::MAX_BYTES) return $this->fail('The form must be 5 MB or smaller');
            $ext = self::TYPES[(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])] ?? null;
            if (!$ext) return $this->fail('The form must be a PDF, JPG or PNG');

            $name = bin2hex(random_bytes(20)) . '.' . $ext;
            $path = $this->storageDir() . '/' . $name;
            if (!move_uploaded_file($file['tmp_name'], $path)) return $this->fail('Could not save the form', 500);

            DB::table('loans')->insert([
                'organization_id'       => $orgId,
                'employee_id'           => $employeeId,
                'config_id'             => $this->configId($orgId),
                'loan_source'           => 'check_off',
                'lender_name'           => $lender,
                'lender_loan_number'    => $terms['number'],
                'amount'                => $terms['amount'],
                'monthly_deduction'     => $terms['monthly'],
                'instalment_count'      => $terms['months'],
                'balance_remaining'     => $terms['total'],
                'total_repaid'          => 0,
                'interest_method'       => 'none',
                'max_deduction_percent' => $percent,
                'start_date'            => $start,
                'form_path'             => $name,
                'status'                => 'pending',
            ]);

            return responseJson(success: true, data: ['loan_id' => DB::lastInsertId()], message: 'Check-off loan sent for admin approval', code: 201);
        } catch (\Exception $e) {
            if ($path && is_file($path)) unlink($path);
            error_log('Check-off store error: ' . $e->getMessage());
            return $this->fail('Failed to save the check-off loan', 500);
        }
    }

    public function approve(int $orgId, int $loanId): mixed
    {
        $loan = $this->find($orgId, $loanId);
        $user = $this->user($orgId);
        if (!$loan || !$user) return $this->fail('Loan not found', 404);
        if ($loan->status !== 'pending') return $this->fail('Only pending loans can be approved');

        $problem = LoanPolicy::check((int) $loan->employee_id, (float) $loan->monthly_deduction, (float) $loan->max_deduction_percent, $loanId, true);
        if ($problem) return $this->fail($problem['message'], 422, ['max_monthly_deduction' => $problem['max']]);

        DB::table('loans')->update(['status' => 'approved', 'approved_by' => $user['id'], 'approved_at' => date('Y-m-d H:i:s')], 'id', $loanId);
        return $this->ok('Check-off loan approved');
    }

    public function reject(int $orgId, int $loanId): mixed
    {
        $loan = $this->find($orgId, $loanId);
        $user = $this->user($orgId);
        $reason = $this->reason();
        if (!$loan || !$user) return $this->fail('Loan not found', 404);
        if ($loan->status !== 'pending') return $this->fail('Only pending loans can be rejected');
        if ($reason === '') return $this->fail('Give a reason');

        DB::table('loans')->update([
            'status' => 'rejected', 'rejected_by' => $user['id'], 'rejected_at' => date('Y-m-d H:i:s'), 'rejection_reason' => $reason,
        ], 'id', $loanId);
        return $this->ok('Check-off loan rejected');
    }

    /** New instalment, months left or top-up. `months` counts from now. */
    public function update(int $orgId, int $loanId): mixed
    {
        $loan = $this->find($orgId, $loanId);
        $user = $this->user($orgId);
        $data = $this->body();
        $reason = $this->reason();
        if (!$loan || !$user) return $this->fail('Loan not found', 404);
        if (!in_array($loan->status, ['pending', 'approved'])) return $this->fail('This loan can no longer be edited');
        if ($reason === '') return $this->fail('Give a reason');

        $terms = $this->terms($data);
        if (is_string($terms)) return $this->fail($terms);
        if ($this->duplicate($orgId, $loan->lender_name, $terms['number'], $loanId)) {
            return $this->fail('This loan number is already recorded for this lender', 409);
        }
        $problem = LoanPolicy::check((int) $loan->employee_id, $terms['monthly'], (float) $loan->max_deduction_percent, $loanId, true);
        if ($problem) return $this->fail($problem['message'], 422, ['max_monthly_deduction' => $problem['max']]);

        DB::table('loans')->update([
            'lender_loan_number' => $terms['number'],
            'amount'             => $terms['amount'],
            'monthly_deduction'  => $terms['monthly'],
            'instalment_count'   => $terms['months'],
            'balance_remaining'  => $terms['total'],
            'arrears'            => 0,
            'change_reason'      => $reason,
            'changed_by'         => $user['id'],
            'changed_at'         => date('Y-m-d H:i:s'),
        ], 'id', $loanId);
        return $this->ok('Check-off loan updated');
    }

    /** Early settlement or cancellation by the lender. */
    public function stop(int $orgId, int $loanId): mixed
    {
        $loan = $this->find($orgId, $loanId);
        $user = $this->user($orgId);
        $reason = $this->reason();
        if (!$loan || !$user) return $this->fail('Loan not found', 404);
        if ($loan->status !== 'approved') return $this->fail('Only active loans can be stopped');
        if ($reason === '') return $this->fail('Give a reason');

        DB::table('loans')->update([
            'status' => 'stopped', 'change_reason' => $reason, 'changed_by' => $user['id'], 'changed_at' => date('Y-m-d H:i:s'),
        ], 'id', $loanId);
        return $this->ok('Deductions stopped');
    }

    /** The uploaded form: admin, HR manager or the employee concerned. */
    public function form(int $orgId, int $loanId): mixed
    {
        $user = $this->user($orgId);
        $loan = $this->find($orgId, $loanId);
        $mine = (int) (AuthMiddleware::getCurrentEmployee()['id'] ?? 0);
        if (!$user || !$loan || !$loan->form_path) return $this->fail('Form not found', 404);
        if (!in_array($user['user_type'], ['admin', 'hr_manager']) && (int) $loan->employee_id !== $mine) {
            return $this->fail('Access denied', 403);
        }

        $path = $this->storageDir() . '/' . basename($loan->form_path);
        if (!is_file($path)) return $this->fail('Form not found', 404);

        header('Content-Type: ' . (new \finfo(FILEINFO_MIME_TYPE))->file($path));
        header('Content-Disposition: inline; filename="check-off-form-' . $loanId . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function terms(array $data): array|string
    {
        $number  = trim((string) ($data['loan_number'] ?? ''));
        $amount  = round((float) ($data['amount'] ?? 0), 2);
        $monthly = round((float) ($data['monthly_deduction'] ?? 0), 2);
        $months  = filter_var($data['months'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 240]]);

        if ($number === '' || mb_strlen($number) > 60) return 'Enter the loan number';
        if ($amount <= 0) return 'Enter the loan amount';
        if ($monthly <= 0) return 'Enter the monthly deduction';
        if ($months === false) return 'Enter the number of months (1 to 240)';

        return compact('number', 'amount', 'monthly', 'months') + ['total' => round($monthly * $months, 2)];
    }

    private function duplicate(int $orgId, string $lender, string $number, int $exclude = 0): bool
    {
        return !empty(DB::raw(
            "SELECT id FROM loans WHERE organization_id = :o AND loan_source = 'check_off'
               AND lender_name = :l AND lender_loan_number = :n AND status <> 'rejected' AND id <> :x LIMIT 1",
            [':o' => $orgId, ':l' => $lender, ':n' => $number, ':x' => $exclude]
        ));
    }

    /** `loans.config_id` is required, so each organisation gets one hidden check-off type. */
    private function configId(int $orgId): int
    {
        DB::raw(
            "INSERT IGNORE INTO organization_configs (organization_id, config_type, name, settings, status, is_active)
             VALUES (:o, 'loan', 'Check-off Loan', :s, 'approved', 1)",
            [':o' => $orgId, ':s' => json_encode(['check_off' => true])]
        );

        return (int) DB::raw(
            "SELECT id FROM organization_configs WHERE organization_id = :o AND config_type = 'loan' AND name = 'Check-off Loan'",
            [':o' => $orgId]
        )[0]->id;
    }

    private function storageDir(): string
    {
        $dir = rtrim($_ENV['CHECKOFF_STORAGE_PATH'] ?? dirname(BASE_PATH) . '/private/checkoff-forms', '/\\');
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        if (!is_file($dir . '/.htaccess')) file_put_contents($dir . '/.htaccess', "Require all denied\n");

        return $dir;
    }

    private function user(int $orgId): ?array
    {
        $user = AuthMiddleware::getCurrentUser();
        return $user && (int) $user['organization_id'] === $orgId ? $user : null;
    }

    private function find(int $orgId, int $loanId): ?object
    {
        return DB::raw(
            "SELECT * FROM loans WHERE id = :id AND organization_id = :o AND loan_source = 'check_off'",
            [':id' => $loanId, ':o' => $orgId]
        )[0] ?? null;
    }

    private function body(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    private function reason(): string
    {
        return trim((string) ($this->body()['reason'] ?? ''));
    }

    private function ok(string $message): mixed
    {
        return responseJson(success: true, data: null, message: $message);
    }

    private function fail(string $message, int $code = 400, mixed $data = null): mixed
    {
        return responseJson(success: false, data: $data, message: $message, code: $code);
    }
}
