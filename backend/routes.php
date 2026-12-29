<?php

use App\Services\Router;
use App\Controllers\OrganizationController;
use App\Controllers\OrganizationConfigController;
use App\Controllers\UserController;
use App\Controllers\UserPreferenceController;
use App\Controllers\EmployeeController;
use App\Controllers\PayrunController;
use App\Controllers\PayrunDetailController;
use App\Controllers\AuditLogController;
use App\Controllers\LeaveController;
use App\Controllers\NotificationController;
use App\Controllers\AuthController;
use App\Controllers\DevController;
use App\Controllers\PayrollController;
use App\Controllers\DepartmentController;
use App\Controllers\JobTitleController;
use App\Controllers\PayslipController;
use App\Controllers\LoanController;
use App\Controllers\CheckoffLoanController;
use App\Controllers\P9Controller;
use App\Controllers\SubscriptionController;
use App\Controllers\RegistrationController;
use App\Controllers\ReimbursementController;
use App\Controllers\ReimbursementItemController;
use App\Controllers\AttendanceController;
use App\Controllers\AttendanceDeductionController;
use App\Controllers\PublicHolidayController;
use App\Controllers\OvertimeApprovalController;
use App\Controllers\OvertimeRequestController;
use App\Controllers\CountryController;
use App\Controllers\CountyController;
use App\Controllers\AllowanceTypeController;
use App\Controllers\DocumentTemplateController;
use App\Controllers\EmployeeAllowanceController;
use App\Controllers\AdvanceController;

// Authentication routes - NO authentication required
Router::post('/api/v1/auth/login', [AuthController::getInstance(), 'login']);
Router::post('/api/v1/auth/register', AuthController::class . '@register');
Router::post('/api/v1/auth/register/employee', AuthController::class . '@registerEmployee');
Router::post('/api/v1/auth/check-email', AuthController::class . '@checkEmail');
Router::post('/api/v1/auth/refresh', AuthController::class . '@refreshToken');

// Authenticated routes
Router::post('/api/v1/auth/logout',  [AuthController::getInstance(), 'logout'], ['AuthMiddleware']);
Router::get('/api/v1/auth/me', [AuthController::getInstance(), 'me'], ['AuthMiddleware']);

// The signed-in user's own display preferences
Router::get('/api/v1/auth/preferences', UserPreferenceController::class . '@show', ['AuthMiddleware']);
Router::put('/api/v1/auth/preferences', UserPreferenceController::class . '@update', ['AuthMiddleware']);

// DEV ONLY - real accounts for the login page's "Demo accounts" panel.
// Answers 404 unless APP_ENVIRONMENT="Development" AND DEV_DEMO_CREDENTIALS="true".
Router::get('/api/v1/dev/demo-credentials', DevController::class . '@demoCredentials');

// Add this route for getting organization details
Router::get('api/v1/organizations/{org_id}/details', OrganizationController::class . '@showDetails', [
    'AuthMiddleware',
    'OrganizationAuthorizationMiddleware'
]);

// This lists all organization for super_Admin managament
Router::get('api/v1/organizations', OrganizationController::class . '@index', [
    ['AuthMiddleware', ['super_admin']],
]);

// Also update the existing organization routes to use proper authentication
Router::get('api/v1/organizations/{id}', OrganizationController::class . '@show', [
    'AuthMiddleware',
    'OrganizationAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{id}', OrganizationController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'finance_manager']],
    'OrganizationAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{id}', OrganizationController::class . '@destroy', [
    ['AuthMiddleware', ['admin']],
    'OrganizationAuthorizationMiddleware'
]);

// Organization Config routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/configs', OrganizationConfigController::class . '@index', [
    'AuthMiddleware',
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/configs/{id}', OrganizationConfigController::class . '@show', [
    'AuthMiddleware',
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/configs', OrganizationConfigController::class . '@store', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/configs/{id}', OrganizationConfigController::class . '@update', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/configs/{id}', OrganizationConfigController::class . '@update', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/configs/{id}', OrganizationConfigController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

// Configuration approval/rejection routes
Router::post('api/v1/organizations/{org_id}/configs/{id}/approve', OrganizationConfigController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/configs/{id}/reject', OrganizationConfigController::class . '@reject', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

// Pending approvals route
Router::get('api/v1/organizations/{org_id}/configs/pending', OrganizationConfigController::class . '@getPendingApprovals', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

// Bulk operations (optional)
Router::post('api/v1/organizations/{org_id}/configs/bulk-import', OrganizationConfigController::class . '@bulkImport', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'OrganizationConfigAuthorizationMiddleware'
]);

// User routes with authentication
Router::resource('api/v1/users', UserController::class, ['AuthMiddleware']);

// =============================================================================
// COUNTRY & COUNTY MODULE (Global reference data — not organization-scoped)
// Roles: super_admin only, enforced inline on AuthMiddleware.
// =============================================================================

// ---------------------------------------------------------------------------
// Countries
// ---------------------------------------------------------------------------

// GET /api/v1/countries?search=&is_active=&page=&per_page=
Router::get('api/v1/countries', CountryController::class . '@index', [
    // ['AuthMiddleware', ['super_admin', 'admin']],
]);

// GET /api/v1/countries/{id}
Router::get('api/v1/countries/{id}', CountryController::class . '@show', [
    // ['AuthMiddleware', ['super_admin', 'admin']],
]);

// POST /api/v1/countries
// Body: { name, iso2, iso3, phone_code?, currency_code?, currency_symbol?, timezone?, is_active? }
Router::post('api/v1/countries', CountryController::class . '@store', [
    ['AuthMiddleware', ['super_admin']],
]);

// PUT /api/v1/countries/{id}
Router::put('api/v1/countries/{id}', CountryController::class . '@update', [
    ['AuthMiddleware', ['super_admin']],
]);

// PATCH /api/v1/countries/{id}
Router::patch('api/v1/countries/{id}', CountryController::class . '@update', [
    ['AuthMiddleware', ['super_admin']],
]);

// DELETE /api/v1/countries/{id}
// Soft-delete (is_active = 0) — see CountryController::destroy()
Router::delete('api/v1/countries/{id}', CountryController::class . '@destroy', [
    ['AuthMiddleware', ['super_admin']],
]);

// ---------------------------------------------------------------------------
// Counties (nested under a country for listing/creation, flat for detail ops)
// ---------------------------------------------------------------------------

// GET /api/v1/countries/{country_id}/counties?search=&is_active=&page=&per_page=
Router::get('api/v1/countries/{country_id}/counties', CountyController::class . '@index', [
    // ['AuthMiddleware', ['super_admin', 'admin']],
]);

// GET /api/v1/counties/{id}
Router::get('api/v1/counties/{id}', CountyController::class . '@show', [
    // ['AuthMiddleware', ['super_admin', 'admin']],
]);

// POST /api/v1/countries/{country_id}/counties
// Body: { name, code?, is_active? }
Router::post('api/v1/countries/{country_id}/counties', CountyController::class . '@store', [
    ['AuthMiddleware', ['super_admin']],
]);

// PUT /api/v1/counties/{id}
Router::put('api/v1/counties/{id}', CountyController::class . '@update', [
    ['AuthMiddleware', ['super_admin']],
]);

// PATCH /api/v1/counties/{id}
Router::patch('api/v1/counties/{id}', CountyController::class . '@update', [
    ['AuthMiddleware', ['super_admin']],
]);

// DELETE /api/v1/counties/{id}
// Soft-delete (is_active = 0) — see CountyController::destroy()
Router::delete('api/v1/counties/{id}', CountyController::class . '@destroy', [
    ['AuthMiddleware', ['super_admin']],
]);

// Employee routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/employees', EmployeeController::class . '@index', [
    'AuthMiddleware',
    'EmployeeAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/employees/{id}', EmployeeController::class . '@show', [
    'AuthMiddleware',
    'EmployeeAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/employees', EmployeeController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'EmployeeAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/employees/{id}', EmployeeController::class . '@update', [
    'AuthMiddleware',
    'EmployeeAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/employees/{id}', EmployeeController::class . '@update', [
    'AuthMiddleware',
    'EmployeeAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/employees/{id}', EmployeeController::class . '@delete', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'EmployeeAuthorizationMiddleware'
]);

// Special employee data access routes
Router::get('api/v1/organizations/{org_id}/employees/{id}/payroll-data', EmployeeController::class . '@getPayrollData', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer']],
    'EmployeeAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/employees/{id}/financial-data', EmployeeController::class . '@getFinancialData', [
    ['AuthMiddleware', ['admin', 'finance_manager', 'accountant', 'auditor']],
    'EmployeeAuthorizationMiddleware'
]);

// ── Employee bulk import/export ─────────────────────────────────────────────
// Field definitions for the import mapping wizard
Router::get('api/v1/organizations/{org_id}/employees/import/fields', EmployeeController::class . '@importFields', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'EmployeeAuthorizationMiddleware'
]);

// Bulk create/update employees from an uploaded, pre-mapped CSV
Router::post('api/v1/organizations/{org_id}/employees/import', EmployeeController::class . '@import', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'EmployeeAuthorizationMiddleware'
]);

// Download all employees as CSV
Router::get('api/v1/organizations/{org_id}/employees/export', EmployeeController::class . '@export', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'EmployeeAuthorizationMiddleware'
]);

// Payrun routes with comprehensive authentication and authorization
Router::post('api/v1/organizations/{org_id}/payruns', PayrunController::class . '@store', [
    'AuthMiddleware',
    'PayrunAuthorizationMiddleware'
]);

// NOTE: the old POST /payruns/bootstrap endpoint has been removed.
// GET /payruns below now auto-creates + processes the first payrun for a
// brand-new org itself (see PayrunController::index()), so no separate
// bootstrap round-trip is needed from the frontend.
Router::get('api/v1/organizations/{org_id}/payruns', PayrunController::class . '@index', [
    'AuthMiddleware',
    'PayrunAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/payrun/{payrun_id}', PayrunController::class . '@show', [
    'AuthMiddleware',
    'PayrunAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/payrun/{payrun_id}', PayrunController::class . '@update', [
    'AuthMiddleware',
    'PayrunAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/payrun/{payrun_id}', PayrunController::class . '@destroy', [
    'AuthMiddleware',
    'PayrunAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/payrun/{payrun_id}/process', PayrunController::class . '@processPayrun', [
    ['AuthMiddleware', ['admin', 'super_admin', 'payroll_manager', 'payroll_officer']],
    'PayrunAuthorizationMiddleware'
]);

// Review a payrun (draft → reviewed)
// Allowed roles: admin, payroll_manager, hr_manager, payroll_officer
Router::post('api/v1/organizations/{org_id}/payrun/{payrun_id}/review', PayrunController::class . '@reviewPayrun', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'hr_manager', 'payroll_officer']],
    'PayrunAuthorizationMiddleware'
]);

// Finalize a payrun (reviewed → finalized) — also auto-creates next draft payrun
// Allowed roles: admin, payroll_manager, finance_manager
Router::post('api/v1/organizations/{org_id}/payrun/{payrun_id}/finalize', PayrunController::class . '@finalizePayrun', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'PayrunAuthorizationMiddleware'
]);

// Re-open a reviewed payrun (reviewed → draft) — e.g. to add late overtime or
// fix an accidental input before finalization. Blocked once a bank file has
// been generated or a statutory remittance has posted for the payrun.
// Body (optional): { "reason": "..." }
// Allowed roles: admin, payroll_manager, hr_manager, payroll_officer
Router::post('api/v1/organizations/{org_id}/payrun/{payrun_id}/reopen', PayrunController::class . '@reopenPayrun', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'hr_manager', 'payroll_officer']],
    'PayrunAuthorizationMiddleware'
]);

// Audit Log routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/audit-logs', AuditLogController::class . '@index', [
    'AuthMiddleware',
    'AuditLogAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/audit-logs/{id}', AuditLogController::class . '@show', [
    'AuthMiddleware',
    'AuditLogAuthorizationMiddleware'
]);

// =============================================================================
// Reimbursement routes
// =============================================================================

// ---- Claims (master record) ------------------------------------------------
Router::get('api/v1/organizations/{org_id}/reimbursements', ReimbursementController::class . '@index', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursements', ReimbursementController::class . '@store', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/reimbursement/{id}', ReimbursementController::class . '@show', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/reimbursement/{id}', ReimbursementController::class . '@update', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/cancel', ReimbursementController::class . '@cancel', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

// ---- Line items (receipts) --------------------------------------------------
Router::get('api/v1/organizations/{org_id}/reimbursement/{reimbursement_id}/items', ReimbursementItemController::class . '@index', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{reimbursement_id}/items', ReimbursementItemController::class . '@store', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/reimbursement/{reimbursement_id}/items/{item_id}', ReimbursementItemController::class . '@update', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/reimbursement/{reimbursement_id}/items/{item_id}', ReimbursementItemController::class . '@destroy', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

// ---- Approval workflow (manager -> HR -> finance, auto-skips as configured) -
Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/approve', ReimbursementController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'hr_manager', 'finance_manager', 'department_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/reject', ReimbursementController::class . '@reject', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'hr_manager', 'finance_manager', 'department_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/request-clarification', ReimbursementController::class . '@requestClarification', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'hr_manager', 'finance_manager', 'department_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

// ---- Disputes ----------------------------------------------------------------
Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/dispute', ReimbursementController::class . '@dispute', [
    'AuthMiddleware',
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/resolve-dispute', ReimbursementController::class . '@resolveDispute', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

// ---- Payment processing -------------------------------------------------------
Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/process-payment', ReimbursementController::class . '@processPayment', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager', 'accountant']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/confirm-payment', ReimbursementController::class . '@confirmPayment', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager', 'accountant']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/fail-payment', ReimbursementController::class . '@failPayment', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager', 'accountant']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/reverse', ReimbursementController::class . '@reverse', [
    ['AuthMiddleware', ['admin', 'finance_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

// ---- Payroll attachment --------------------------------------------------------
Router::post('api/v1/organizations/{org_id}/reimbursement/{id}/attach-payrun', ReimbursementController::class . '@attachToPayrun', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/reimbursement/payrun/{payrun_id}/mark-paid', ReimbursementController::class . '@markPayrollReimbursementsPaid', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'ReimbursementAuthorizationMiddleware'
]);

// Payrun Details routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/payrun/{payrun_id}/employees', PayrunDetailController::class . '@getEmployees', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/payrun/{payrun_id}/details', PayrunDetailController::class . '@index', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/payrun/{payrun_id}/details', PayrunDetailController::class . '@create', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/payrun/{payrun_id}/details/{id}', PayrunDetailController::class . '@show', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/payrun/{payrun_id}/details/{id}/deductions
// Itemized breakdown of the payrun_deductions rows behind a detail's
// total_deductions figure (PAYE, NSSF, SHIF, Housing Levy, loans, advances,
// and the lateness/early-leave attendance bucket with its per-day rows nested).
Router::get('api/v1/organizations/{org_id}/payrun/{payrun_id}/details/{id}/deductions', PayrunDetailController::class . '@deductions', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/payrun/{payrun_id}/details/{id}', PayrunDetailController::class . '@update', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/payrun/{payrun_id}/details/{id}', PayrunDetailController::class . '@delete', [
    'AuthMiddleware',
    'PayrunDetailAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/p9-forms/statistics
// Aggregate totals grouped by year and status (uses 4 stored total columns directly).
// Roles: admin, hr_manager, payroll_manager, payroll_officer, finance_manager, auditor
Router::get('api/v1/organizations/{org_id}/p9-forms/statistics', P9Controller::class . '@statistics', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'auditor']],
    'P9AuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/p9-forms/bulk-send
// Mark all 'generated' P9 forms for a given year as 'sent' in one call.
// Body: { "year": 2024 }
// Roles: admin, payroll_manager
// NOTE: replaces old bulk-finalize — status lifecycle is generated→sent→filed
Router::post('api/v1/organizations/{org_id}/p9-forms/bulk-send', P9Controller::class . '@bulkSend', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'P9AuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/p9-forms/generate
// Generate (or re-generate) P9 forms for a given year.
// Body: { "year": 2024, "employee_ids": [1,2,3], "regenerate": false }
// Roles: admin, payroll_manager, payroll_officer
Router::post('api/v1/organizations/{org_id}/p9-forms/generate', P9Controller::class . '@generate', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'P9AuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Collection
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/p9-forms
// Paginated list. Supports ?year, ?employee_id, ?status, ?department_id, ?page, ?per_page
// Roles: all authenticated org members (employees scoped to own records by middleware)
Router::get('api/v1/organizations/{org_id}/p9-forms', P9Controller::class . '@index', [
    'AuthMiddleware',
    'P9AuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Single P9 form
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/p9-forms/{id}
// Returns header + decoded monthly_data breakdown.
// Roles: all authenticated (employees own only, dept managers team only — enforced by middleware)
// Live or saved P9A card: ?employee_id=&year=[&version=]. Keep above /{id}.
Router::get('api/v1/organizations/{org_id}/p9-forms/preview', P9Controller::class . '@preview', [
    'AuthMiddleware',
    'P9AuthorizationMiddleware',
]);

Router::get('api/v1/organizations/{org_id}/p9-forms/pdf', P9Controller::class . '@pdf', [
    'AuthMiddleware',
    'P9AuthorizationMiddleware',
]);

Router::get('api/v1/organizations/{org_id}/p9-forms/{id}', P9Controller::class . '@show', [
    'AuthMiddleware',
    'P9AuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/p9-forms/{id}/send
// Advance status: generated → sent (P9 distributed to employee).
// NOTE: replaces old /finalize — lifecycle step is now 'sent' not 'finalized'
// Roles: admin, payroll_manager, payroll_officer
Router::post('api/v1/organizations/{org_id}/p9-forms/{id}/send', P9Controller::class . '@markSent', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'P9AuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/p9-forms/{id}/file
// Advance status: sent → filed (submitted to KRA).
// Body (optional): { "pdfpath": "/storage/p9/2024/P9-2024-EMP001.pdf" }
// NOTE: replaces old /mark-submitted — maps to p9forms.status = 'filed'
// Roles: admin, payroll_manager
Router::post('api/v1/organizations/{org_id}/p9-forms/{id}/file', P9Controller::class . '@markFiled', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'P9AuthorizationMiddleware',
]);

// PATCH /api/v1/organizations/{org_id}/p9-forms/{id}/pdf-path
// Store the server PDF path after PDF generation.
// Body: { "pdfpath": "/storage/p9/2024/P9-2024-EMP001.pdf" }
// Roles: admin, payroll_manager, payroll_officer
Router::patch('api/v1/organizations/{org_id}/p9-forms/{id}/pdf-path', P9Controller::class . '@updatePdfPath', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'P9AuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Employee-scoped
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/employees/{id}/p9-forms
// All P9 forms for one employee across all years (monthly_data excluded from list).
// Roles: all authenticated (employees own only — enforced by middleware)
Router::get('api/v1/organizations/{org_id}/employees/{id}/p9-forms', P9Controller::class . '@employeeP9s', [
    'AuthMiddleware',
    'P9AuthorizationMiddleware',
]);

// Department routes

// List all departments
Router::get('api/v1/organizations/{org_id}/departments', DepartmentController::class . '@index', [
    'AuthMiddleware',
    'DepartmentAuthorizationMiddleware'
]);

// Get a single department
Router::get('api/v1/organizations/{org_id}/departments/{id}', DepartmentController::class . '@show', [
    'AuthMiddleware',
    'DepartmentAuthorizationMiddleware'
]);

// Create a department — admin, hr_manager only
Router::post('api/v1/organizations/{org_id}/departments', DepartmentController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'DepartmentAuthorizationMiddleware'
]);

// Update a department — admin, hr_manager only
Router::put('api/v1/organizations/{org_id}/departments/{id}', DepartmentController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'DepartmentAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/departments/{id}', DepartmentController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'DepartmentAuthorizationMiddleware'
]);

// Soft-delete (deactivate) a department — admin, hr_manager only
Router::delete('api/v1/organizations/{org_id}/departments/{id}', DepartmentController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'DepartmentAuthorizationMiddleware'
]);

// Assign or change department head — admin, hr_manager only
Router::post('api/v1/organizations/{org_id}/departments/{id}/assign-head', DepartmentController::class . '@assignHead', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'DepartmentAuthorizationMiddleware'
]);

// List employees in a department
Router::get('api/v1/organizations/{org_id}/departments/{id}/employees', DepartmentController::class . '@employees', [
    'AuthMiddleware',
    'DepartmentAuthorizationMiddleware'
]);

// Job title routes

// List job titles — ?department_id=&search=&with_minimal=1&page=&per_page=
// with_minimal=1 is what the employee drawer uses once a department is picked.
Router::get('api/v1/organizations/{org_id}/job-titles', JobTitleController::class . '@index', [
    'AuthMiddleware',
    'JobTitleAuthorizationMiddleware'
]);

// Get a single job title
Router::get('api/v1/organizations/{org_id}/job-titles/{id}', JobTitleController::class . '@show', [
    'AuthMiddleware',
    'JobTitleAuthorizationMiddleware'
]);

// Create a job title — admin, hr_manager only. Body: { title, department_id, grade? }
// department_id is required. Also backs the employee drawer's inline quick-add.
Router::post('api/v1/organizations/{org_id}/job-titles', JobTitleController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'JobTitleAuthorizationMiddleware'
]);

// Update a job title — admin, hr_manager only
Router::put('api/v1/organizations/{org_id}/job-titles/{id}', JobTitleController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'JobTitleAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/job-titles/{id}', JobTitleController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'JobTitleAuthorizationMiddleware'
]);

// Delete a job title (hard delete — job_titles has no is_active column) — admin, hr_manager only
Router::delete('api/v1/organizations/{org_id}/job-titles/{id}', JobTitleController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'JobTitleAuthorizationMiddleware'
]);

// Leave routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/leaves', LeaveController::class . '@index', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/leaves/{id}', LeaveController::class . '@show', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/leaves', LeaveController::class . '@store', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

Router::put('api/v1/organizations/{org_id}/leaves/{id}', LeaveController::class . '@update', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/leaves/{id}', LeaveController::class . '@update', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/leaves/{id}', LeaveController::class . '@destroy', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

// Leave approval/rejection routes - no need to pass approver_id
Router::post('api/v1/organizations/{org_id}/leaves/{id}/approve', LeaveController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'hr_officer', 'department_manager']],
    'LeaveAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/leaves/{id}/reject', LeaveController::class . '@reject', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'hr_officer', 'department_manager']],
    'LeaveAuthorizationMiddleware'
]);

// Employee leave routes
Router::get('api/v1/organizations/{org_id}/employees/{id}/leaves', LeaveController::class . '@myLeaves', [
    'AuthMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/employees/{id}/leaves', LeaveController::class . '@applyLeave', [
    'AuthMiddleware'
]);

// 1. CANCEL — employee cancels their own pending leave
Router::patch('api/v1/organizations/{org_id}/leaves/{id}/cancel', LeaveController::class . '@cancel', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

// 2. ASSIGN RELIEVER — update reliever on an existing leave
//    Was assignReliever($id) scoped only by leave ID — now also scoped by org
Router::put('api/v1/organizations/{org_id}/leaves/{id}/assign-reliever', LeaveController::class . '@assignReliever', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'hr_officer', 'department_manager']],
    'LeaveAuthorizationMiddleware'
]);

// 5. LEAVE TYPES — list all active leave types for an org
Router::get('api/v1/organizations/{org_id}/leave-types', LeaveController::class . '@getLeaveTypes', [
    'AuthMiddleware',
    'LeaveAuthorizationMiddleware'
]);

// ADD THESE THREE BELOW:

// Create a new leave type — admin, hr_manager only
Router::post('api/v1/organizations/{org_id}/leave-types', LeaveController::class . '@storeLeaveType', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LeaveAuthorizationMiddleware'
]);

// Update a leave type — admin, hr_manager only
Router::put('api/v1/organizations/{org_id}/leave-types/{type_id}', LeaveController::class . '@updateLeaveType', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LeaveAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/leave-types/{type_id}', LeaveController::class . '@updateLeaveType', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LeaveAuthorizationMiddleware'
]);

// Delete (deactivate) a leave type — admin only
Router::delete('api/v1/organizations/{org_id}/leave-types/{type_id}', LeaveController::class . '@destroyLeaveType', [
    ['AuthMiddleware', ['admin']],
    'LeaveAuthorizationMiddleware'
]);

// Notification routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/notifications', NotificationController::class . '@index', [
    'AuthMiddleware',
    'NotificationAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/notifications/{id}', NotificationController::class . '@show', [
    'AuthMiddleware',
    'NotificationAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/notifications/{id}/read', NotificationController::class . '@markAsRead', [
    'AuthMiddleware',
    'NotificationAuthorizationMiddleware'
]);

Router::patch('api/v1/organizations/{org_id}/notifications/mark-all-read', NotificationController::class . '@markAllAsRead', [
    'AuthMiddleware',
    'NotificationAuthorizationMiddleware'
]);

Router::delete('api/v1/organizations/{org_id}/notifications/{id}', NotificationController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'NotificationAuthorizationMiddleware'
]);

// Payroll routes with comprehensive authentication and authorization
Router::get('api/v1/organizations/{org_id}/payrolls', PayrollController::class . '@index', [
    'AuthMiddleware',
    'PayrollAuthorizationMiddleware'
]);

Router::get('api/v1/organizations/{org_id}/payrolls/{id}', PayrollController::class . '@show', [
    'AuthMiddleware',
    'PayrollAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/payrolls', PayrollController::class . '@store', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'PayrollAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/payrolls/{id}/approve', PayrollController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager']],
    'PayrollAuthorizationMiddleware'
]);

Router::post('api/v1/organizations/{org_id}/payrolls/{id}/pay', PayrollController::class . '@pay', [
    ['AuthMiddleware', ['admin', 'finance_manager']],
    'PayrollAuthorizationMiddleware'
]);



// ---------------------------------------------------------------------------
// Payslips
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/payslips/statistics
// Roles: admin, payroll_manager, finance_manager, hr_manager, auditor
Router::get('api/v1/organizations/{org_id}/payslips/statistics', PayslipController::class . '@statistics', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'finance_manager', 'hr_manager', 'auditor']],
    'PayslipAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/payslips
// ?status=generated|sent|acknowledged &payrun_id= &employee_id= &month= &year= &page= &per_page=
// Roles: all authenticated org members (employees see own only, enforced by middleware)
Router::get('api/v1/organizations/{org_id}/payslips', PayslipController::class . '@index', [
    'AuthMiddleware',
    'PayslipAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Single payslip
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/payslips/{id}
// Roles: all authenticated (scoped by middleware per role)
Router::get('api/v1/organizations/{org_id}/payslips/{id}', PayslipController::class . '@show', [
    'AuthMiddleware',
    'PayslipAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/payslips/{id}/acknowledge
// Employee marks their own payslip as acknowledged (sent → acknowledged)
// Roles: employee (own only), admin, payroll_manager
Router::post('api/v1/organizations/{org_id}/payslips/{id}/acknowledge', PayslipController::class . '@acknowledge', [
    'AuthMiddleware',
    'PayslipAuthorizationMiddleware',
]);

// PATCH /api/v1/organizations/{org_id}/payslips/{id}/pdf-path
// Store server PDF path after PDF generation
// Body: { "pdf_path": "/storage/payslips/2024/04/PAYSLIP-2024-04-EMP133.pdf" }
// Roles: admin, payroll_manager, payroll_officer
Router::patch('api/v1/organizations/{org_id}/payslips/{id}/pdf-path', PayslipController::class . '@updatePdfPath', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'PayslipAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/payslips/{id}/download
// Streams the stored payslip PDF (generated from the active template version).
// Roles: org-wide (admin, payroll_manager, finance_manager, auditor), department/team scoped
//        (payroll_officer, hr_*, department_manager) and employees for their OWN payslips only.
// Scope + tenant checks live in PayslipDownloadMiddleware.
Router::get('api/v1/organizations/{org_id}/payslips/{id}/download', PayslipController::class . '@download', [
    'AuthMiddleware',
    'PayslipDownloadMiddleware',
    ['RateLimitMiddleware', ['bucket' => 'payslip_download', 'limit' => 60, 'window' => 60]],
]);

// ---------------------------------------------------------------------------
// Employee-scoped
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/employees/{id}/payslips
// All payslips for one employee across all payruns
// Roles: all authenticated (scoped by middleware per role)
Router::get('api/v1/organizations/{org_id}/employees/{id}/payslips', PayslipController::class . '@employeePayslips', [
    'AuthMiddleware',
    'PayslipAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Payrun-scoped payslip routes
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips
// All payslips for a specific payrun (role-scoped)
// Roles: all authenticated (scoped by middleware per role)
Router::get('api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips', PayslipController::class . '@payrunPayslips', [
    'AuthMiddleware',
    'PayslipAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/generate
// Generate payslips from a finalized payrun.
// Body (optional): { "employee_ids": [1, 2, 3], "regenerate": false }
// Roles: admin, payroll_manager, payroll_officer
Router::post('api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/generate', PayslipController::class . '@generate', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'PayslipAuthorizationMiddleware',
    ['RateLimitMiddleware', ['bucket' => 'payslip_generate', 'limit' => 5, 'window' => 60]],
]);

// POST /api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/bulk-send
// Mark all generated payslips in a payrun as sent in one call.
// Roles: admin, payroll_manager
Router::post('api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/bulk-send', PayslipController::class . '@bulkSend', [
    ['AuthMiddleware', ['admin', 'payroll_manager']],
    'PayslipAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/{id}/send
// Send a single payslip to the employee (generated → sent).
// Roles: admin, payroll_manager, payroll_officer, hr_officer
Router::post('api/v1/organizations/{org_id}/payruns/{payrun_id}/payslips/{id}/send', PayslipController::class . '@send', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer', 'hr_officer']],
    'PayslipAuthorizationMiddleware',
]);


// =============================================================================
// LOAN ROUTES
// Paste these into routes.php alongside the Leave routes block.
// =============================================================================

// GET /api/v1/organizations/{org_id}/loan-types
// Lists all active, approved loan configs for an org.
// Roles: all authenticated org members
Router::get('api/v1/organizations/{org_id}/loan-types', LoanController::class . '@getLoanTypes', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Org-level loan collection
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/loans
// ?status=pending|approved|rejected|repaid &config_id= &employee_id= &month= &year= &page= &per_page=
// Visibility: admin/hr/finance/payroll → full org; dept_manager/hr_officer → team only; employee → own only
Router::get('api/v1/organizations/{org_id}/loans', LoanController::class . '@index', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// Check-off loans (bank / SACCO). Registered before the {loan_id} routes.
Router::post('api/v1/organizations/{org_id}/loans/check-off', CheckoffLoanController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'employee']],
    'LoanAuthorizationMiddleware',
]);
foreach (['approve', 'reject', 'update', 'stop'] as $checkoffAction) {
    Router::post("api/v1/organizations/{org_id}/loans/{loan_id}/check-off/{$checkoffAction}", CheckoffLoanController::class . "@{$checkoffAction}", [
        ['AuthMiddleware', ['admin']],
        'LoanAuthorizationMiddleware',
    ]);
}
Router::get('api/v1/organizations/{org_id}/loans/{loan_id}/check-off/form', CheckoffLoanController::class . '@form', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans
// HR / Admin creates a loan on behalf of an employee.
// Body: { "employee_id", "config_id", "amount", "start_date", "end_date"?,
//         "interest_rate"?, "monthly_deduction"?, "purpose"? }
// Roles: admin, hr_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/loans', LoanController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Single loan
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/loans/{loan_id}
// Roles: all authenticated (scoped by middleware per role)
Router::get('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@show', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// PUT /api/v1/organizations/{org_id}/loans/{loan_id}
// Update a pending loan (amount, dates, purpose, monthly_deduction).
// Roles: admin, hr_manager, payroll_manager
Router::put('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

Router::patch('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// DELETE /api/v1/organizations/{org_id}/loans/{loan_id}
// Hard-delete; only pending loans.
// Roles: admin, hr_manager
Router::delete('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Loan lifecycle actions
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/approve
// Advance status: pending → approved.
// Roles: admin, hr_manager, finance_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/approve', LoanController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'finance_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/reject
// Advance status: pending → rejected.
// Body (optional): { "rejection_reason": "..." }
// Roles: admin, hr_manager, finance_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/reject', LoanController::class . '@reject', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'finance_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Repayments
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/repayments
// Record a repayment instalment (manual or payroll deduction).
// Body: { "amount", "repayment_date", "method"?, "notes"?, "payrun_id"? }
// Roles: admin, payroll_manager, payroll_officer, finance_manager
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/repayments', LoanController::class . '@recordRepayment', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer', 'finance_manager']],
    'LoanAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/loans/{loan_id}/repayments
// Full repayment history for one loan.
// Roles: admin, hr_manager, finance_manager, payroll_manager, payroll_officer, auditor
//        + the employee who owns the loan (enforced in controller)
Router::get('api/v1/organizations/{org_id}/loans/{loan_id}/repayments', LoanController::class . '@repaymentHistory', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Employee self-service
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/employees/{emp_id}/loans
// Employee submits their own loan application.
// Roles: all authenticated (controller enforces self-only for 'employee' role)
Router::post('api/v1/organizations/{org_id}/employees/{emp_id}/loans', LoanController::class . '@applyLoan', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/employees/{emp_id}/loans
// All loans for one employee across all time.
// Roles: all authenticated (scoped per role in controller)
Router::get('api/v1/organizations/{org_id}/employees/{emp_id}/loans', LoanController::class . '@employeeLoans', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

Router::post('/api/v1/register', RegistrationController::class . '@register');

// =============================================================================
// SUBSCRIPTION / PAYMENT
// =============================================================================

// POST /api/v1/subscription/initiate-payment
// No auth middleware — guarded internally by requiring org + subscription IDs.
// Sends M-Pesa STK push and records payment_transactions row.
Router::post('/api/v1/subscription/initiate-payment', SubscriptionController::class . '@initiatePayment');

// POST /api/v1/subscription/mpesa-callback
// Public — called by Safaricom Daraja servers after the customer pays.
// MUST always return HTTP 200 { ResultCode: 0 } or Daraja will retry.
Router::post('/api/v1/subscription/mpesa-callback', SubscriptionController::class . '@mpesaCallback');

// GET /api/v1/subscription/payment-status?checkout_request_id=xxx
// Polling endpoint — frontend calls every 3 s while waiting for M-Pesa confirmation.
// Returns { success, status } and, once completed, { token } for the frontend to store.
Router::get('/api/v1/subscription/payment-status', SubscriptionController::class . '@paymentStatus');

Router::get('/api/v1/subscription/plans', SubscriptionController::class . '@getPlans');

Router::get('/api/v1/subscription/current', SubscriptionController::class . '@getCurrentSubscription', [
    'AuthMiddleware',
]);

// =============================================================================
// SUBSCRIPTION PLANS — ADMIN MANAGEMENT (super_admin only)
// =============================================================================

// GET /api/v1/subscription-plans
// Lists ALL plans (active + inactive) — used by the platform-admin plan table.
Router::get('api/v1/subscription-plans', SubscriptionController::class . '@getAllPlans', [
    ['AuthMiddleware', ['super_admin']],
]);

// POST /api/v1/subscription-plans
Router::post('api/v1/subscription-plans', SubscriptionController::class . '@storePlan', [
    ['AuthMiddleware', ['super_admin']],
]);

// PUT /api/v1/subscription-plans/{id}
Router::put('api/v1/subscription-plans/{id}', SubscriptionController::class . '@updatePlan', [
    ['AuthMiddleware', ['super_admin']],
]);

// DELETE /api/v1/subscription-plans/{id}
// Soft delete — sets is_active = 0.
Router::delete('api/v1/subscription-plans/{id}', SubscriptionController::class . '@destroyPlan', [
    ['AuthMiddleware', ['super_admin']],
]);

// =============================================================================
// ORGANIZATION SETUP WIZARD
// POST /api/v1/organization/complete-setup
// Auth-guarded (admin only). Accepts all wizard fields and marks setup_completed = 1.
// =============================================================================
Router::post('/api/v1/organization/complete-setup', OrganizationController::class . '@completeSetup', [
    ['AuthMiddleware', ['admin']],
]);

// Test route
Router::get('/api/test', function ($d) {
    echo json_encode($d);
});

// =============================================================================
// LOAN ROUTES  — replace the existing LOAN ROUTES block in routes.php
// =============================================================================

// GET /api/v1/organizations/{org_id}/loan-types
// Lists all active, approved loan configs for an org, including finance_threshold.
// Roles: all authenticated org members
Router::get('api/v1/organizations/{org_id}/loan-types', LoanController::class . '@getLoanTypes', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Org-level loan collection
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/loans
// ?status=pending|validated|system_rejected|manager_approved|manager_rejected|
//         hr_approved|hr_rejected|compliance_review|finance_approved|finance_rejected|
//         approved|active|rejected|repaid|appealed
// &config_id= &employee_id= &month= &year= &page= &per_page=
// Visibility: admin/hr/finance/payroll → full org; dept_manager/hr_officer → team; employee → own
Router::get('api/v1/organizations/{org_id}/loans', LoanController::class . '@index', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans
// HR / Admin creates a loan on behalf of an employee. System validation runs immediately.
// Body: { "employee_id", "config_id", "amount", "start_date", "end_date"?,
//         "interest_rate"?, "monthly_deduction"?, "purpose"? }
// Roles: admin, hr_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/loans', LoanController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Single loan — read, update, delete
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/loans/{loan_id}
// Roles: all authenticated (scoped by middleware per role)
Router::get('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@show', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// PUT|PATCH /api/v1/organizations/{org_id}/loans/{loan_id}
// Update a loan that is still in pending|validated state.
// Body (all optional): { amount, start_date, end_date, monthly_deduction, interest_rate, purpose }
// Roles: admin, hr_manager, payroll_manager
Router::put('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

Router::patch('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@update', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// DELETE /api/v1/organizations/{org_id}/loans/{loan_id}
// Hard-delete; only pending or validated loans.
// Roles: admin, hr_manager
Router::delete('api/v1/organizations/{org_id}/loans/{loan_id}', LoanController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// STEP 3 — Line Manager approval
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/manager-approve
// Advances loan: validated → manager_approved
// Roles: department_manager (own team), hr_manager (fallback), admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/manager-approve', LoanController::class . '@managerApprove', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'department_manager']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/manager-reject
// Advances loan: validated → manager_rejected
// Body: { "rejection_reason": "..." }  — required
// Roles: department_manager (own team), hr_manager (fallback), admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/manager-reject', LoanController::class . '@managerReject', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'department_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// STEP 4 — HR Manager approval
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/hr-approve
// Advances loan: manager_approved → hr_approved (if above threshold)
//                              OR → finance_approved (if at/below threshold, skipping Finance step)
// Roles: hr_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/hr-approve', LoanController::class . '@hrApprove', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/hr-reject
// Advances loan: manager_approved → hr_rejected
// Body: { "rejection_reason": "..." }  — required
// Roles: hr_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/hr-reject', LoanController::class . '@hrReject', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/hr-flag-compliance
// Advances loan: manager_approved → compliance_review
// Body (optional): { "reason": "..." }
// Roles: hr_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/hr-flag-compliance', LoanController::class . '@hrFlagCompliance', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// STEP 5 — Finance Manager approval (high-value loans only)
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/finance-approve
// Advances loan: hr_approved → finance_approved
// Triggered only for loans above the org's finance_threshold in organization_configs.
// finance_director is not a DB role — it maps to finance_manager.
// Roles: finance_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/finance-approve', LoanController::class . '@financeApprove', [
    ['AuthMiddleware', ['admin', 'finance_manager']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/finance-reject
// Advances loan: hr_approved → finance_rejected
// Body: { "rejection_reason": "..." }  — required
// Roles: finance_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/finance-reject', LoanController::class . '@financeReject', [
    ['AuthMiddleware', ['admin', 'finance_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// STEP 6 — Disbursement setup (dedicated endpoint)
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/disburse
// Sets repayment deduction schedule and marks loan status → approved.
// Only callable AFTER all required approvals are done (loan must be in finance_approved).
// Body: { "disbursement_date"?, "monthly_deduction"?, "end_date"? }
// Roles: finance_manager, payroll_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/disburse', LoanController::class . '@disburse', [
    ['AuthMiddleware', ['admin', 'finance_manager', 'payroll_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Admin fast-track (single-step approve / reject — bypasses workflow)
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/approve
// Direct approval regardless of current step. Admin-only safety valve.
// Roles: admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/approve', LoanController::class . '@approve', [
    ['AuthMiddleware', ['admin']],
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/reject
// Direct rejection regardless of current step. Admin-only safety valve.
// Body (optional): { "rejection_reason": "..." }
// Roles: admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/reject', LoanController::class . '@reject', [
    ['AuthMiddleware', ['admin']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Repayments
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/repayments
// Record a repayment instalment (manual or payroll deduction).
// Loan must be in approved|active status.
// Body: { "amount", "repayment_date", "method"? (manual|payroll_deduction), "notes"?, "payrun_id"? }
// Roles: admin, payroll_manager, payroll_officer, finance_manager
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/repayments', LoanController::class . '@recordRepayment', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer', 'finance_manager']],
    'LoanAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/loans/{loan_id}/repayments
// Full repayment history for one loan.
// Roles: admin, hr_manager, finance_manager, payroll_manager, payroll_officer, auditor
//        + the employee who owns the loan (enforced in controller)
Router::get('api/v1/organizations/{org_id}/loans/{loan_id}/repayments', LoanController::class . '@repaymentHistory', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Appeal flow
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/appeal
// Employee submits an appeal after any rejection.
// Body: { "appeal_reason": "...", "supporting_docs"? }
// Roles: employee (own loans only), admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/appeal', LoanController::class . '@submitAppeal', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/loans/{loan_id}/appeal/review
// HR reviews the pending appeal: upheld (rejection stands) or overturned (re-enters HR queue at Step 4).
// Body: { "decision": "upheld|overturned", "reason": "..." }
// Roles: hr_manager, admin
Router::post('api/v1/organizations/{org_id}/loans/{loan_id}/appeal/review', LoanController::class . '@reviewAppeal', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'LoanAuthorizationMiddleware',
]);

// ---------------------------------------------------------------------------
// Employee self-service
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/employees/{emp_id}/loans
// Employee submits their own application. System validation runs immediately.
// Roles: all authenticated (controller enforces self-only for 'employee' role)
Router::post('api/v1/organizations/{org_id}/employees/{emp_id}/loans', LoanController::class . '@applyLoan', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/employees/{emp_id}/loans
// All loans for one employee across all time.
// Roles: all authenticated (scoped per role in controller)
Router::get('api/v1/organizations/{org_id}/employees/{emp_id}/loans', LoanController::class . '@employeeLoans', [
    'AuthMiddleware',
    'LoanAuthorizationMiddleware',
]);

// =============================================================================
// ATTENDANCE MODULE
// =============================================================================

// ---------------------------------------------------------------------------
// Employee self-service: Check In / Check Out
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/attendance/check-in
// Any authenticated employee checks themself in. AttendanceAuthorizationMiddleware
// derives the employee from the session, so no employee_id param is needed here.
Router::post('api/v1/organizations/{org_id}/attendance/check-in', AttendanceController::class . '@checkIn', [
    ['AuthMiddleware', ['employee', 'admin', 'hr_manager', 'department_manager', 'payroll_manager', 'payroll_officer', 'accountant', 'finance_manager', 'auditor', 'compliance_officer']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// POST /api/v1/organizations/{org_id}/attendance/check-out
Router::post('api/v1/organizations/{org_id}/attendance/check-out', AttendanceController::class . '@checkOut', [
    ['AuthMiddleware', ['employee', 'admin', 'hr_manager', 'department_manager', 'payroll_manager', 'payroll_officer', 'accountant', 'finance_manager', 'auditor', 'compliance_officer']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// ---------------------------------------------------------------------------
// HR manual / biometric-device entry
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/employees/{employee_id}/attendance/manual
// Body: { punch_type: check_in|check_out, punch_time, reason, source?, device_id?, remarks? }
// Used both for HR manual corrections and for a biometric-device integration
// layer that authenticates as an HR/service account and relays device punches.
// Roles: admin, hr_manager
Router::post('api/v1/organizations/{org_id}/employees/{employee_id}/attendance/manual', AttendanceController::class . '@manualPunch', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// ---------------------------------------------------------------------------
// Listing & detail
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/attendance
// Query params: employee_id?, department_id?, status?, date_from?, date_to?
// Roles: admin, hr_manager, payroll_manager, payroll_officer, department_manager
//        (own team), auditor, compliance_officer, employee (own only — controller
//        should be called with employee_id filter equal to self; middleware
//        additionally blocks cross-employee listing at the detail level)
Router::get('api/v1/organizations/{org_id}/attendance', AttendanceController::class . '@index', [
    'AuthMiddleware',
    ['AttendanceAuthorizationMiddleware', 'read'],
]);

// GET /api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}
// Full day detail: computed summary + raw punches + adjustments + overtime status.
// NB: Date should be in this format: YYYY-MM-DD
Router::get('api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}', AttendanceController::class . '@show', [
    'AuthMiddleware',
    ['AttendanceAuthorizationMiddleware', 'read'],
]);

// PUT /api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}
// Body: { check_in_time?, check_out_time?, reason (required) }
// HR correction — fully audit-logged in attendance_adjustments.
// Roles: admin, hr_manager
Router::put('api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}', AttendanceController::class . '@adjustDay', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// ---------------------------------------------------------------------------
// Holiday-work approval (separate from overtime approval)
// ---------------------------------------------------------------------------

// POST /api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}/approve-holiday-work
// Roles: admin, hr_manager, payroll_manager (payroll may sign off on holiday pay)
Router::post('api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}/approve-holiday-work', AttendanceController::class . '@approveHolidayWork', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// POST /api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}/reject-holiday-work
Router::post('api/v1/organizations/{org_id}/employees/{employee_id}/attendance/{date}/reject-holiday-work', AttendanceController::class . '@rejectHolidayWork', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// ---------------------------------------------------------------------------
// Payroll-ready summary
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/attendance/payroll-summary?date_from=&date_to=
// Roles: admin, hr_manager, payroll_manager, payroll_officer, finance_manager
Router::get('api/v1/organizations/{org_id}/attendance/payroll-summary', AttendanceController::class . '@payrollSummary', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager']],
    ['AttendanceAuthorizationMiddleware', 'read'],
]);


// ---------------------------------------------------------------------------
// Attendance deductions — read-mostly. Rows are auto-created/kept in sync by
// AttendanceService::calculateAttendanceDeduction() on every recomputeDay().
// No store/destroy here on purpose — see AttendanceDeductionController.
// Structured like the Leave module's routes (AuthMiddleware + a resource
// authorization middleware doing per-row scoping for managers/employees).
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/attendance-deductions?employee_id=&status=&policy_applied=&date_from=&date_to=&name=&page=&per_page=
// Roles: admin, hr_manager, hr_officer, payroll_manager, payroll_officer, finance_manager, auditor, compliance_officer (full org)
//        department_manager (own team only), employee (own records only)
Router::get('api/v1/organizations/{org_id}/attendance-deductions', AttendanceDeductionController::class . '@index', [
    'AuthMiddleware',
    'AttendanceDeductionAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/attendance-deductions/{id}
Router::get('api/v1/organizations/{org_id}/attendance-deductions/{id}', AttendanceDeductionController::class . '@show', [
    'AuthMiddleware',
    'AttendanceDeductionAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/attendance-deductions/{id}/waive
// Body: { waived_reason }. Only a still-'pending' cash row can be waived.
// Roles: admin, hr_manager only.
Router::post('api/v1/organizations/{org_id}/attendance-deductions/{id}/waive', AttendanceDeductionController::class . '@waive', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'AttendanceDeductionAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/attendance-deductions/{id}/reverse
// Body: { reversal_reason }. Only an 'applied' row can be reversed; cash
// rows already pulled into a payrun are blocked (handle via payroll adjustment).
// Roles: admin, hr_manager only.
Router::post('api/v1/organizations/{org_id}/attendance-deductions/{id}/reverse', AttendanceDeductionController::class . '@reverse', [
    ['AuthMiddleware', ['admin', 'hr_manager']],
    'AttendanceDeductionAuthorizationMiddleware'
]);

// ---------------------------------------------------------------------------
// Public holidays — global master calendar + org overrides/customs
// (Replaces the old org-only public_holidays CRUD above. New model:
//  public_holidays_master = country calendar, org_public_holidays =
//  override/custom rows only. See PublicHolidayController.)
// ---------------------------------------------------------------------------

// POST /api/v1/holidays/import  (global, not org-scoped)
// super_admin only — this writes to public_holidays_master, which is
// global data shared across all orgs (same tier as countries/counties).
// Manual for now — TODO: replace with a scheduled cron job.
Router::post('api/v1/holidays/import', PublicHolidayController::class . '@import', [
    ['AuthMiddleware', ['super_admin']],
]);

// GET /api/v1/holidays/master?country_code=&year=&search=&is_active=&page=&per_page=
// super_admin only — lists public_holidays_master rows (both Mansa-imported
// and manually-created), filterable by country/year/search/status.
Router::get('api/v1/holidays/master', PublicHolidayController::class . '@indexMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// GET /api/v1/holidays/master/{id}
Router::get('api/v1/holidays/master/{id}', PublicHolidayController::class . '@showMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// POST /api/v1/holidays/master
// Body: { country_code, holiday_date, name, type?, is_active? }
Router::post('api/v1/holidays/master', PublicHolidayController::class . '@storeMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// PUT /api/v1/holidays/master/{id}
// Body: { holiday_date?, name?, type?, is_active? }
Router::put('api/v1/holidays/master/{id}', PublicHolidayController::class . '@updateMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// PATCH /api/v1/holidays/master/{id}
Router::patch('api/v1/holidays/master/{id}', PublicHolidayController::class . '@updateMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// DELETE /api/v1/holidays/master/{id}
// Soft-delete (is_active = 0) — see PublicHolidayController::destroyMaster()
Router::delete('api/v1/holidays/master/{id}', PublicHolidayController::class . '@destroyMaster', [
    ['AuthMiddleware', ['super_admin']],
]);

// GET /api/v1/organizations/{org_id}/holidays?year=
Router::get('api/v1/organizations/{org_id}/holidays', PublicHolidayController::class . '@index', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// GET /api/v1/organizations/{org_id}/holidays/check?date=YYYY-MM-DD
Router::get('api/v1/organizations/{org_id}/holidays/check', PublicHolidayController::class . '@check', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// POST /api/v1/organizations/{org_id}/holidays/override
Router::post('api/v1/organizations/{org_id}/holidays/override', PublicHolidayController::class . '@storeOverride', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// POST /api/v1/organizations/{org_id}/holidays/custom
Router::post('api/v1/organizations/{org_id}/holidays/custom', PublicHolidayController::class . '@storeCustom', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// PUT /api/v1/organizations/{org_id}/holidays/{id}
Router::put('api/v1/organizations/{org_id}/holidays/{id}', PublicHolidayController::class . '@update', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// DELETE /api/v1/organizations/{org_id}/holidays/{id}
Router::delete('api/v1/organizations/{org_id}/holidays/{id}', PublicHolidayController::class . '@destroy', [
    ['AuthMiddleware', ['admin', 'super_admin']],
]);

// ---------------------------------------------------------------------------
// Overtime approval workflow (approval required before salary inclusion)
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/overtime-approvals?status=pending|approved|rejected
// Roles: admin, hr_manager, payroll_manager, payroll_officer
Router::get('api/v1/organizations/{org_id}/overtime-approvals', OvertimeApprovalController::class . '@index', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer']],
]);

// POST /api/v1/organizations/{org_id}/overtime-approvals/{id}/approve
// Body (optional): { overtime_rate?, approval_notes? }
// Roles: admin, hr_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/overtime-approvals/{id}/approve', OvertimeApprovalController::class . '@approve', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// POST /api/v1/organizations/{org_id}/overtime-approvals/{id}/reject
// Body: { rejection_reason } — required
// Roles: admin, hr_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/overtime-approvals/{id}/reject', OvertimeApprovalController::class . '@reject', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// ---------------------------------------------------------------------------
// Manual overtime requests (employee portal + admin/HR "New Request" modal)
// A request is a pending overtime_approvals row (source = 'manual'), so it appears
// in the Overtime Approvals page. Self-requests: any role with an employee profile.
// Requests for other employees: admin, hr_manager (checked in the controller).
// Approve/reject of manual requests: admin only (checked in OvertimeApprovalController).
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/overtime-requests/meta  -> { today, min_date, period_label, ... }
Router::get('api/v1/organizations/{org_id}/overtime-requests/meta', OvertimeRequestController::class . '@meta', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'department_manager', 'employee']],
]);

// GET /api/v1/organizations/{org_id}/my-overtime-requests  -> the logged-in employee's own overtime
Router::get('api/v1/organizations/{org_id}/my-overtime-requests', OvertimeRequestController::class . '@mine', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'department_manager', 'employee']],
]);

// POST /api/v1/organizations/{org_id}/overtime-requests
// Body: { employee_id?, date, start_time, end_time, reason }
Router::post('api/v1/organizations/{org_id}/overtime-requests', OvertimeRequestController::class . '@store', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'department_manager', 'employee']],
]);

// DELETE /api/v1/organizations/{org_id}/overtime-requests/{id}  -> withdraw a pending manual request
Router::delete('api/v1/organizations/{org_id}/overtime-requests/{id}', OvertimeRequestController::class . '@withdraw', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'department_manager', 'employee']],
]);

// POST /api/v1/organizations/{org_id}/overtime-approvals/{id}/resolve
// Body: { "resolution": "off_cycle" | "carry_forward" } — required
// Used when approve() flags an overtime item as requires_resolution because its
// attendance date falls inside a payrun that's already reviewed or finalized.
// Roles: admin, hr_manager, payroll_manager
Router::post('api/v1/organizations/{org_id}/overtime-approvals/{id}/resolve', OvertimeApprovalController::class . '@resolve', [
    ['AuthMiddleware', ['admin', 'hr_manager', 'payroll_manager']],
    ['AttendanceAuthorizationMiddleware', 'write'],
]);

// GET /api/v1/organizations/{org_id}/allowance-types?category=&status=&search=&page=&per_page=
Router::get('api/v1/organizations/{org_id}/allowance-types', AllowanceTypeController::class . '@index', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/allowance-types/{id}
Router::get('api/v1/organizations/{org_id}/allowance-types/{id}', AllowanceTypeController::class . '@show', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/allowance-types
// Body: { name, code, category, payment_nature?, frequency?, calculation_method,
//         amount?, percentage?, is_recurring?, requires_receipt?, taxable_income?,
//         taxable_limit?, effective_from?, effective_to?, status?, description? }
Router::post('api/v1/organizations/{org_id}/allowance-types', AllowanceTypeController::class . '@store', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// PUT /api/v1/organizations/{org_id}/allowance-types/{id}
Router::put('api/v1/organizations/{org_id}/allowance-types/{id}', AllowanceTypeController::class . '@update', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// PATCH /api/v1/organizations/{org_id}/allowance-types/{id}
Router::patch('api/v1/organizations/{org_id}/allowance-types/{id}', AllowanceTypeController::class . '@update', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// DELETE /api/v1/organizations/{org_id}/allowance-types/{id}
// Soft — flips status to ARCHIVED. See AllowanceTypeController::destroy()
Router::delete('api/v1/organizations/{org_id}/allowance-types/{id}', AllowanceTypeController::class . '@destroy', [
    'AuthMiddleware',
    'AllowanceTypeAuthorizationMiddleware'
]);

// ---------------------------------------------------------------------------
// Employee Allowances — grants + approval workflow
// ---------------------------------------------------------------------------

// GET /api/v1/organizations/{org_id}/employee-allowances?employee_id=&status=&allowance_type_id=&page=&per_page=
Router::get('api/v1/organizations/{org_id}/employee-allowances', EmployeeAllowanceController::class . '@index', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/employee-allowances/payrun/{payrun_id}
// List every allowance currently attached to a payrun — put this BEFORE the
// /{id} route below in your router if it matches on registration order,
// so "payrun" isn't swallowed as an {id} value.
Router::get('api/v1/organizations/{org_id}/employee-allowances/payrun/{payrun_id}', EmployeeAllowanceController::class . '@indexForPayrun', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// GET /api/v1/organizations/{org_id}/employee-allowances/{id}
Router::get('api/v1/organizations/{org_id}/employee-allowances/{id}', EmployeeAllowanceController::class . '@show', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances
// Body: { employee_id, allowance_type_id, amount?, percentage?, start_date,
//         end_date?, eligibility_reason?, supporting_document_id?, submit? }
Router::post('api/v1/organizations/{org_id}/employee-allowances', EmployeeAllowanceController::class . '@store', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// PUT /api/v1/organizations/{org_id}/employee-allowances/{id}
Router::put('api/v1/organizations/{org_id}/employee-allowances/{id}', EmployeeAllowanceController::class . '@update', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// PATCH /api/v1/organizations/{org_id}/employee-allowances/{id}
Router::patch('api/v1/organizations/{org_id}/employee-allowances/{id}', EmployeeAllowanceController::class . '@update', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// DELETE /api/v1/organizations/{org_id}/employee-allowances/{id}
// Only DRAFT rows — see EmployeeAllowanceController::destroy()
Router::delete('api/v1/organizations/{org_id}/employee-allowances/{id}', EmployeeAllowanceController::class . '@destroy', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/submit
// DRAFT -> PENDING_APPROVAL
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/submit', EmployeeAllowanceController::class . '@submit', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/approve
// PENDING_APPROVAL -> APPROVED. Roles: admin, payroll_manager, finance_manager
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/approve', EmployeeAllowanceController::class . '@approve', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/reject
// Body: { rejection_reason } — required. PENDING_APPROVAL -> REJECTED
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/reject', EmployeeAllowanceController::class . '@reject', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/suspend
// APPROVED -> SUSPENDED
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/suspend', EmployeeAllowanceController::class . '@suspend', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/cancel
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/cancel', EmployeeAllowanceController::class . '@cancel', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/attach-payrun
// Body: { payrun_id }. Only APPROVED allowances. Recomputes payrun_details
// for that employee immediately (see PayrunProcessingService::processSingleEmployee).
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/attach-payrun', EmployeeAllowanceController::class . '@attachToPayrun', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// POST /api/v1/organizations/{org_id}/employee-allowances/{id}/detach-payrun
// Body: { payrun_id }
Router::post('api/v1/organizations/{org_id}/employee-allowances/{id}/detach-payrun', EmployeeAllowanceController::class . '@detachFromPayrun', [
    'AuthMiddleware',
    'EmployeeAllowanceAuthorizationMiddleware'
]);

// =============================================================================
// SALARY ADVANCES MODULE
// Roles: see Middleware/AdvanceAuthorizationMiddleware.php (ABILITIES map).
// Tenant scope: every query is filtered by the authenticated user's organization_id.
// =============================================================================

// ---- Policy (declared before /advances/{advance} routes for readability) ----
Router::get('api/v1/advance-policy', AdvanceController::class . '@showPolicy', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'policy_view'],
]);
Router::put('api/v1/advance-policy', AdvanceController::class . '@updatePolicy', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'policy_update'],
]);

// ---- Advances CRUD ----
Router::post('api/v1/advances', AdvanceController::class . '@store', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'create'],
]);
Router::get('api/v1/advances', AdvanceController::class . '@index', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'list'],
]);
Router::get('api/v1/advances/{advance}', AdvanceController::class . '@show', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'view'],
]);
Router::put('api/v1/advances/{advance}', AdvanceController::class . '@update', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'update'],
]);
Router::delete('api/v1/advances/{advance}', AdvanceController::class . '@destroy', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'delete'],
]);

// ---- Workflow ----
Router::post('api/v1/advances/{advance}/submit', AdvanceController::class . '@submit', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'submit'],
]);
Router::post('api/v1/advances/{advance}/approve', AdvanceController::class . '@approve', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'approve'],
]);
Router::post('api/v1/advances/{advance}/reject', AdvanceController::class . '@reject', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'reject'],
]);
Router::post('api/v1/advances/{advance}/cancel', AdvanceController::class . '@cancel', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'cancel'],
]);
Router::post('api/v1/advances/{advance}/disburse', AdvanceController::class . '@disburse', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'disburse'],
]);

// ---- Payrun recovery (advance_payrun_lines) ----
Router::post('api/v1/advances/{advance}/attach-payrun', AdvanceController::class . '@attachPayrun', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'attach'],
]);
Router::post('api/v1/advances/{advance}/detach-payrun', AdvanceController::class . '@detachPayrun', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'detach'],
]);
Router::post('api/v1/advances/{advance}/auto-attach', AdvanceController::class . '@autoAttach', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'attach'],
]);
Router::post('api/v1/advances/{advance}/attach-payout', AdvanceController::class . '@attachPayout', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'attach'],
]);
Router::post('api/v1/advances/{advance}/detach-payout', AdvanceController::class . '@detachPayout', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'detach'],
]);
Router::get('api/v1/payruns/{payrun}/employees/{employee}/advances', AdvanceController::class . '@payrunEmployee', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'payrun_view'],
]);
Router::get('api/v1/advances/{advance}/payrun-lines', AdvanceController::class . '@payrunLines', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'view_lines'],
]);

// ---- Repayments ----
Router::post('api/v1/advances/{advance}/manual-repayment', AdvanceController::class . '@manualRepayment', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'manual_repayment'],
]);
Router::get('api/v1/advances/{advance}/repayments', AdvanceController::class . '@repayments', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'view_repayments'],
]);
Router::post('api/v1/advances/{advance}/repayments/{repayment}/reverse', AdvanceController::class . '@reverseRepayment', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'reverse_repayment'],
]);

// ---- Per-employee views ----
Router::get('api/v1/employees/{employee}/advances', AdvanceController::class . '@employeeAdvances', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'employee_view'],
]);
Router::get('api/v1/employees/{employee}/advance-balance', AdvanceController::class . '@employeeBalance', [
    'AuthMiddleware',
    ['AdvanceAuthorizationMiddleware', 'employee_view'],
]);

// Draft payruns for the attach-recovery screen
Router::get('api/v1/advance-payruns', AdvanceController::class . '@payrunOptions', [
    'AuthMiddleware', ['AdvanceAuthorizationMiddleware', 'payrun_options'],
]);


// =============================================================================
// DOCUMENT TEMPLATES (payslip layouts & branding)
// Roles: admin, payroll_manager, payroll_officer. DocumentTemplateAuthorizationMiddleware
// also verifies {org_id} is the caller's own organisation on EVERY route.
// =============================================================================

// Static routes first (they have fewer params than /templates/{id}, so the router
// matches them before the {id} patterns).

// GET /api/v1/organizations/{org_id}/templates/meta  — layouts, defaults, limits, variable allowlist
Router::get('api/v1/organizations/{org_id}/templates/meta', DocumentTemplateController::class . '@meta', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/templates/preview-options?payrun_id=
// Payruns (and, when payrun_id is given, employees) that can be used for a real-data preview
Router::get('api/v1/organizations/{org_id}/templates/preview-options', DocumentTemplateController::class . '@previewOptions', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/templates/logo  (multipart/form-data, field "logo")
Router::post('api/v1/organizations/{org_id}/templates/logo', DocumentTemplateController::class . '@uploadLogo', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/templates?template_type=payslip&status=
Router::get('api/v1/organizations/{org_id}/templates', DocumentTemplateController::class . '@index', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/templates
Router::post('api/v1/organizations/{org_id}/templates', DocumentTemplateController::class . '@store', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/templates/{id}
Router::get('api/v1/organizations/{org_id}/templates/{id}', DocumentTemplateController::class . '@show', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// PUT /api/v1/organizations/{org_id}/templates/{id}
// Saves the working copy only. An active template keeps generating from its active
// version until it is explicitly re-activated.
Router::put('api/v1/organizations/{org_id}/templates/{id}', DocumentTemplateController::class . '@update', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/templates/{id}/activate
Router::post('api/v1/organizations/{org_id}/templates/{id}/activate', DocumentTemplateController::class . '@activate', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/templates/{id}/archive
Router::post('api/v1/organizations/{org_id}/templates/{id}/archive', DocumentTemplateController::class . '@archive', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// POST /api/v1/organizations/{org_id}/templates/{id}/preview
// Body: { payrun_id?, employee_id?, draft?, format?: "html" | "pdf", live?: bool }  — 30 / minute / user
Router::post('api/v1/organizations/{org_id}/templates/{id}/preview', DocumentTemplateController::class . '@preview', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
    ['RateLimitMiddleware', ['bucket' => 'template_preview', 'limit' => 30, 'window' => 60]],
]);

// GET /api/v1/organizations/{org_id}/templates/{id}/versions
Router::get('api/v1/organizations/{org_id}/templates/{id}/versions', DocumentTemplateController::class . '@versions', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// GET /api/v1/organizations/{org_id}/templates/{id}/versions/{version_id}
Router::get('api/v1/organizations/{org_id}/templates/{id}/versions/{version_id}', DocumentTemplateController::class . '@version', [
    ['AuthMiddleware', ['admin', 'payroll_manager', 'payroll_officer']],
    'DocumentTemplateAuthorizationMiddleware',
]);

// Loan settings: everyone signed in may read; the controller limits writing to admins.
Router::get('api/v1/organizations/{org_id}/loan-settings', LoanController::class . '@getSettings', ['AuthMiddleware']);
Router::put('api/v1/organizations/{org_id}/loan-settings', LoanController::class . '@updateSettings', ['AuthMiddleware']);
