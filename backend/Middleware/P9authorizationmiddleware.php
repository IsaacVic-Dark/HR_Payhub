<?php
// app/Middleware/P9AuthorizationMiddleware.php

namespace App\Middleware;

/**
 * P9AuthorizationMiddleware
 *
 * Role-based access control for P9 tax certificate endpoints.
 * Which employee's P9 may be read is checked in P9Controller::canView().
 *
 * Access matrix:
 * ┌──────────────────────┬────────┬────────────┬──────────────┬──────────────────┬──────────────┐
 * │ Action               │ admin  │ hr_manager │ payroll_mgr  │ dept_manager     │ employee     │
 * ├──────────────────────┼────────┼────────────┼──────────────┼──────────────────┼──────────────┤
 * │ List all P9s         │  ✓     │   ✓        │   ✓          │ own team only    │ own only     │
 * │ View single P9       │  ✓     │   ✓        │   ✓          │ own team only    │ own only     │
 * │ Generate P9s         │  ✓     │   ✗        │   ✓          │ ✗                │ ✗            │
 * │ Finalize P9          │  ✓     │   ✗        │   ✓          │ ✗                │ ✗            │
 * │ Bulk finalize        │  ✓     │   ✗        │   ✓          │ ✗                │ ✗            │
 * │ Mark submitted (KRA) │  ✓     │   ✗        │   ✓          │ ✗                │ ✗            │
 * │ View own employee P9 │  ✓     │   ✓        │   ✓          │ ✓                │ own only     │
 * └──────────────────────┴────────┴────────────┴──────────────┴──────────────────┴──────────────┘
 *
 * super_admin is explicitly blocked from org-level data (consistent with rest of system).
 * finance_manager has read-only access (same as hr_manager) since they need P9s for audits.
 */
class P9AuthorizationMiddleware
{
    /** Roles that can read all P9 forms in the organisation */
    private const READ_ALL_ROLES = ['admin', 'hr_manager', 'payroll_manager', 'payroll_officer', 'finance_manager', 'auditor'];

    /** Roles that can generate / finalize / submit P9s */
    private const WRITE_ROLES = ['admin', 'payroll_manager', 'payroll_officer'];

    public function handle($request, $next)
    {
        $user   = AuthMiddleware::getCurrentUser();
        $orgId  = AuthMiddleware::getCurrentOrganizationId();

        // ------------------------------------------------------------------
        // 1. Basic authentication check
        // ------------------------------------------------------------------
        if (!$user || !$orgId) {
            return responseJson(
                success: false,
                data: null,
                message: 'Authentication required',
                code: 401
            );
        }

        // ------------------------------------------------------------------
        // 2. Super admin is blocked from org-specific data
        // ------------------------------------------------------------------
        if ($user['user_type'] === 'super_admin') {
            return responseJson(
                success: false,
                data: null,
                message: 'Super admins cannot access organisation-level P9 data',
                code: 403
            );
        }

        // ------------------------------------------------------------------
        // 3. Role-based routing
        // ------------------------------------------------------------------
        $role     = $user['user_type'];
        $uri      = $_SERVER['REQUEST_URI'] ?? '';
        $method   = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        switch ($role) {

            // Full access (read + write + finalize + submit)
            case 'admin':
                break;

            // Payroll roles — full write + read access
            case 'payroll_manager':
            case 'payroll_officer':
                break;

            // HR and finance can read all P9s but cannot generate/finalize/submit
            case 'hr_manager':
            case 'finance_manager':
            case 'auditor':
                if ($this->isWriteAction($uri, $method)) {
                    return responseJson(
                        success: false,
                        data: null,
                        message: 'Your role does not have permission to generate or modify P9 forms',
                        code: 403
                    );
                }
                break;

            // Department managers: read-only, restricted to their team
            case 'department_manager':
                if ($this->isWriteAction($uri, $method)) {
                    return responseJson(
                        success: false,
                        data: null,
                        message: 'Department managers cannot generate or modify P9 forms',
                        code: 403
                    );
                }
                break;

            // Employees: read-only, own P9 only
            case 'employee':
                if ($this->isWriteAction($uri, $method)) {
                    return responseJson(
                        success: false,
                        data: null,
                        message: 'Employees cannot generate or modify P9 forms',
                        code: 403
                    );
                }
                break;

            default:
                return responseJson(
                    success: false,
                    data: null,
                    message: 'Unknown user role — access denied',
                    code: 403
                );
        }

        return $next($request);
    }

    // -------------------------------------------------------------------------
    // Helper: is this a state-changing (write) action?
    // -------------------------------------------------------------------------

    /**
     * Identify write actions by URI suffix and HTTP method.
     * Covers: generate, finalize, bulk-finalize, mark-submitted
     */
    private function isWriteAction(string $uri, string $method): bool
    {
        // Explicit action suffixes are always writes
        $writePatterns = ['/generate', '/finalize', '/bulk-finalize', '/mark-submitted'];
        foreach ($writePatterns as $pattern) {
            if (str_contains($uri, $pattern)) {
                return true;
            }
        }

        // POST to the base collection endpoint is "generate"
        if ($method === 'POST') {
            return true;
        }

        // DELETE would also be a write
        if ($method === 'DELETE') {
            return true;
        }

        return false;
    }
}
