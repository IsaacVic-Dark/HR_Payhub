<?php

namespace App\Controllers;

use App\Services\DB;
use App\Services\PayrunProcessingService;

require_once __DIR__ . '/../helpers/tax.php';

class PayrunController
{
    /**
     * Get all payruns with pagination and filters
     */
    public function index($org_id = null)
    {
        try {
            // Validate organization ID
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organization ID",
                    code: 404,
                    errors: [
                        'org_id' => 'Organization ID is required and must be a valid number'
                    ]
                );
            }

            // Verify organization exists
            $orgCheck = DB::table('organizations')
                ->where(['id' => $org_id])
                ->get();

            if (empty($orgCheck)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Organization not found",
                    code: 404,
                    errors: [
                        'org_id' => "No organization found with ID: $org_id"
                    ]
                );
            }

            // ---- Auto-bootstrap ----
            // If this organization has never had a payrun, create + process
            // the first one automatically instead of returning an empty list
            // with a suggested follow-up request. Silently skipped (falls
            // through to the normal empty-list response) if the current
            // user isn't allowed to create payruns or if there are no
            // active employees to process yet.
            $everHadPayrun = DB::raw(
                "SELECT COUNT(*) as cnt FROM payruns WHERE organization_id = :org_id",
                [':org_id' => $org_id]
            );
            $needsBootstrap = empty($everHadPayrun) || (int) $everHadPayrun[0]->cnt === 0;

            if ($needsBootstrap) {
                $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
                $allowedRoles = ['admin', 'super_admin', 'payroll_manager', 'payroll_officer'];

                if ($currentUser && in_array($currentUser['user_type'], $allowedRoles)) {
                    try {
                        $this->createAndProcessFirstPayrun((int) $org_id, $currentUser, []);
                    } catch (\RuntimeException $e) {
                        // e.g. "No active employees found for organisation #X" —
                        // nothing to bootstrap yet, fall through to empty list.
                        error_log("Payrun auto-bootstrap skipped for org {$org_id}: " . $e->getMessage());
                    } catch (\Exception $e) {
                        // Non-fatal: log and still return the (empty) list
                        // rather than failing the whole GET request.
                        error_log("Payrun auto-bootstrap failed for org {$org_id}: " . $e->getMessage());
                        error_log($e->getTraceAsString());
                    }
                }
            }

            // Get pagination parameters with validation
            $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
            $perPage = isset($_GET['per_page']) ? max(1, min(100, (int) $_GET['per_page'])) : 10;
            $offset = ($page - 1) * $perPage;

            // Optional filters
            $status = $_GET['status'] ?? null;
            $payFrequency = $_GET['pay_frequency'] ?? null;
            $includeDeleted = isset($_GET['include_deleted']) && $_GET['include_deleted'] === 'true';

            // Build WHERE conditions array
            $whereConditions = ["organization_id" => $org_id];

            // Apply deleted filter - by default hide deleted
            if (!$includeDeleted) {
                $whereConditions["deleted_at"] = null;
            }

            // Apply optional filters
            if ($status) {
                $whereConditions["status"] = $status;
            }

            if ($payFrequency) {
                $whereConditions["pay_frequency"] = $payFrequency;
            }

            // Count total records using DB::table
            $countQuery = DB::table('payruns')->where($whereConditions);
            $total = count($countQuery->get());

            // Get statistics using raw query
            $statsConditions = [];
            $statsParams = [];

            $statsConditions[] = "organization_id = :org_id";
            $statsParams[':org_id'] = $org_id;

            if (!$includeDeleted) {
                $statsConditions[] = "deleted_at IS NULL";
            }

            if ($status) {
                $statsConditions[] = "status = :filter_status";
                $statsParams[':filter_status'] = $status;
            }

            if ($payFrequency) {
                $statsConditions[] = "pay_frequency = :filter_pay_frequency";
                $statsParams[':filter_pay_frequency'] = $payFrequency;
            }

            $statsWhere = "WHERE " . implode(" AND ", $statsConditions);

            $statsQuery = "
                SELECT 
                    COUNT(*) as total_payruns,
                    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_payruns,
                    SUM(CASE WHEN status = 'reviewed' THEN 1 ELSE 0 END) as reviewed_payruns,
                    SUM(CASE WHEN status = 'finalized' THEN 1 ELSE 0 END) as finalized_payruns,
                    COALESCE(SUM(total_gross_pay), 0) as total_gross,
                    COALESCE(SUM(total_net_pay), 0) as total_net,
                    COALESCE(SUM(employee_count), 0) as total_employees
                FROM payruns
                $statsWhere
            ";

            $statsResult = DB::raw($statsQuery, $statsParams);
            $stats = is_array($statsResult) && !empty($statsResult) ? $statsResult[0] : null;

            // Fetch paginated data with user details using raw query
            $queryConditions = [];
            $queryParams = [];

            $queryConditions[] = "payruns.organization_id = :org_id";
            $queryParams[':org_id'] = $org_id;

            if (!$includeDeleted) {
                $queryConditions[] = "payruns.deleted_at IS NULL";
            }

            if ($status) {
                $queryConditions[] = "payruns.status = :filter_status";
                $queryParams[':filter_status'] = $status;
            }

            if ($payFrequency) {
                $queryConditions[] = "payruns.pay_frequency = :filter_pay_frequency";
                $queryParams[':filter_pay_frequency'] = $payFrequency;
            }

            $queryWhere = "WHERE " . implode(" AND ", $queryConditions);

            // users table has no name fields; resolve names via employees.user_id
            $query = "
                SELECT 
                    payruns.*,
                    creator_u.username as creator_username,
                    creator_u.email    as creator_email,
                    creator_e.firstname as creator_first_name,
                    creator_e.surname   as creator_surname,
                    COALESCE(CONCAT(creator_e.firstname, ' ', creator_e.surname), creator_u.username) as creator_full_name,

                    reviewer_u.username  as reviewer_username,
                    reviewer_u.email     as reviewer_email,
                    reviewer_e.firstname as reviewer_first_name,
                    reviewer_e.surname   as reviewer_surname,
                    COALESCE(CONCAT(reviewer_e.firstname, ' ', reviewer_e.surname), reviewer_u.username, '') as reviewer_full_name,

                    finalizer_u.username  as finalizer_username,
                    finalizer_u.email     as finalizer_email,
                    finalizer_e.firstname as finalizer_first_name,
                    finalizer_e.surname   as finalizer_surname,
                    COALESCE(CONCAT(finalizer_e.firstname, ' ', finalizer_e.surname), finalizer_u.username, '') as finalizer_full_name,

                    deleter_u.username  as deleter_username,
                    deleter_u.email     as deleter_email,
                    deleter_e.firstname as deleter_first_name,
                    deleter_e.surname   as deleter_surname,
                    COALESCE(CONCAT(deleter_e.firstname, ' ', deleter_e.surname), deleter_u.username, '') as deleter_full_name
                FROM payruns
                LEFT JOIN users creator_u   ON payruns.created_by  = creator_u.id
                LEFT JOIN employees creator_e   ON creator_e.user_id   = creator_u.id
                LEFT JOIN users reviewer_u  ON payruns.reviewed_by = reviewer_u.id
                LEFT JOIN employees reviewer_e  ON reviewer_e.user_id  = reviewer_u.id
                LEFT JOIN users finalizer_u ON payruns.finalized_by = finalizer_u.id
                LEFT JOIN employees finalizer_e ON finalizer_e.user_id = finalizer_u.id
                LEFT JOIN users deleter_u   ON payruns.deleted_by  = deleter_u.id
                LEFT JOIN employees deleter_e   ON deleter_e.user_id   = deleter_u.id
                $queryWhere
                ORDER BY payruns.pay_period_end DESC, payruns.created_at DESC
                LIMIT :pagination_limit OFFSET :pagination_offset
            ";

            $queryParams[':pagination_limit'] = (int) $perPage;
            $queryParams[':pagination_offset'] = (int) $offset;

            // Execute raw query and get results
            $payruns = DB::raw($query, $queryParams);

            // Ensure $payruns is an array
            if (!is_array($payruns)) {
                error_log("DB::raw returned non-array value: " . gettype($payruns));
                $payruns = [];
            }

            // Calculate pagination metadata
            $totalPages = $total > 0 ? ceil($total / $perPage) : 0;

            return responseJson(
                success: true,
                data: $payruns, // This should now be an array
                message: "Fetched Payruns Successfully",
                code: 200,
                metadata: [
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'total' => (int) $total,
                        'total_pages' => $totalPages,
                        'has_next' => $page < $totalPages,
                        'has_prev' => $page > 1
                    ],
                    'statistics' => [
                        'total_payruns' => (int) ($stats->total_payruns ?? 0),
                        'draft' => (int) ($stats->draft_payruns ?? 0),
                        'reviewed' => (int) ($stats->reviewed_payruns ?? 0),
                        'finalized' => (int) ($stats->finalized_payruns ?? 0),
                        'total_gross_pay' => (float) ($stats->total_gross ?? 0),
                        'total_net_pay' => (float) ($stats->total_net ?? 0),
                        'total_employees' => (int) ($stats->total_employees ?? 0)
                    ],
                    'debug' => [
                        'query_type' => gettype($payruns),
                        'result_count' => is_array($payruns) ? count($payruns) : 0,
                        'filters_applied' => [
                            'status' => $status,
                            'pay_frequency' => $payFrequency,
                            'include_deleted' => $includeDeleted
                        ]
                    ]
                ]
            );
        } catch (\Exception $e) {
            error_log("Payrun index error: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());

            return responseJson(
                success: false,
                data: null,
                message: "Failed to fetch payruns",
                code: 500,
                errors: [
                    'exception' => $e->getMessage(),
                    'type' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ]
            );
        }
    }

    /**
     * Get a single payrun by ID
     */
    public function show($org_id, $payrun_id)
    {
        try {
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organization ID",
                    code: 404,
                    errors: ['org_id' => 'Organization ID is required and must be a valid number']
                );
            }

            if (!$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing payrun ID",
                    code: 404,
                    errors: ['payrun_id' => 'Payrun ID is required and must be a valid number']
                );
            }

            // users table has no name fields; resolve names via employees.user_id
            $query = "
                SELECT 
                    payruns.*,
                    creator_u.username  as creator_username,
                    creator_u.email     as creator_email,
                    creator_e.firstname as creator_first_name,
                    creator_e.surname   as creator_surname,
                    COALESCE(CONCAT(creator_e.firstname, ' ', creator_e.surname), creator_u.username) as creator_full_name,

                    reviewer_u.username  as reviewer_username,
                    reviewer_u.email     as reviewer_email,
                    reviewer_e.firstname as reviewer_first_name,
                    reviewer_e.surname   as reviewer_surname,
                    COALESCE(CONCAT(reviewer_e.firstname, ' ', reviewer_e.surname), reviewer_u.username, '') as reviewer_full_name,

                    finalizer_u.username  as finalizer_username,
                    finalizer_u.email     as finalizer_email,
                    finalizer_e.firstname as finalizer_first_name,
                    finalizer_e.surname   as finalizer_surname,
                    COALESCE(CONCAT(finalizer_e.firstname, ' ', finalizer_e.surname), finalizer_u.username, '') as finalizer_full_name,

                    deleter_u.username  as deleter_username,
                    deleter_u.email     as deleter_email,
                    deleter_e.firstname as deleter_first_name,
                    deleter_e.surname   as deleter_surname,
                    COALESCE(CONCAT(deleter_e.firstname, ' ', deleter_e.surname), deleter_u.username, '') as deleter_full_name
                FROM payruns
                LEFT JOIN users creator_u       ON payruns.created_by   = creator_u.id
                LEFT JOIN employees creator_e   ON creator_e.user_id    = creator_u.id
                LEFT JOIN users reviewer_u      ON payruns.reviewed_by  = reviewer_u.id
                LEFT JOIN employees reviewer_e  ON reviewer_e.user_id   = reviewer_u.id
                LEFT JOIN users finalizer_u     ON payruns.finalized_by = finalizer_u.id
                LEFT JOIN employees finalizer_e ON finalizer_e.user_id  = finalizer_u.id
                LEFT JOIN users deleter_u       ON payruns.deleted_by   = deleter_u.id
                LEFT JOIN employees deleter_e   ON deleter_e.user_id    = deleter_u.id
                WHERE payruns.id = :payrun_id AND payruns.organization_id = :org_id
            ";

            $result = DB::raw($query, [':payrun_id' => $payrun_id, ':org_id' => $org_id]);

            // var_dump($result);

            // Check if result is array and has data
            if (!is_array($result) || empty($result)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Payrun not found show",
                    code: 404
                );
            }

            return responseJson(
                success: true,
                data: $result[0],
                message: "Payrun fetched successfully"
            );
        } catch (\Exception $e) {
            return responseJson(
                success: false,
                data: null,
                message: "Failed to fetch payrun: " . $e->getMessage(),
                code: 500
            );
        }
    }

    /**
     * Create a new payrun
     */
    public function store($org_id = null)
    {
        try {
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organization ID",
                    code: 404,
                    errors: ['org_id' => 'Organization ID is required and must be a valid number']
                );
            }

            $data = json_decode(file_get_contents('php://input'), true);

            // Validate required fields
            $required = ['payrun_name', 'pay_period_start', 'pay_period_end'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    return responseJson(
                        success: false,
                        data: null,
                        message: "Field '$field' is required",
                        code: 400
                    );
                }
            }

            // Validate dates
            if (strtotime($data['pay_period_start']) > strtotime($data['pay_period_end'])) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Pay period start date must be before end date",
                    code: 400
                );
            }

            // Verify organization exists
            $orgCheck = DB::table('organizations')
                ->where(['id' => $org_id])
                ->get();

            if (empty($orgCheck)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Organization not found",
                    code: 404
                );
            }

            // Get current user
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Authentication required",
                    code: 401
                );
            }

            // Prepare insert data
            $insertData = [
                'organization_id' => $org_id,
                'payrun_name' => $data['payrun_name'],
                'pay_period_start' => $data['pay_period_start'],
                'pay_period_end' => $data['pay_period_end'],
                'pay_frequency' => $data['pay_frequency'] ?? 'monthly',
                'status' => $data['status'] ?? 'draft',
                'total_gross_pay' => $data['total_gross_pay'] ?? 0.00,
                'total_deductions' => $data['total_deductions'] ?? 0.00,
                'total_net_pay' => $data['total_net_pay'] ?? 0.00,
                'employee_count' => $data['employee_count'] ?? 0,
                'created_by' => $currentUser['id']
            ];

            $result = DB::table('payruns')->insert($insertData);

            // Get the last insert ID
            $payrunId = DB::lastInsertId();

            // Log audit entry
            $this->createAuditLog(
                $org_id,
                $currentUser['id'],
                'payruns',
                $payrunId,
                'create',
                $insertData
            );

            return responseJson(
                success: true,
                data: ['id' => $payrunId],
                message: "Payrun created successfully",
                code: 201
            );
        } catch (\Exception $e) {
            error_log("Create payrun error: " . $e->getMessage());
            return responseJson(
                success: false,
                data: null,
                message: "Failed to create payrun: " . $e->getMessage(),
                code: 500
            );
        }
    }

    /**
     * Create + immediately process the very first payrun for an organization
     * that has none yet. Used internally by index() so a GET request on a
     * brand-new org transparently produces a payrun instead of an empty list.
     *
     * Combines what used to be the standalone POST /payruns/bootstrap endpoint:
     *  1. Creates a draft payrun for the current calendar month (or the
     *     org's most recently configured pay_frequency defaults, if passed in).
     *  2. Auto-seeds baseline statutory 'tax' configs if the org doesn't have any yet.
     *  3. Runs PayrunProcessingService::process() immediately, pulling every
     *     active employee's basic_salary + statutory deductions into
     *     payrun_details and moving status to 'reviewed'.
     *
     * @throws \RuntimeException   e.g. "No active employees found for organisation #X"
     * @throws \InvalidArgumentException  bad pay period dates
     */
    private function createAndProcessFirstPayrun(int $org_id, array $currentUser, array $data = []): array
    {
        $insertData = [
            'organization_id'  => $org_id,
            'payrun_name'      => $data['payrun_name'] ?? (date('F Y') . ' Payrun'),
            'pay_period_start' => $data['pay_period_start'] ?? date('Y-m-01'),
            'pay_period_end'   => $data['pay_period_end'] ?? date('Y-m-t'),
            'pay_frequency'    => $data['pay_frequency'] ?? 'monthly',
            'status'           => 'draft',
            'created_by'       => $currentUser['id'],
        ];

        if (strtotime($insertData['pay_period_start']) > strtotime($insertData['pay_period_end'])) {
            throw new \InvalidArgumentException("Pay period start date must be before end date");
        }

        $service = new PayrunProcessingService();

        // Ensure statutory tax config exists before processing, so a
        // brand-new org isn't blocked on a manual setup step.
        $taxConfigCheck = DB::raw(
            "SELECT COUNT(*) as cnt FROM organization_configs
              WHERE organization_id = :org_id AND config_type = 'tax' AND is_active = 1 AND status = 'approved'",
            [':org_id' => $org_id]
        );
        $seededConfigCount = 0;
        if (empty($taxConfigCheck) || (int) $taxConfigCheck[0]->cnt === 0) {
            $seededConfigCount = $service->seedDefaultStatutoryConfig($org_id, (int) $currentUser['id']);
        }

        DB::table('payruns')->insert($insertData);
        $payrunId = (int) DB::lastInsertId();

        $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $payrunId, 'bootstrap_create', $insertData);

        // Immediately process: pulls in every active employee's basic_salary
        // + statutory deductions and writes payrun_details, moving status → 'reviewed'.
        $summary = $service->process($org_id, $payrunId, (int) $currentUser['id']);

        return [
            'payrun_id'           => $payrunId,
            'seeded_config_count' => $seededConfigCount,
            'summary'             => $summary,
        ];
    }

    /**
     * Update a payrun
     */
    public function update($org_id, $payrun_id)
    {
        try {
            if (!$org_id || !is_numeric($org_id) || !$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Invalid organization or payrun ID",
                    code: 404
                );
            }

            $data = json_decode(file_get_contents('php://input'), true);

            // Check if payrun exists
            $existingPayrun = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            if (!is_array($existingPayrun) || empty($existingPayrun)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Payrun not found update",
                    code: 404
                );
            }

            $payrun = $existingPayrun[0];

            // Lock guard: reviewed and finalized payruns cannot be edited directly.
            // A reviewed payrun must go through reopenPayrun() first (reviewed → draft);
            // a finalized payrun is permanently locked — use an off-cycle adjustment or
            // carry-forward instead (see OvertimeApprovalController::resolve()).
            if (in_array($payrun->status, ['reviewed', 'finalized'])) {
                $msg = $payrun->status === 'finalized'
                    ? "Cannot update finalized payruns"
                    : "Cannot update a reviewed payrun — reopen it first (POST /payrun/{$payrun_id}/reopen)";
                return responseJson(
                    success: false,
                    data: null,
                    message: $msg,
                    code: 400
                );
            }

            // Validate dates if both are being updated
            if (isset($data['pay_period_start']) && isset($data['pay_period_end'])) {
                if (strtotime($data['pay_period_start']) > strtotime($data['pay_period_end'])) {
                    return responseJson(
                        success: false,
                        data: null,
                        message: "Pay period start date must be before end date",
                        code: 400
                    );
                }
            }

            $updateData = [];

            // Build update data
            $allowedFields = [
                'payrun_name',
                'pay_period_start',
                'pay_period_end',
                'pay_frequency',
                'status',
                'total_gross_pay',
                'total_deductions',
                'total_net_pay',
                'employee_count'
            ];

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateData[$field] = $data[$field];
                }
            }

            if (empty($updateData)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "No fields to update",
                    code: 400
                );
            }

            // Get current user for audit log
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();

            // Update the payrun
            DB::table('payruns')->update($updateData, 'id', $payrun_id);

            // Log audit entry
            if ($currentUser) {
                $this->createAuditLog(
                    $org_id,
                    $currentUser['id'],
                    'payruns',
                    $payrun_id,
                    'update',
                    [
                        'old_data' => $payrun,
                        'new_data' => $updateData
                    ]
                );
            }

            return responseJson(
                success: true,
                data: null,
                message: "Payrun updated successfully"
            );
        } catch (\Exception $e) {
            return responseJson(
                success: false,
                data: null,
                message: "Failed to update payrun: " . $e->getMessage(),
                code: 500
            );
        }
    }

    /**
     * Soft delete a payrun (cannot delete reviewed/finalized payruns)
     */
    public function destroy($org_id, $payrun_id)
    {
        try {
            if (!$org_id || !is_numeric($org_id) || !$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Invalid organization or payrun ID",
                    code: 404
                );
            }

            // Check if payrun exists
            $existingPayrun = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            if (!is_array($existingPayrun) || empty($existingPayrun)) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Payrun not found destroy",
                    code: 404
                );
            }

            $payrun = $existingPayrun[0];

            // Cannot delete reviewed or finalized payruns
            if (in_array($payrun->status, ['reviewed', 'finalized'])) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Cannot delete reviewed or finalized payruns. Please create a reversal entry instead.",
                    code: 400
                );
            }

            // Get current user
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    data: null,
                    message: "Authentication required",
                    code: 401
                );
            }

            // Soft delete
            DB::table('payruns')->update(
                [
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'deleted_by' => $currentUser['id']
                ],
                'id',
                $payrun_id
            );

            // Create audit log
            $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $payrun_id, 'delete', [
                'soft_delete' => true,
                'payrun_data' => $payrun,
                'deleted_at' => date('Y-m-d H:i:s'),
                'deleted_by' => $currentUser['id']
            ]);

            return responseJson(
                success: true,
                data: null,
                message: "Payrun deleted successfully"
            );
        } catch (\Exception $e) {
            return responseJson(
                success: false,
                data: null,
                message: "Failed to delete payrun: " . $e->getMessage(),
                code: 500
            );
        }
    }

    public function processPayrun($org_id, $payrun_id)
    {
        try {
            // ---- Validate inputs ----
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organisation ID",
                    code: 400,
                    errors: ['org_id' => 'Must be a valid number']
                );
            }

            if (!$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing payrun ID",
                    code: 400,
                    errors: ['payrun_id' => 'Must be a valid number']
                );
            }

            // ---- Auth ----
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    message: "Authentication required",
                    code: 401
                );
            }

            // Only payroll managers, payroll officers, and admins may process
            $allowedRoles = ['admin', 'super_admin', 'payroll_manager', 'payroll_officer'];
            if (!in_array($currentUser['user_type'], $allowedRoles)) {
                return responseJson(
                    success: false,
                    message: "You do not have permission to process payruns",
                    code: 403
                );
            }

            // ---- Verify payrun exists and belongs to the org ----
            $payrun = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id AND deleted_at IS NULL",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            if (empty($payrun)) {
                return responseJson(
                    success: false,
                    message: "Payrun not found processPayrun",
                    code: 404
                );
            }

            if ($payrun[0]->status === 'finalized') {
                return responseJson(
                    success: false,
                    message: "This payrun has already been finalised and cannot be reprocessed",
                    code: 400
                );
            }

            // ---- Verify organisation has tax configs set up ----
            $taxConfigCheck = DB::raw(
                "SELECT COUNT(*) as cnt FROM organization_configs
                  WHERE organization_id = :org_id
                    AND config_type = 'tax'
                    AND is_active = 1
                    AND status = 'approved'",
                [':org_id' => $org_id]
            );

            if (empty($taxConfigCheck) || (int) $taxConfigCheck[0]->cnt === 0) {
                return responseJson(
                    success: false,
                    message: "No approved tax configuration found for this organisation. " .
                        "Please set up NSSF Rate, SHIF Rate, Housing Levy Rate, and " .
                        "Personal Relief in organisation configs before processing a payrun.",
                    code: 422,
                    errors: ['tax_config' => 'Missing or unapproved tax configuration']
                );
            }

            // ---- Run the processing engine ----
            $service = new PayrunProcessingService();
            $summary = $service->process((int) $org_id, (int) $payrun_id, (int) $currentUser['id']);

            // ---- Build response ----
            $hasErrors = !empty($summary['errors']);

            return responseJson(
                success: true,
                data: [
                    'payrun_id'        => (int) $payrun_id,
                    'employee_count'   => $summary['employee_count'],
                    'total_gross_pay'  => round($summary['total_gross'], 2),
                    'total_deductions' => round($summary['total_deductions'], 2),
                    'total_net_pay'    => round($summary['total_net'], 2),
                    'status'           => 'reviewed',
                    'errors'           => $summary['errors'],
                ],
                message: $hasErrors
                    ? "Payrun processed with " . count($summary['errors']) . " employee error(s). Please review."
                    : "Payrun processed successfully. {$summary['employee_count']} employee(s) calculated.",
                code: $hasErrors ? 207 : 200   // 207 Multi-Status when some employees failed
            );
        } catch (\RuntimeException $e) {
            // Known business-logic errors (finalized, no employees, etc.)
            return responseJson(
                success: false,
                message: $e->getMessage(),
                code: 422
            );
        } catch (\Exception $e) {
            error_log("PayrunController::processPayrun error: " . $e->getMessage());
            error_log($e->getTraceAsString());

            return responseJson(
                success: false,
                message: "An unexpected error occurred while processing the payrun",
                code: 500,
                errors: [
                    'exception' => $e->getMessage(),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                ]
            );
        }
    }

    // ----------------------------------------------------------------
    // REVIEW  — draft → reviewed
    // Allowed: admin, payroll_manager, hr_manager, payroll_officer
    // ----------------------------------------------------------------
    public function reviewPayrun($org_id, $payrun_id)
    {
        try {
            // ---- Input validation ----
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organisation ID",
                    code: 400,
                    errors: ['org_id' => 'Must be a valid number']
                );
            }

            if (!$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing payrun ID",
                    code: 400,
                    errors: ['payrun_id' => 'Must be a valid number']
                );
            }

            // ---- Auth ----
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    message: "Authentication required",
                    code: 401
                );
            }

            $allowedRoles = ['admin', 'payroll_manager', 'hr_manager', 'payroll_officer'];
            if (!in_array($currentUser['user_type'], $allowedRoles)) {
                return responseJson(
                    success: false,
                    message: "You do not have permission to review payruns",
                    code: 403
                );
            }

            // ---- Fetch payrun ----
            $payrunRows = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id AND deleted_at IS NULL",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            // return responseJson(
            //     success: false,
            //     data: $payrunRows,
            //     message: "debug",
            //     code: 404
            // );

            if (!is_array($payrunRows) || empty($payrunRows)) {
                return responseJson(
                    success: false,
                    message: "Payrun not found review",
                    code: 404
                );
            }

            $payrun = $payrunRows[0];

            // ---- Status guard ----
            if ($payrun->status !== 'draft') {
                $msg = $payrun->status === 'reviewed'
                    ? "This payrun has already been reviewed"
                    : "Only draft payruns can be reviewed (current status: {$payrun->status})";
                return responseJson(
                    success: false,
                    message: $msg,
                    code: 400
                );
            }

            // ---- Must have been processed (employee_count > 0) ----
            if ((int) $payrun->employee_count === 0) {
                return responseJson(
                    success: false,
                    message: "Payrun has no processed employees. Please run processPayrun first.",
                    code: 422
                );
            }

            $now = date('Y-m-d H:i:s');

            // ---- Update ----
            DB::table('payruns')->update(
                [
                    'status'      => 'reviewed',
                    'reviewed_by' => $currentUser['id'],
                    'reviewed_at' => $now,
                ],
                'id',
                $payrun_id
            );

            // ---- Audit ----
            $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $payrun_id, 'review', [
                'previous_status' => 'draft',
                'new_status'      => 'reviewed',
                'reviewed_at'     => $now,
            ]);

            return responseJson(
                success: true,
                data: [
                    'payrun_id'   => (int) $payrun_id,
                    'status'      => 'reviewed',
                    'reviewed_by' => $currentUser['id'],
                    'reviewed_at' => $now,
                ],
                message: "Payrun marked as reviewed successfully"
            );
        } catch (\Exception $e) {
            error_log("PayrunController::reviewPayrun error: " . $e->getMessage());
            error_log($e->getTraceAsString());
            return responseJson(
                success: false,
                message: "An unexpected error occurred while reviewing the payrun",
                code: 500,
                errors: [
                    'exception' => $e->getMessage(),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                ]
            );
        }
    }

    // ----------------------------------------------------------------
    // RE-OPEN  — reviewed → draft
    // Use when late overtime needs to be added, or an accidental input
    // needs correcting, before the payrun is finalized.
    // Allowed: admin, payroll_manager, hr_manager, payroll_officer (same as review)
    //
    // Design note: the reopened payrun is left in `draft`, NOT silently
    // recalculated and pushed back to `reviewed`. Editing (PayrunDetailController)
    // already recalculates gross_pay/net_pay per line item, and processPayrun()
    // recalculates the full org-wide tax figures. Auto-flipping status back to
    // `reviewed` here would skip the officer's deliberate re-check step, which
    // defeats the point of having a reviewed checkpoint at all.
    // ----------------------------------------------------------------
    public function reopenPayrun($org_id, $payrun_id)
    {
        try {
            // ---- Input validation ----
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organisation ID",
                    code: 400,
                    errors: ['org_id' => 'Must be a valid number']
                );
            }

            if (!$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing payrun ID",
                    code: 400,
                    errors: ['payrun_id' => 'Must be a valid number']
                );
            }

            // ---- Auth ----
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    message: "Authentication required",
                    code: 401
                );
            }

            $allowedRoles = ['admin', 'payroll_manager', 'hr_manager', 'payroll_officer'];
            if (!in_array($currentUser['user_type'], $allowedRoles)) {
                return responseJson(
                    success: false,
                    message: "You do not have permission to reopen payruns",
                    code: 403
                );
            }

            // ---- Fetch payrun ----
            $payrunRows = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id AND deleted_at IS NULL",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            if (!is_array($payrunRows) || empty($payrunRows)) {
                return responseJson(
                    success: false,
                    message: "Payrun not found",
                    code: 404
                );
            }

            $payrun = $payrunRows[0];

            // ---- Status guard: only a reviewed payrun can be reopened ----
            if ($payrun->status !== 'reviewed') {
                $msg = $payrun->status === 'finalized'
                    ? "This payrun has already been finalized and can no longer be reopened. " .
                      "Use an off-cycle adjustment or carry-forward for any late overtime instead."
                    : "Only reviewed payruns can be reopened (current status: {$payrun->status})";
                return responseJson(
                    success: false,
                    message: $msg,
                    code: 400
                );
            }

            // ---- Lock guard: no bank file generated / no statutory remittance posted ----
            // $remitted = DB::raw(
            //     "SELECT COUNT(*) as cnt FROM statutory_remittances
            //      WHERE payrun_id = :payrun_id AND status = 'remitted'",
            //     [':payrun_id' => $payrun_id]
            // );
            // if (!empty($remitted) && (int) $remitted[0]->cnt > 0) {
            //     return responseJson(
            //         success: false,
            //         message: "Cannot reopen: statutory remittances have already been posted for this payrun",
            //         code: 400
            //     );
            // }

            $sentPayslips = DB::raw(
                "SELECT COUNT(*) as cnt FROM payslips
                 WHERE payrun_id = :payrun_id AND status IN ('sent','acknowledged')",
                [':payrun_id' => $payrun_id]
            );
            if (!empty($sentPayslips) && (int) $sentPayslips[0]->cnt > 0) {
                return responseJson(
                    success: false,
                    message: "Cannot reopen: payslips have already been sent to employees for this payrun",
                    code: 400
                );
            }

            $body   = json_decode(file_get_contents('php://input'), true);
            $reason = is_array($body) ? ($body['reason'] ?? null) : null;

            $now = date('Y-m-d H:i:s');

            // ---- Update: reviewed → draft (clear the review stamp) ----
            DB::table('payruns')->update(
                [
                    'status'      => 'draft',
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ],
                'id',
                $payrun_id
            );

            // ---- Audit ----
            $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $payrun_id, 'reopen', [
                'previous_status' => 'reviewed',
                'new_status'      => 'draft',
                'reason'          => $reason,
                'reopened_at'     => $now,
            ]);

            return responseJson(
                success: true,
                data: [
                    'payrun_id'   => (int) $payrun_id,
                    'status'      => 'draft',
                    'reopened_by' => $currentUser['id'],
                    'reopened_at' => $now,
                ],
                message: "Payrun reopened successfully. Edit employee details as needed, then run " .
                    "processPayrun and reviewPayrun again to return it to 'reviewed'."
            );
        } catch (\Exception $e) {
            error_log("PayrunController::reopenPayrun error: " . $e->getMessage());
            error_log($e->getTraceAsString());
            return responseJson(
                success: false,
                message: "An unexpected error occurred while reopening the payrun",
                code: 500,
                errors: [
                    'exception' => $e->getMessage(),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                ]
            );
        }
    }

    // ----------------------------------------------------------------
    // FINALIZE  — reviewed → finalized
    // Allowed: admin, payroll_manager, finance_manager
    // Side-effect: auto-creates next month's draft payrun (regular payruns only)
    // ----------------------------------------------------------------
    public function finalizePayrun($org_id, $payrun_id)
    {
        try {
            // ---- Input validation ----
            if (!$org_id || !is_numeric($org_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing organisation ID",
                    code: 400,
                    errors: ['org_id' => 'Must be a valid number']
                );
            }

            if (!$payrun_id || !is_numeric($payrun_id)) {
                return responseJson(
                    success: false,
                    message: "Invalid or missing payrun ID",
                    code: 400,
                    errors: ['payrun_id' => 'Must be a valid number']
                );
            }

            // ---- Auth ----
            $currentUser = \App\Middleware\AuthMiddleware::getCurrentUser();
            if (!$currentUser) {
                return responseJson(
                    success: false,
                    message: "Authentication required",
                    code: 401
                );
            }

            $allowedRoles = ['admin', 'payroll_manager', 'finance_manager'];
            if (!in_array($currentUser['user_type'], $allowedRoles)) {
                return responseJson(
                    success: false,
                    message: "You do not have permission to finalize payruns",
                    code: 403
                );
            }

            // ---- Fetch payrun ----
            $payrunRows = DB::raw(
                "SELECT * FROM payruns WHERE id = :id AND organization_id = :org_id AND deleted_at IS NULL",
                [':id' => $payrun_id, ':org_id' => $org_id]
            );

            if (!is_array($payrunRows) || empty($payrunRows)) {
                return responseJson(
                    success: false,
                    message: "Payrun not found finalizePayrun",
                    code: 404
                );
            }

            $payrun = $payrunRows[0];

            // ---- Status guard ----
            if ($payrun->status !== 'reviewed') {
                $msg = $payrun->status === 'finalized'
                    ? "This payrun has already been finalized"
                    : "Only reviewed payruns can be finalized (current status: {$payrun->status})";
                return responseJson(
                    success: false,
                    message: $msg,
                    code: 400
                );
            }

            $now = date('Y-m-d H:i:s');

            // ---- Wrap everything in a transaction ----
            $transactionResult = DB::transaction(function () use ($payrun, $payrun_id, $org_id, $currentUser, $now) {

                // 1. Finalize current payrun
                DB::table('payruns')->update(
                    [
                        'status'       => 'finalized',
                        'finalized_by' => $currentUser['id'],
                        'finalized_at' => $now,
                        'payment_date' => $this->resolvePaymentDate((int) $org_id, $payrun),
                    ],
                    'id',
                    $payrun_id
                );

                // Advance recoveries planned in this payrun become real now.
                (new \App\Services\AdvanceService())->finalizeRecoveries((int) $org_id, (int) $payrun_id, (int) $currentUser['id']);
                // Salary advances paid out through this payrun are now disbursed.
                (new \App\Services\AdvanceService())->markPayoutsDisbursed((int) $org_id, (int) $payrun_id, (int) $currentUser['id']);
                // Loan instalments planned in this payrun reduce the balances now.
                $paidOn = DB::raw('SELECT payment_date FROM payruns WHERE id = :id', [':id' => $payrun_id])[0]->payment_date ?? date('Y-m-d');
                \App\Services\LoanPolicy::applyRecoveries((int) $org_id, (int) $payrun_id, (int) $currentUser['id'], $paidOn);

                // Off-cycle / adjustment runs (e.g. "March 2026 Adjustment 01") finalize
                // standalone — they must NOT spawn a further "next month" draft payrun.
                if (isset($payrun->payrun_type) && $payrun->payrun_type === 'off_cycle') {
                    return ['next_payrun_id' => null, 'skipped' => []];
                }

                // 2. Calculate next pay period (same day, one month forward)
                $nextStart = date('Y-m-d', strtotime($payrun->pay_period_start . ' +1 month'));
                $nextEnd   = date('Y-m-d', strtotime($payrun->pay_period_end   . ' +1 month'));

                // 3. Build a human-readable name  e.g. "June 2025 Payrun"
                $nextPayrunName = date('F Y', strtotime($nextStart)) . ' Payrun';

                // 4. Check no draft already exists for that period (idempotency guard)
                $existing = DB::raw(
                    "SELECT id FROM payruns
                     WHERE organization_id = :org_id
                       AND pay_period_start = :start
                       AND pay_period_end   = :end
                       AND deleted_at IS NULL
                     LIMIT 1",
                    [
                        ':org_id' => $org_id,
                        ':start'  => $nextStart,
                        ':end'    => $nextEnd,
                    ]
                );

                if (!empty($existing)) {
                    // Already exists — skip creation, return its ID
                    return ['next_payrun_id' => (int) $existing[0]->id, 'skipped' => []];
                }

                // 5. Insert next payrun (draft, totals start at zero — updated after details are inserted)
                DB::table('payruns')->insert([
                    'organization_id'  => $org_id,
                    'payrun_name'      => $nextPayrunName,
                    'pay_period_start' => $nextStart,
                    'pay_period_end'   => $nextEnd,
                    'pay_frequency'    => $payrun->pay_frequency,
                    'status'           => 'draft',
                    'total_gross_pay'  => 0.00,
                    'total_deductions' => 0.00,
                    'total_net_pay'    => 0.00,
                    'employee_count'   => 0,
                    'created_by'       => $currentUser['id'],
                    'created_at'       => $now,
                ]);

                $nextPayrunId = DB::lastInsertId();

                // 6. Copy employees from the finalized payrun, carrying forward basic_salary.
                //    Variable pay (overtime/bonus/commission) resets to zero.
                //    Tax figures are calculated fresh using the org's current tax config.
                $employees = DB::raw(
                    "SELECT employee_id, basic_salary
     FROM payrun_details
     WHERE payrun_id = :payrun_id",
                    [':payrun_id' => $payrun_id]
                );

                $config = loadTaxConfig((int) $org_id);

                // Pull in any approved overtime that was explicitly marked
                // "carry forward to next payrun" (req #4) while this next payrun
                // didn't exist yet — see OvertimeApprovalController::resolve().
                // Keyed by employee_id => ['total' => float, 'ids' => [overtime_approval_id, ...]]
                $carryForwardMap = $this->getPendingCarryForwardMap((int) $org_id);

                $totalGross      = 0.00;
                $totalDeductions = 0.00;
                $totalNet        = 0.00;
                $skipped         = [];
                $carriedIds      = [];

                foreach ($employees as $emp) {
                    try {
                        $basicSalary   = (float) $emp->basic_salary;
                        $carryOvertime = $carryForwardMap[$emp->employee_id]['total'] ?? 0.00;

                        if ($carryOvertime > 0) {
                            $carriedIds = array_merge($carriedIds, $carryForwardMap[$emp->employee_id]['ids']);
                        }

                        // Carried-forward overtime is taxable, like any other overtime.
                        $grossPay = $basicSalary + $carryOvertime;

                        $tax = calculateNetPay(
                            $basicSalary, $grossPay, $config,
                            taxableOtherEarnings: (float) $carryOvertime
                        );

                        DB::table('payrun_details')->insert([
                            'payrun_id'          => $nextPayrunId,
                            'organization_id'    => $org_id,
                            'employee_id'        => $emp->employee_id,
                            'basic_salary'       => $tax['basic_salary'],
                            'overtime_amount'    => round($carryOvertime, 2),
                            'bonus_amount'       => 0.00,
                            'commission_amount'  => 0.00,
                            // Reimbursements are per-payrun claims attached explicitly via
                            // ReimbursementController::attachToPayrun() — they never carry
                            // forward automatically onto a new draft payrun, unlike overtime.
                            'taxable_reimbursement'    => 0.00,
                            'nontaxable_reimbursement' => 0.00,
                            'nssf'               => $tax['nssf'],
                            'shif'               => $tax['shif'],
                            'housing_levy'       => $tax['housing_levy'],
                            'taxable_income'     => $tax['taxable_income'],
                            'tax_before_relief'  => $tax['tax_before_relief'],
                            'personal_relief'    => $tax['personal_relief'],
                            'paye'               => $tax['paye'],
                            'gross_pay'          => $tax['gross_pay'],
                            'total_deductions'   => $tax['total_deductions'],
                            'net_pay'            => $tax['net_pay'],
                        ]);

                        $totalGross      += $tax['gross_pay'];
                        $totalDeductions += $tax['total_deductions'];
                        $totalNet        += $tax['net_pay'];
                    } catch (\InvalidArgumentException $e) {
                        // Employee has invalid salary data — log and skip rather than aborting all
                        error_log("finalizePayrun: skipping employee {$emp->employee_id} — " . $e->getMessage());
                        $skipped[] = $emp->employee_id;
                    }
                }

                $insertedCount = count($employees) - count($skipped);

                // Update the new payrun's totals and employee count
                DB::table('payruns')->update(
                    [
                        'employee_count'   => $insertedCount,
                        'total_gross_pay'  => round($totalGross,      2),
                        'total_deductions' => round($totalDeductions, 2),
                        'total_net_pay'    => round($totalNet,         2),
                    ],
                    'id',
                    $nextPayrunId
                );

                // Close out the loop: any carried-forward overtime just folded into
                // this new draft is now resolved and consumed.
                if (!empty($carriedIds)) {
                    $placeholders = implode(',', array_fill(0, count($carriedIds), '?'));
                    DB::raw(
                        "UPDATE overtime_approvals
                         SET salary_included = 1, resolved_payrun_id = ?, resolved_by = ?, resolved_at = ?
                         WHERE id IN ($placeholders)",
                        array_merge([$nextPayrunId, $currentUser['id'], $now], $carriedIds)
                    );

                    $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $nextPayrunId, 'carry_forward_applied', [
                        'overtime_approval_ids' => $carriedIds,
                        'target_payrun_id'      => $nextPayrunId,
                    ]);
                }

                return ['next_payrun_id' => (int) $nextPayrunId, 'skipped' => $skipped];
            });

            $nextPayrunId = $transactionResult['next_payrun_id'];

            // Advances waiting for a payrun (payouts approved while none was open, and
            // recoveries of advances just disbursed) join the new draft right away.
            if ($nextPayrunId !== null) {
                try {
                    (new \App\Services\AdvanceService())->attachWaiting((int) $org_id, (int) $nextPayrunId, (int) $currentUser['id']);
                } catch (\Throwable $e) {
                    error_log('Advance attachWaiting after finalize failed: ' . $e->getMessage());
                }
            }
            $skippedEmployees = $transactionResult['skipped'] ?? [];

            // ---- Auto-generate payslips for the finalized payrun ----
            $payslipsGenerated = 0;
            $payslipSkipped    = 0;
            $payslipErrors     = [];

            try {
                $details = DB::raw(
                    "SELECT id, employee_id FROM payrun_details
         WHERE payrun_id = :payrun_id AND organization_id = :org_id",
                    [':payrun_id' => $payrun_id, ':org_id' => $org_id]
                );

                if (!empty($details)) {
                    $period = new \DateTime($payrun->pay_period_start);

                    foreach ($details as $detail) {
                        try {
                            // Skip if a payslip already exists for this employee+payrun
                            $existing = DB::raw(
                                "SELECT id FROM payslips
                     WHERE payrun_id = :run AND employee_id = :emp LIMIT 1",
                                [':run' => $payrun_id, ':emp' => $detail->employee_id]
                            );

                            if (!empty($existing)) {
                                $payslipSkipped++;
                                continue;
                            }

                            $payslipNumber = sprintf(
                                'PAYSLIP-%s-%s-EMP%d',
                                $period->format('Y'),
                                $period->format('m'),
                                $detail->employee_id
                            );

                            DB::table('payslips')->insert([
                                'organization_id'  => $org_id,
                                'payrun_id'        => $payrun_id,
                                'payrun_detail_id' => $detail->id,
                                'employee_id'      => $detail->employee_id,
                                'payslip_number'   => $payslipNumber,
                                'status'           => 'generated',
                                'generated_at'     => $now,
                            ]);

                            $payslipsGenerated++;
                        } catch (\Exception $e) {
                            error_log("Auto-generate payslip failed for employee {$detail->employee_id} on payrun {$payrun_id}: " . $e->getMessage());
                            $payslipErrors[] = "Employee ID {$detail->employee_id}: " . $e->getMessage();
                        }
                    }
                }
            } catch (\Exception $e) {
                // Non-fatal: payrun is already finalized, just log
                error_log("Auto-generate payslips block failed for payrun {$payrun_id}: " . $e->getMessage());
                $payslipErrors[] = $e->getMessage();
            }

            // ---- Audit: finalize ----
            $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $payrun_id, 'finalize', [
                'previous_status'  => 'reviewed',
                'new_status'       => 'finalized',
                'finalized_at'     => $now,
                'next_payrun_id'   => $nextPayrunId,
            ]);

            // ---- Audit: auto-created next payrun (regular payruns only) ----
            if ($nextPayrunId !== null) {
                $this->createAuditLog($org_id, $currentUser['id'], 'payruns', $nextPayrunId, 'auto_create', [
                    'source'           => 'finalization_of_payrun_' . $payrun_id,
                    'carried_forward'  => 'basic_salary, employee_list',
                    'reset_fields'     => 'bonus_amount, commission_amount, gross_pay, total_deductions, net_pay',
                ]);
            }

            $nextPayrunBlock = $nextPayrunId !== null
                ? [
                    'id'                => $nextPayrunId,
                    'status'            => 'draft',
                    'message'           => 'Next payrun has been automatically created as a draft with tax pre-calculated',
                    'skipped_employees' => $skippedEmployees,
                ]
                : null; // off-cycle / adjustment runs don't spawn a next payrun

            return responseJson(
                success: true,
                data: [
                    'payrun_id'    => (int) $payrun_id,
                    'payrun_type'  => $payrun->payrun_type ?? 'regular',
                    'status'       => 'finalized',
                    'finalized_by' => $currentUser['id'],
                    'finalized_at' => $now,
                    'next_payrun'  => $nextPayrunBlock,
                    'payslips' => [
                        'generated' => $payslipsGenerated,
                        'skipped'   => $payslipSkipped,   // already existed
                        'errors'    => $payslipErrors,
                    ],
                ],
                message: $nextPayrunId === null
                    ? "Off-cycle payrun finalized successfully."
                    : (!empty($skippedEmployees)
                        ? "Payrun finalized. Next draft created with " . count($skippedEmployees) . " employee(s) skipped due to invalid salary data."
                        : "Payrun finalized successfully. Next month's draft payrun has been created with tax pre-calculated.")
            );
        } catch (\Exception $e) {
            error_log("PayrunController::finalizePayrun error: " . $e->getMessage());
            error_log($e->getTraceAsString());
            return responseJson(
                success: false,
                message: "An unexpected error occurred while finalizing the payrun",
                code: 500,
                errors: [
                    'exception' => $e->getMessage(),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                ]
            );
        }
    }

    // =========================================================================
    // Carry-forward helper
    // =========================================================================

    /**
     * Fetch approved overtime that officers have explicitly resolved as
     * "carry_forward" but that hasn't landed in a payrun yet (resolved_payrun_id
     * still NULL). Used by finalizePayrun() to fold it into the freshly-created
     * next draft payrun.
     *
     * @return array employee_id => ['total' => float, 'ids' => int[]]
     */
    private function getPendingCarryForwardMap(int $orgId): array
    {
        $rows = DB::raw(
            "SELECT id, employee_id, overtime_amount
             FROM overtime_approvals
             WHERE organization_id = :org_id
               AND status = 'approved'
               AND resolution = 'carry_forward'
               AND resolved_payrun_id IS NULL
               AND salary_included = 0",
            [':org_id' => $orgId]
        );

        $map = [];
        foreach ($rows as $row) {
            $empId = $row->employee_id;
            if (!isset($map[$empId])) {
                $map[$empId] = ['total' => 0.00, 'ids' => []];
            }
            $map[$empId]['total'] += (float) $row->overtime_amount;
            $map[$empId]['ids'][]  = $row->id;
        }

        return $map;
    }

    // =========================================================================
    // Audit log helper (keep in sync with original PayrunController)
    // =========================================================================

    private function createAuditLog($orgId, $userId, $entityType, $entityId, $action, $details = null)
    {
        try {
            DB::table('audit_logs')->insert([
                'organization_id' => $orgId,
                'user_id'         => $userId,
                'entity_type'     => $entityType,
                'entity_id'       => $entityId,
                'action'          => $action,
                'details'         => $details ? json_encode($details) : null,
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Exception $e) {
            error_log("Failed to create audit log: " . $e->getMessage());
        }
    }

    /**
     * Date the salaries are paid; it decides the P9 month.
     * Order: payment_date in the request, today for adjustment runs,
     * the organisation's default payday, the period end.
     */
    private function resolvePaymentDate(int $orgId, object $payrun): string
    {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $given = $body['payment_date'] ?? null;
        if (is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $given)) {
            return $given;
        }
        if (($payrun->payrun_type ?? '') === 'off_cycle') {
            return date('Y-m-d');
        }

        $org = DB::raw("SELECT default_payday FROM organizations WHERE id = :id", [':id' => $orgId]);
        $day = (int) ($org[0]->default_payday ?? 0);
        $end = strtotime($payrun->pay_period_end);
        if ($day < 1) {
            return date('Y-m-d', $end);
        }
        return date('Y-m-', $end) . sprintf('%02d', min($day, (int) date('t', $end)));
    }
}