<?php
// app/Controllers/P9Controller.php

namespace App\Controllers;

use App\Services\DB;
use App\Services\P9Builder;
use App\Middleware\AuthMiddleware;

/**
 * P9 tax deduction cards. Figures come from App\Services\P9Builder.
 * p9forms.monthly_data holds the whole card as saved; sent/filed versions
 * are archived in p9form_versions before an amendment replaces them.
 */
class P9Controller
{
    // =========================================================================
    // PUBLIC ENDPOINTS
    // =========================================================================

    /**
     * GET /api/v1/organizations/{org_id}/p9-forms
     *
     * Paginated list of P9 forms for an organisation.
     * Query params: year, employee_id, department_id, status, page, per_page
     *
     * Role scoping: employees see only their own records.
     */
    public function index($org_id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }
            if (!$this->orgExists((int)$org_id)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Organization not found',
                    code: 404
                );
            }

            // ── Pagination ───────────────────────────────────────────────────
            $page    = max(1, (int)($_GET['page']    ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 15)));
            $offset  = ($page - 1) * $perPage;

            // ── Filters ──────────────────────────────────────────────────────
            $year         = isset($_GET['year'])          ? (int)$_GET['year']          : null;
            $employeeId   = isset($_GET['employee_id'])   ? (int)$_GET['employee_id']   : null;
            $departmentId = isset($_GET['department_id']) ? (int)$_GET['department_id'] : null;
            $status       = $_GET['status'] ?? null;

            $errors = [];
            if ($year && ($year < 2000 || $year > (int)date('Y'))) {
                $errors['year'] = 'Year must be between 2000 and the current year';
            }
            if ($status && !in_array($status, ['generated', 'sent', 'filed'])) {
                $errors['status'] = 'Status must be one of: generated, sent, filed';
            }
            if (!empty($errors)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Validation failed',
                    code: 400,
                    errors: $errors
                );
            }

            // ── Role-based scoping ───────────────────────────────────────────
            $currentUser     = AuthMiddleware::getCurrentUser();
            $currentEmployee = AuthMiddleware::getCurrentEmployee();

            // p9forms uses no-underscore column names: organizationid, employeeid, year
            $conditions  = ['p9.organizationid = :org_id'];
            $params      = [':org_id' => $org_id];
            $countParams = [':org_id' => $org_id];

            if ($currentUser['user_type'] === 'employee') {
                $conditions[]               = 'p9.employeeid = :scoped_emp';
                $params[':scoped_emp']      = $currentEmployee['id'];
                $countParams[':scoped_emp'] = $currentEmployee['id'];
            }
            if ($currentUser['user_type'] === 'department_manager') {
                $conditions[] = '(emp.reports_to = :manager OR emp.id = :self)';
                foreach ([':manager', ':self'] as $key) {
                    $params[$key] = $countParams[$key] = $currentEmployee['id'];
                }
            }
            if ($year) {
                $conditions[]         = 'p9.year = :year';
                $params[':year']      = $year;
                $countParams[':year'] = $year;
            }
            if ($employeeId && $currentUser['user_type'] !== 'employee') {
                $conditions[]               = 'p9.employeeid = :filter_emp';
                $params[':filter_emp']      = $employeeId;
                $countParams[':filter_emp'] = $employeeId;
            }
            if ($departmentId) {
                $conditions[]            = 'emp.department_id = :dept_id';
                $params[':dept_id']      = $departmentId;
                $countParams[':dept_id'] = $departmentId;
            }
            if ($status) {
                $conditions[]           = 'p9.status = :status';
                $params[':status']      = $status;
                $countParams[':status'] = $status;
            }

            $where = 'WHERE ' . implode(' AND ', $conditions);

            // ── Total count ───────────────────────────────────────────────────
            $total = (int)(DB::raw(
                "SELECT COUNT(*) AS total
                 FROM p9forms p9
                 INNER JOIN employees emp ON emp.id = p9.employeeid
                 $where",
                $countParams
            )[0]->total ?? 0);

            // ── Fetch page ────────────────────────────────────────────────────
            $params[':limit']  = $perPage;
            $params[':offset'] = $offset;

            $rows = DB::raw(
                "SELECT
                    p9.id,
                    p9.organizationid,
                    p9.employeeid,
                    p9.year,
                    p9.p9number,
                    p9.employee_pin,
                    p9.total_basic_salary,
                    p9.total_gross_pay,
                    p9.total_taxable_pay,
                    p9.total_paye,
                    p9.status,
                    p9.pdfpath,
                    p9.generatedat,
                    p9.version,
                    emp.employee_number,
                    CONCAT(emp.firstname, ' ', emp.surname) AS employee_name,
                    d.name                               AS department_name
                 FROM p9forms p9
                 INNER JOIN employees   emp ON emp.id = p9.employeeid
                 LEFT  JOIN departments d   ON d.id   = emp.department_id
                 $where
                 ORDER BY p9.year DESC, emp.surname ASC
                 LIMIT :limit OFFSET :offset",
                $params
            );

            return responseJson(
                success: true,
                data: [
                    'p9_forms'   => $rows,
                    'pagination' => [
                        'total'        => $total,
                        'per_page'     => $perPage,
                        'current_page' => $page,
                        'last_page'    => (int)ceil($total / $perPage),
                    ],
                ],
                message: 'P9 forms retrieved successfully',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 index error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to retrieve P9 forms: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * GET /api/v1/organizations/{org_id}/p9-forms/{id}
     *
     * Single P9 form with decoded monthly_data breakdown.
     * monthly_data is returned as a parsed array, not a raw JSON string.
     */
    public function show($org_id = null, $id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $p9 = $this->fetchP9WithMonthlyData((int)$org_id, (int)$id);
            if (!$p9 || !$this->canView((int)$org_id, (int)$p9['p9_form']->employeeid)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'P9 form not found',
                    code: 404
                );
            }

            return responseJson(
                success: true,
                data: $p9,
                message: 'P9 form retrieved successfully',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 show error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to retrieve P9 form: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/organizations/{org_id}/p9-forms/generate
     *
     * Generate (or regenerate) P9 forms from finalized payrun_details.
     *
     * Body (JSON):
     *   year          int      required
     *   employee_ids  int[]    optional — omit to include all active employees
     *   regenerate    bool     optional — overwrite existing 'generated' P9s
     */
    public function generate($org_id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $org = $this->fetchOrg((int)$org_id);
            if (!$org) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Organization not found',
                    code: 404
                );
            }

            $body = json_decode(file_get_contents('php://input'), true) ?? [];

            // ── Validate ──────────────────────────────────────────────────────
            $errors = [];
            if (empty($body['year']) || !is_numeric($body['year'])) {
                $errors['year'] = 'year is required and must be numeric';
            } else {
                $year = (int)$body['year'];
                if ($year < 2000 || $year > (int)date('Y')) {
                    $errors['year'] = 'year must be between 2000 and the current year';
                }
            }
            if (!empty($errors)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Validation failed',
                    code: 400,
                    errors: $errors
                );
            }

            $year        = (int)$body['year'];
            $employeeIds = !empty($body['employee_ids']) && is_array($body['employee_ids'])
                ? array_map('intval', $body['employee_ids'])
                : [];
            $regenerate  = !empty($body['regenerate']);

            // ── Employees in scope ────────────────────────────────────────────
            $employees = $this->fetchEmployeesForP9((int)$org_id, $employeeIds, $year);
            if (empty($employees)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'No active employees found for the given criteria',
                    code: 404
                );
            }

            $generated = [];
            $skipped   = [];
            $failed    = [];

            $brand = P9Builder::branding((int)$org_id);

            foreach ($employees as $emp) {
                $skip = function (string $reason) use (&$skipped, $emp) {
                    $skipped[] = [
                        'employee_id'     => $emp->id,
                        'employee_number' => $emp->employee_number,
                        'reason'          => $reason,
                    ];
                };

                try {
                    $existing = DB::raw(
                        'SELECT * FROM p9forms
                         WHERE organizationid = :org AND employeeid = :emp AND year = :yr
                         LIMIT 1',
                        [':org' => $org_id, ':emp' => $emp->id, ':yr' => $year]
                    )[0] ?? null;

                    if ($existing && !$regenerate) {
                        $skip("P9 already exists for $year. Tick regenerate to update or amend it.");
                        continue;
                    }

                    $card = P9Builder::build((int)$org_id, (int)$emp->id, $year);
                    if (!$card || !$card['has_data']) {
                        $skip("No finalized payrun records found for $year");
                        continue;
                    }
                    if ($card['warnings']) {
                        $skip(implode(' ', $card['warnings']));
                        continue;
                    }

                    $t = $card['totals'];
                    $data = [
                        'employee_pin'        => $card['employee']['pin'],
                        'total_basic_salary'  => $t['a'],
                        'total_gross_pay'     => $t['d'],
                        'total_taxable_pay'   => $t['k'],
                        'total_paye'          => $t['o'],
                        'monthly_data'        => json_encode($card, JSON_UNESCAPED_UNICODE),
                        'status'              => 'generated',
                        'pdfpath'             => null,
                        'template_id'         => $brand['template_id'],
                        'template_version_id' => $brand['version_id'],
                        'generatedat'         => date('Y-m-d H:i:s'),
                    ];

                    if (!$existing) {
                        DB::table('p9forms')->insert($data + [
                            'organizationid' => $org_id,
                            'employeeid'     => $emp->id,
                            'year'           => $year,
                            'p9number'       => 'P9-' . $year . '-' . strtoupper($emp->employee_number),
                        ]);
                        $p9Id = DB::lastInsertId();
                    } else {
                        $p9Id = $existing->id;
                        if (in_array($existing->status, ['sent', 'filed'])) {
                            $saved = json_decode((string)$existing->monthly_data, true);
                            if (isset($saved['totals']) && $saved['months'] == json_decode($data['monthly_data'], true)['months']) {
                                $skip("No change since it was {$existing->status}");
                                continue;
                            }
                            // Keep what was issued, then open the next version.
                            DB::table('p9form_versions')->insert([
                                'p9form_id' => $existing->id,
                                'version'   => $existing->version,
                                'status'    => $existing->status,
                                'snapshot'  => $existing->monthly_data,
                            ]);
                            $data['version'] = $existing->version + 1;
                        }
                        DB::table('p9forms')->update($data, 'id', $existing->id);
                    }

                    $generated[] = [
                        'p9_id'         => $p9Id,
                        'employee_id'   => $emp->id,
                        'employee_name' => $emp->full_name,
                        'year'          => $year,
                    ];
                } catch (\Exception $empEx) {
                    error_log("P9 generate – employee {$emp->id}: " . $empEx->getMessage());
                    $failed[] = [
                        'employee_id'     => $emp->id,
                        'employee_number' => $emp->employee_number,
                        'reason'          => $empEx->getMessage(),
                    ];
                }
            }

            return responseJson(
                success: true,
                data: [
                    'generated' => $generated,
                    'skipped'   => $skipped,
                    'failed'    => $failed,
                    'summary'   => [
                        'total_employees' => count($employees),
                        'generated_count' => count($generated),
                        'skipped_count'   => count($skipped),
                        'failed_count'    => count($failed),
                    ],
                ],
                message: count($generated) . ' P9 form(s) generated for ' . $year,
                code: 201
            );

        } catch (\Exception $e) {
            error_log('P9 generate error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'P9 generation failed: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/organizations/{org_id}/p9-forms/{id}/send
     *
     * Advance status: 'generated' → 'sent'.
     * Records that the P9 has been distributed to the employee.
     */
    public function markSent($org_id = null, $id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $p9 = $this->fetchP9Header((int)$org_id, (int)$id);
            if (!$p9) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'P9 form not found',
                    code: 404
                );
            }
            if ($p9->status !== 'generated') {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Only generated P9 forms can be marked as sent. Current status: {$p9->status}",
                    code: 409
                );
            }

            DB::raw(
                "UPDATE p9forms SET status = 'sent' WHERE id = :id",
                [':id' => $id]
            );

            return responseJson(
                success: true,
                data: [
                    'p9_id'    => (int)$id,
                    'p9number' => $p9->p9number,
                    'status'   => 'sent',
                ],
                message: 'P9 form marked as sent to employee',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 markSent error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to mark P9 as sent: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/organizations/{org_id}/p9-forms/{id}/file
     *
     * Advance status: 'sent' → 'filed'.
     * Records that the P9 has been submitted with KRA.
     * Body (optional): { "pdfpath": "/storage/p9/2024/P9-2024-EMP001.pdf" }
     */
    public function markFiled($org_id = null, $id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $p9 = $this->fetchP9Header((int)$org_id, (int)$id);
            if (!$p9) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'P9 form not found',
                    code: 404
                );
            }
            if ($p9->status !== 'sent') {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Only sent P9 forms can be filed. Current status: {$p9->status}",
                    code: 409
                );
            }

            $body    = json_decode(file_get_contents('php://input'), true) ?? [];
            $pdfPath = $body['pdfpath'] ?? $p9->pdfpath;

            DB::raw(
                "UPDATE p9forms SET status = 'filed', pdfpath = :pdf WHERE id = :id",
                [':pdf' => $pdfPath, ':id' => $id]
            );

            return responseJson(
                success: true,
                data: [
                    'p9_id'    => (int)$id,
                    'p9number' => $p9->p9number,
                    'status'   => 'filed',
                    'pdfpath'  => $pdfPath,
                ],
                message: 'P9 form marked as filed with KRA',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 markFiled error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to mark P9 as filed: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * PATCH /api/v1/organizations/{org_id}/p9-forms/{id}/pdf-path
     *
     * Store the PDF server path after PDF generation.
     * Body: { "pdfpath": "/storage/p9/2024/P9-2024-EMP001.pdf" }
     */
    public function updatePdfPath($org_id = null, $id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $p9 = $this->fetchP9Header((int)$org_id, (int)$id);
            if (!$p9) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'P9 form not found',
                    code: 404
                );
            }

            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            if (empty($body['pdfpath'])) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Validation failed',
                    code: 400,
                    errors: ['pdfpath' => 'pdfpath is required']
                );
            }

            DB::raw(
                'UPDATE p9forms SET pdfpath = :pdf WHERE id = :id',
                [':pdf' => $body['pdfpath'], ':id' => $id]
            );

            return responseJson(
                success: true,
                data: ['p9_id' => (int)$id, 'pdfpath' => $body['pdfpath']],
                message: 'PDF path updated successfully',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 updatePdfPath error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to update PDF path: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * POST /api/v1/organizations/{org_id}/p9-forms/bulk-send
     *
     * Mark all 'generated' P9 forms for a year as 'sent' in one call.
     * Body: { "year": 2024 }
     */
    public function bulkSend($org_id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $body = json_decode(file_get_contents('php://input'), true) ?? [];
            $year = isset($body['year']) ? (int)$body['year'] : null;

            if (!$year || $year < 2000 || $year > (int)date('Y')) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'A valid year is required',
                    code: 400,
                    errors: ['year' => 'Must be between 2000 and the current year']
                );
            }

            DB::raw(
                "UPDATE p9forms
                 SET status = 'sent'
                 WHERE organizationid = :org
                   AND year           = :yr
                   AND status         = 'generated'",
                [':org' => $org_id, ':yr' => $year]
            );

            $count = (int)(DB::raw(
                "SELECT COUNT(*) AS c FROM p9forms
                 WHERE organizationid = :org AND year = :yr AND status = 'sent'",
                [':org' => $org_id, ':yr' => $year]
            )[0]->c ?? 0);

            return responseJson(
                success: true,
                data: ['year' => $year, 'sent_count' => $count],
                message: "All generated P9 forms for $year marked as sent",
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 bulkSend error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Bulk send failed: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    /**
     * GET /api/v1/organizations/{org_id}/p9-forms/statistics
     *
     * Aggregate totals from p9forms grouped by year and status.
     * Uses the 4 stored total columns directly — no joins needed.
     * Optional filter: ?year=2024
     */
    public function statistics($org_id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            $year   = isset($_GET['year']) ? (int)$_GET['year'] : null;
            $where  = 'WHERE organizationid = :org';
            $params = [':org' => $org_id];

            if ($year) {
                $where .= ' AND year = :yr';
                $params[':yr'] = $year;
            }

            $rows = DB::raw(
                "SELECT
                    year,
                    status,
                    COUNT(*)                AS form_count,
                    SUM(total_basic_salary) AS sum_basic_salary,
                    SUM(total_gross_pay)    AS sum_gross_pay,
                    SUM(total_taxable_pay)  AS sum_taxable_pay,
                    SUM(total_paye)         AS sum_paye
                 FROM p9forms
                 $where
                 GROUP BY year, status
                 ORDER BY year DESC",
                $params
            );

            return responseJson(
                success: true,
                data: $rows,
                message: 'P9 statistics retrieved',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 statistics error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to retrieve statistics: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * GET /api/v1/organizations/{org_id}/employees/{id}/p9-forms
     *
     * All P9 forms for one employee across all years.
     */
    public function employeeP9s($org_id = null, $id = null)
    {
        try {
            if (!$this->validOrgId($org_id)) {
                return $this->badOrgId();
            }

            // Confirm employee belongs to this org via employees.organization_id
            $check = DB::raw(
                'SELECT id FROM employees
                 WHERE id = :emp AND organization_id = :org LIMIT 1',
                [':emp' => $id, ':org' => $org_id]
            );
            if (empty($check) || !$this->canView((int)$org_id, (int)$id)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Employee not found in this organization',
                    code: 404
                );
            }

            // monthly_data intentionally excluded from list view (can be large)
            $rows = DB::raw(
                "SELECT
                    p9.id,
                    p9.year,
                    p9.p9number,
                    p9.employee_pin,
                    p9.total_basic_salary,
                    p9.total_gross_pay,
                    p9.total_taxable_pay,
                    p9.total_paye,
                    p9.status,
                    p9.pdfpath,
                    p9.generatedat,
                    p9.version
                 FROM p9forms p9
                 WHERE p9.organizationid = :org
                   AND p9.employeeid     = :emp
                 ORDER BY p9.year DESC",
                [':org' => $org_id, ':emp' => $id]
            );

            return responseJson(
                success: true,
                data: $rows,
                message: 'Employee P9 forms retrieved successfully',
                code: 200
            );

        } catch (\Exception $e) {
            error_log('P9 employeeP9s error: ' . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: 'Failed to retrieve employee P9 forms: ' . $e->getMessage(),
                code: 500
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /** GET .../p9-forms/preview?employee_id=&year=[&version=] */
    public function preview($org_id = null)
    {
        try {
            $doc = $this->loadDocument((int)$org_id);
            if (!$doc) {
                return responseJson(success: false, data: null, message: 'P9 not found', code: 404);
            }
            return responseJson(success: true, data: $doc, message: 'P9 preview ready', code: 200);
        } catch (\Exception $e) {
            error_log('P9 preview error: ' . $e->getMessage());
            return responseJson(success: false, data: null, message: 'Failed to build the P9 preview', code: 500);
        }
    }

    /** GET .../p9-forms/pdf?employee_id=&year=[&version=] */
    public function pdf($org_id = null)
    {
        try {
            $doc = $this->loadDocument((int)$org_id);
            if (!$doc) {
                return responseJson(success: false, data: null, message: 'P9 not found', code: 404);
            }
            $bytes = P9Builder::pdf($doc['html']);
            $name = preg_replace('/[^A-Za-z0-9_-]/', '-', 'P9-' . $doc['card']['year'] . '-' . $doc['card']['employee']['number']);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $name . '.pdf"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            exit;
        } catch (\Exception $e) {
            error_log('P9 pdf error: ' . $e->getMessage());
            return responseJson(success: false, data: null, message: 'Failed to create the P9 PDF', code: 500);
        }
    }

    /** The saved form when one exists, otherwise a live preview. */
    private function loadDocument(int $orgId): ?array
    {
        $employeeId = (int)($_GET['employee_id'] ?? 0);
        $year       = (int)($_GET['year'] ?? 0);
        $version    = (int)($_GET['version'] ?? 0);
        if (!$employeeId || $year < 2000 || $year > (int)date('Y') || !$this->canView($orgId, $employeeId)) {
            return null;
        }

        $form = DB::raw(
            'SELECT id, p9number, status, version, monthly_data FROM p9forms
             WHERE organizationid = :org AND employeeid = :emp AND year = :yr LIMIT 1',
            [':org' => $orgId, ':emp' => $employeeId, ':yr' => $year]
        )[0] ?? null;

        $card = null;
        $note = null;
        $versions = [];
        if ($form) {
            foreach (DB::raw(
                'SELECT version, status FROM p9form_versions WHERE p9form_id = :id ORDER BY version DESC',
                [':id' => $form->id]
            ) as $old) {
                $versions[] = ['version' => (int)$old->version, 'status' => $old->status];
            }

            $json = $form->monthly_data;
            if ($version && $version !== (int)$form->version) {
                $json = DB::raw(
                    'SELECT snapshot FROM p9form_versions WHERE p9form_id = :id AND version = :v',
                    [':id' => $form->id, ':v' => $version]
                )[0]->snapshot ?? null;
                if (!$json) return null;
                $note = "Superseded version $version";
            }
            $saved = json_decode((string)$json, true);
            if (isset($saved['months'])) {
                $card = $saved;
                if (!$note && (int)$form->version > 1) $note = 'Amended P9, version ' . $form->version;
            }
            unset($form->monthly_data);
        }

        $isSaved = $card !== null;
        if (!$isSaved) {
            $card = P9Builder::build($orgId, $employeeId, $year);
            if (!$card) return null;
            $note = 'Preview from current payroll data. Not issued.';
        }

        return [
            'card'     => $card,
            'html'     => P9Builder::html($card, P9Builder::branding($orgId), $note),
            'p9_form'  => $form,
            'is_saved' => $isSaved,
            'versions' => $versions,
        ];
    }

    /** Employees see themselves; department managers see themselves and their reports. */
    private function canView(int $orgId, int $employeeId): bool
    {
        $user = AuthMiddleware::getCurrentUser();
        if ((int)$user['organization_id'] !== $orgId) return false;

        $role = $user['user_type'];
        if (!in_array($role, ['employee', 'department_manager'])) return true;

        $me = (int)(AuthMiddleware::getCurrentEmployee()['id'] ?? 0);
        if ($me && $me === $employeeId) return true;
        if ($role === 'employee') return false;

        return !empty(DB::raw(
            'SELECT id FROM employees WHERE id = :emp AND reports_to = :me AND organization_id = :org',
            [':emp' => $employeeId, ':me' => $me, ':org' => $orgId]
        ));
    }

    // =========================================================================
    // DATA HELPERS
    // =========================================================================

    private function orgExists(int $orgId): bool
    {
        return !empty(DB::raw(
            'SELECT id FROM organizations WHERE id = :id LIMIT 1',
            [':id' => $orgId]
        ));
    }

    private function fetchOrg(int $orgId): ?object
    {
        $rows = DB::table('organizations')->where(['id' => $orgId])->get();
        return $rows[0] ?? null;
    }

    /**
     * Fetch a p9forms header row (excludes monthly_data to keep it lightweight).
     * Scoped to org via organizationid FK.
     */
    private function fetchP9Header(int $orgId, int $id): ?object
    {
        $rows = DB::raw(
            'SELECT id, organizationid, employeeid, year, p9number, employee_pin,
                    total_basic_salary, total_gross_pay, total_taxable_pay,
                    total_paye, status, pdfpath, generatedat
             FROM   p9forms
             WHERE  id = :id AND organizationid = :org
             LIMIT  1',
            [':id' => $id, ':org' => $orgId]
        );
        return $rows[0] ?? null;
    }

    /**
     * Fetch full p9forms row and decode monthly_data JSON into a PHP array.
     * Also joins employee name, department, and org employer_pin for context.
     */
    private function fetchP9WithMonthlyData(int $orgId, int $id): ?array
    {
        $rows = DB::raw(
            "SELECT
                p9.id,
                p9.organizationid,
                p9.employeeid,
                p9.year,
                p9.p9number,
                p9.employee_pin,
                p9.total_basic_salary,
                p9.total_gross_pay,
                p9.total_taxable_pay,
                p9.total_paye,
                p9.monthly_data,
                p9.pdfpath,
                p9.status,
                p9.generatedat,
                emp.employee_number,
                CONCAT(emp.firstname, ' ', emp.surname) AS employee_name,
                d.name   AS department_name,
                org.name AS organization_name,
                org.kra_pin AS employer_pin
             FROM  p9forms p9
             INNER JOIN employees    emp ON emp.id  = p9.employeeid
             INNER JOIN organizations org ON org.id = p9.organizationid
             LEFT  JOIN departments  d   ON d.id    = emp.department_id
             WHERE p9.id = :id AND p9.organizationid = :org
             LIMIT 1",
            [':id' => $id, ':org' => $orgId]
        );

        if (empty($rows)) {
            return null;
        }

        $record      = $rows[0];
        $monthlyData = null;

        if (!empty($record->monthly_data)) {
            $monthlyData = json_decode($record->monthly_data, true);
        }

        // Remove the raw JSON string from the record before returning
        unset($record->monthly_data);

        return [
            'p9_form'      => $record,
            'monthly_data' => $monthlyData,
        ];
    }

    /** Active employees, plus anyone paid during the year (leavers need a P9 too). */
    private function fetchEmployeesForP9(int $orgId, array $employeeIds, int $year): array
    {
        $sql = "SELECT e.id, e.employee_number, CONCAT(e.firstname, ' ', e.surname) AS full_name
                  FROM employees e
                 WHERE e.organization_id = ?
                   AND (e.status = 'active' OR EXISTS (
                        SELECT 1 FROM payrun_details pd
                          JOIN payruns pr ON pr.id = pd.payrun_id
                         WHERE pd.employee_id = e.id AND pr.status = 'finalized' AND pr.deleted_at IS NULL
                           AND YEAR(COALESCE(pr.payment_date, pr.pay_period_end)) = ?))";
        $params = [$orgId, $year];

        if ($employeeIds) {
            $sql .= ' AND e.id IN (' . implode(',', array_fill(0, count($employeeIds), '?')) . ')';
            $params = array_merge($params, $employeeIds);
        }

        return DB::raw($sql, $params);
    }

    // ── Utility ───────────────────────────────────────────────────────────────

    private function validOrgId($v): bool
    {
        return $v && is_numeric($v);
    }

    private function badOrgId()
    {
        return responseJson(
            success: false,
            data: null,
            message: 'Invalid or missing organization ID',
            code: 400,
            errors: ['org_id' => 'Organization ID is required and must be a valid number']
        );
    }
}