<?php

namespace App\Services;

/**
 * Employer loan limits (Employment Act s.19) and payroll recovery.
 *
 * A loan instalment may not exceed the company threshold (at most 50%) of the
 * wages left after other deductions, and total deductions may not exceed two
 * thirds of wages. Loans are what gets reduced when the limit is reached.
 */
class LoanPolicy
{
    public const LEGAL_MAX_PERCENT = 50.0;

    private const OPEN_STATUSES = "'pending','validated','manager_approved','hr_approved','finance_approved','approved','active'";

    public static function settings(int $orgId): array
    {
        $row = DB::raw(
            'SELECT loans_enabled, loan_max_deduction_percent FROM organizations WHERE id = :id',
            [':id' => $orgId]
        )[0] ?? null;

        return [
            'enabled' => (bool) ($row->loans_enabled ?? true),
            'max_percent' => min(self::LEGAL_MAX_PERCENT, (float) ($row->loan_max_deduction_percent ?? self::LEGAL_MAX_PERCENT)),
        ];
    }

    /**
     * @param float $wages Cash pay for the month (no reimbursements or advance payouts)
     * @param float $net   What is left after every deduction except loans
     */
    public static function room(float $wages, float $net, float $percent): float
    {
        $percent = min($percent, self::LEGAL_MAX_PERCENT);
        $byPercent = $net * $percent / 100;
        $byTwoThirds = $wages * 2 / 3 - ($wages - $net);

        return max(0.0, floor(min($byPercent, $byTwoThirds) * 100) / 100);
    }

    /** Wages and net-before-loans from the latest payroll record, or null. */
    public static function currentPay(int $employeeId): ?array
    {
        $row = DB::raw(
            "SELECT pd.id, pd.gross_pay, pd.net_pay, pd.advance_payout,
                    pd.taxable_reimbursement, pd.nontaxable_reimbursement
               FROM payrun_details pd
               JOIN payruns pr ON pr.id = pd.payrun_id
              WHERE pd.employee_id = :emp AND pr.deleted_at IS NULL AND pr.payrun_type = 'regular'
              ORDER BY (pr.status = 'finalized') DESC, pr.pay_period_end DESC, pd.id DESC
              LIMIT 1",
            [':emp' => $employeeId]
        )[0] ?? null;
        if (!$row) return null;

        $loans = DB::raw(
            "SELECT COALESCE(SUM(pd.amount), 0) AS total
               FROM payrun_deductions pd
               JOIN organization_configs oc ON oc.id = pd.config_id
              WHERE pd.payrun_detail_id = :id AND oc.config_type = 'loan'",
            [':id' => $row->id]
        )[0]->total ?? 0;

        $notWages = (float) $row->taxable_reimbursement + (float) $row->nontaxable_reimbursement
            + (float) $row->advance_payout;

        return [
            'wages' => (float) $row->gross_pay - $notWages,
            'net' => (float) $row->net_pay + (float) $loans - $notWages,
        ];
    }

    /** Largest monthly instalment a new (or the given) loan may have; null without payroll data. */
    public static function maxInstalment(int $employeeId, float $percent, ?int $excludeLoanId = null, bool $checkOff = false): ?float
    {
        $pay = self::currentPay($employeeId);
        if (!$pay) return null;

        $committed = fn(string $source) => self::committed($employeeId, $source, $excludeLoanId);

        if ($checkOff) {
            return max(0.0, round(self::room($pay['wages'], $pay['net'], $percent) - $committed('check_off'), 2));
        }

        // Check-off comes out first, so the employer limit is worked out on what is left.
        $room = self::room($pay['wages'], $pay['net'] - $committed('check_off'), $percent);

        return max(0.0, round($room - $committed('employer'), 2));
    }

    private static function committed(int $employeeId, string $source, ?int $excludeLoanId): float
    {
        $params = [':emp' => $employeeId, ':source' => $source];
        $exclude = '';
        if ($excludeLoanId) {
            $exclude = ' AND id <> :loan';
            $params[':loan'] = $excludeLoanId;
        }

        return (float) (DB::raw(
            "SELECT COALESCE(SUM(monthly_deduction), 0) AS total FROM loans
              WHERE employee_id = :emp AND loan_source = :source
                AND status IN (" . self::OPEN_STATUSES . ")$exclude",
            $params
        )[0]->total ?? 0);
    }

    /** Ceiling for check-off: the two-thirds rule only. */
    public static function headroom(float $wages, float $net): float
    {
        return max(0.0, floor(min($net, $wages * 2 / 3 - ($wages - $net)) * 100) / 100);
    }

    /** Error message when the instalment is not allowed, otherwise null. */
    public static function check(int $employeeId, float $monthly, float $percent, ?int $excludeLoanId = null, bool $checkOff = false): ?array
    {
        if ($monthly <= 0) {
            return ['message' => 'Enter a monthly deduction.', 'max' => self::maxInstalment($employeeId, $percent, $excludeLoanId, $checkOff)];
        }
        $max = self::maxInstalment($employeeId, $percent, $excludeLoanId, $checkOff);
        if ($max === null) {
            return ['message' => 'There is no payroll record for this employee yet, so affordability cannot be checked.', 'max' => null];
        }
        if ($monthly > $max + 0.001) {
            return [
                'message' => 'Monthly deduction is above the limit. The maximum allowed is ' . number_format($max, 2) . '.',
                'max' => $max,
            ];
        }
        return null;
    }

    // ── Payroll ──────────────────────────────────────────────────────────────

    /**
     * Check-off first (order of admin approval), capped by the two-thirds rule.
     * Employer loans then take what is left (oldest first), each keeping the
     * percentage that applied when it was made.
     */
    public static function plan(int $employeeId, string $periodEnd, float $wages, float $net): array
    {
        $loans = DB::raw(
            "SELECT id, config_id, monthly_deduction, balance_remaining, arrears,
                    interest_rate, interest_method, max_deduction_percent,
                    loan_source, lender_name, lender_loan_number
               FROM loans
              WHERE employee_id = :emp AND status IN ('approved','active')
                AND balance_remaining > 0 AND start_date <= :end
              ORDER BY (loan_source = 'check_off') DESC,
                       IF(loan_source = 'check_off', approved_at, start_date), id",
            [':emp' => $employeeId, ':end' => $periodEnd]
        );

        $items = [];
        $taken = 0.0;      // employer loans
        $checkOff = 0.0;
        foreach ($loans as $loan) {
            $monthly = (float) ($loan->monthly_deduction ?? 0);
            if ($monthly <= 0) continue;

            $balance = (float) $loan->balance_remaining;
            $interest = $loan->interest_method === 'reducing'
                ? round($balance * (float) $loan->interest_rate / 1200, 2)
                : 0.0;
            $due = min($monthly + (float) $loan->arrears, $balance + $interest);

            $percent = (float) ($loan->max_deduction_percent ?? self::LEGAL_MAX_PERCENT);
            $isCheckOff = $loan->loan_source === 'check_off';
            $room = $isCheckOff
                ? self::headroom($wages, $net) - $checkOff
                : self::room($wages, $net - $checkOff, $percent) - $taken;
            $amount = round(min($due, max(0.0, $room)), 2);
            if ($isCheckOff) $checkOff += $amount;
            else $taken += $amount;

            $items[] = [
                'loan_id' => (int) $loan->id,
                'config_id' => (int) $loan->config_id,
                'amount' => $amount,
                'interest' => $interest,
                'shortfall' => round($due - $amount, 2),
                'label' => $isCheckOff ? "Check-off: {$loan->lender_name} ({$loan->lender_loan_number})" : null,
            ];
        }

        return ['total' => round($taken + $checkOff, 2), 'items' => $items];
    }

    public static function savePlan(int $detailId, array $items): void
    {
        DB::raw('DELETE FROM loan_deductions WHERE payrun_detail_id = :id AND applied_at IS NULL', [':id' => $detailId]);
        foreach ($items as $item) {
            DB::table('loan_deductions')->insert([
                'payrun_detail_id' => $detailId,
                'loan_id' => $item['loan_id'],
                'amount' => $item['amount'],
                'interest' => $item['interest'],
                'shortfall' => $item['shortfall'],
            ]);
        }
    }

    /** Called inside the finalize transaction: update balances and record repayments. */
    public static function applyRecoveries(int $orgId, int $payrunId, int $userId, string $paidOn): void
    {
        $rows = DB::raw(
            "SELECT ld.*, l.employee_id, l.balance_remaining, l.total_repaid, l.status
               FROM loan_deductions ld
               JOIN payrun_details pd ON pd.id = ld.payrun_detail_id
               JOIN loans l ON l.id = ld.loan_id
              WHERE pd.payrun_id = :payrun AND l.organization_id = :org AND ld.applied_at IS NULL",
            [':payrun' => $payrunId, ':org' => $orgId]
        );

        foreach ($rows as $row) {
            $amount = (float) $row->amount;
            $balance = max(0.0, round((float) $row->balance_remaining + (float) $row->interest - $amount, 2));

            DB::table('loans')->update([
                'balance_remaining' => $balance,
                'total_repaid' => round((float) $row->total_repaid + $amount, 2),
                'arrears' => min($balance, (float) $row->shortfall),
                'status' => $balance <= 0 ? 'repaid' : ($row->status === 'stopped' ? 'stopped' : 'approved'),
            ], 'id', $row->loan_id);

            if ($amount > 0) {
                DB::table('loan_repayments')->insert([
                    'loan_id' => $row->loan_id,
                    'organization_id' => $orgId,
                    'employee_id' => $row->employee_id,
                    'payrun_id' => $payrunId,
                    'amount' => $amount,
                    'balance_after' => $balance,
                    'repayment_date' => $paidOn,
                    'method' => 'payroll_deduction',
                    'notes' => (float) $row->interest > 0 ? 'Interest charged: ' . $row->interest : null,
                    'recorded_by' => $userId,
                ]);
            }

            DB::raw('UPDATE loan_deductions SET applied_at = NOW() WHERE id = :id', [':id' => $row->id]);
        }
    }
}
