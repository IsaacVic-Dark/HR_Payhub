"use client";

import { exportCsv } from "@/components/bulk-actions";
import { useUrlDrawer } from "@/hooks/use-url-drawer";
import React, { useState, useEffect, useCallback } from "react";
import { Filter, Search, Plus, Eye, Pencil, Trash2 } from "lucide-react";
import { employeeAPI, EmployeeType } from "@/services/api/employee";
import { Button } from "@/components/ui/button";
import {
  EmployeeDrawer,
  EmployeeDrawerAdd,
  EmployeeDrawerEdit,
} from "@/app/(dashboard)/employees/components/employee-drawer";
import { toast } from "sonner";
import { DataTable, ColumnDef } from "@/components/table";
import { RowActions } from "@/components/row-actions";
import { useAuth } from "@/lib/AuthContext";
import { formatCurrency } from "@/utils/currency";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import { useDrawerParams } from "@/hooks/use-drawer-params";

// GET /employees returns the manager as a nested `report_to` object.
const reportToName = (e: EmployeeType) =>
  [e.report_to?.firstname, e.report_to?.surname].filter(Boolean).join(" ");

type DrawerEmployeeStatus =
  | "active"
  | "inactive"
  | "on_leave"
  | "terminated"
  | "resigned"
  | "suspended"
  | "probation";

interface Statistics {
  total: number;
  by_department: Record<string, number>;
  by_job_title: Record<string, number>;
  salary_summary?: {
    average: number;
    min: string;
    max: string;
    total_monthly: number;
    total_yearly: number;
  };
}

interface DataTableEmployeesProps {
  statistics?: Statistics | null;
  /**
   * Bump this (e.g. a counter or Date.now()) from the parent to force a
   * refetch — used after a bulk import completes, since the import wizard
   * lives outside this component and has no other way to tell it data changed.
   */
  refreshKey?: number;
}

const DataTableEmployees: React.FC<DataTableEmployeesProps> = ({
  statistics: _statistics,
  refreshKey,
}) => {
  const { user } = useAuth();
  const [employees, setEmployees] = useState<EmployeeType[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // ── URL drawer state ──────────────────────────────────────────────────────
  const { drawerType, drawerId, openDrawer, closeDrawer } = useDrawerParams();
  // Derive which employee the URL is pointing at (once data is loaded).
  // The view/edit drawers load the employee from the loaded rows, or by id
  // when someone opens a shared link (?drawer=view&id=42).
  const employeeDrawer = useUrlDrawer<EmployeeType>({
    rows: employees,
    getId: (e) => e.id,
    type: drawerType === "edit" ? "edit" : "view",
    rowsReady: !loading,
    enabled: !!user?.organization_id,
    fetchById: async (id) => {
      const r = await employeeAPI.getEmployeeById(user!.organization_id, Number(id));
      return r.success ? ((r.data as EmployeeType) ?? null) : null;
    },
  });
  const urlEmployee = employeeDrawer.record;

  // Filter states
  const [searchTerm, setSearchTerm] = useState("");
  const [selectedDepartment, setSelectedDepartment] = useState<string>("");
  const [selectedStatus, setSelectedStatus] = useState<string>("");
  const [selectedJobTitle, setSelectedJobTitle] = useState<string>("");
  const [showFilters, setShowFilters] = useState(false);

  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [totalItems, setTotalItems] = useState(0);
  const [totalPages, setTotalPages] = useState(0);

  // Dialog states
  const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
  const [employeeToDelete, setEmployeeToDelete] = useState<EmployeeType | null>(
    null,
  );
  const [deleteLoading, setDeleteLoading] = useState(false);

  const fetchEmployees = useCallback(async () => {
    if (!user?.organization_id) {
      setError("No organization ID found. Please log in again.");
      setLoading(false);
      return;
    }

    try {
      setLoading(true);
      setError(null);

      const filters: {
        sort_by: string;
        sort_order: "asc" | "desc";
      } = {
        sort_by: "created_at",
        sort_order: "desc",
      };

      const response = await employeeAPI.getEmployees(
        user.organization_id,
        filters,
      );

      if (response.success && response.data) {
        // The response.data is already the array of employees
        const employeesData = Array.isArray(response.data) ? response.data : [];

        // Filter by search term if provided
        const filteredEmployees = searchTerm
          ? employeesData.filter((emp: EmployeeType) =>
            `${emp.firstname} ${emp.surname}`
              .toLowerCase()
              .includes(searchTerm.toLowerCase()),
          )
          : employeesData;

        setEmployees(filteredEmployees);
        setTotalItems(filteredEmployees.length);
        setTotalPages(Math.ceil(filteredEmployees.length / limit));

        if (filteredEmployees.length > 0) {
          toast.success(`Loaded ${filteredEmployees.length} employees`);
        } else {
          toast.info("No employees found");
        }
      } else {
        if (response.message?.includes("No employees found")) {
          setEmployees([]);
          setTotalItems(0);
          setTotalPages(0);
          setError(response.message);
        } else {
          setError(response.error || "Failed to fetch employees");
          setEmployees([]);
          setTotalItems(0);
          setTotalPages(0);
        }
      }
    } catch (err) {
      const errorMessage =
        err instanceof Error ? err.message : "An error occurred";
      setError(errorMessage);
      setEmployees([]);
      setTotalItems(0);
      setTotalPages(0);
    } finally {
      setLoading(false);
    }
  }, [
    user?.organization_id,
    searchTerm,
    limit,
  ]);

  useEffect(() => {
    if (user?.organization_id) {
      fetchEmployees();
    }
  }, [fetchEmployees, user?.organization_id, refreshKey]);

  const getStatusBadge = (status: string) => {
    const statusConfig: Record<string, { color: string; label: string }> = {
      active: {
        color: "bg-green-100 text-green-800",
        label: "Active",
      },
      inactive: {
        color: "bg-gray-100 text-gray-800",
        label: "Inactive",
      },
      on_leave: {
        color: "bg-blue-100 text-blue-800",
        label: "On Leave",
      },
      terminated: {
        color: "bg-red-100 text-red-800",
        label: "Terminated",
      },
      resigned: {
        color: "bg-orange-100 text-orange-800",
        label: "Resigned",
      },
      suspended: {
        color: "bg-yellow-100 text-yellow-800",
        label: "Suspended",
      },
      probation: {
        color: "bg-purple-100 text-purple-800",
        label: "Probation",
      },
    };

    const config = statusConfig[status] || {
      color: "bg-gray-100 text-gray-800",
      label: status,
    };

    return (
      <span
        className={`px-2 py-1 rounded-full text-xs font-medium ${config.color}`}
      >
        {config.label}
      </span>
    );
  };

  const handleDeleteClick = (employee: EmployeeType) => {
    setEmployeeToDelete(employee);
    setDeleteDialogOpen(true);
  };

  const handleConfirmDelete = async () => {
    if (!employeeToDelete || !user?.organization_id) return;

    setDeleteLoading(true);
    try {
      const response = await employeeAPI.deleteEmployee(
        user.organization_id,
        employeeToDelete.id,
      );

      if (response.success) {
        toast.success("Employee deleted successfully");
        setDeleteDialogOpen(false);
        setEmployeeToDelete(null);
        fetchEmployees();
      } else {
        toast.error(response.error || "Failed to delete employee");
      }
    } catch {
      toast.error("An error occurred while deleting employee");
    } finally {
      setDeleteLoading(false);
    }
  };

  const handlePageChange = (newPage: number) => {
    if (newPage > 0 && newPage <= totalPages) {
      setPage(newPage);
    }
  };

  const handleLimitChange = (newLimit: number) => {
    setLimit(newLimit);
    setPage(1);
  };

  const clearFilters = () => {
    setSearchTerm("");
    setSelectedDepartment("");
    setSelectedStatus("");
    setSelectedJobTitle("");
    setPage(1);
  };

  const hasActiveFilters =
    searchTerm || selectedDepartment || selectedStatus || selectedJobTitle;

  // Get unique values for filter dropdowns
  const departments = Array.from(
    new Set(employees.map((emp) => emp.department?.name).filter((t): t is string => t != null)),
  ).sort();
  const jobTitles = Array.from(
    new Set(employees.map((emp) => emp.job_title?.title).filter((t): t is string => t != null)),
  );
  const statuses = Array.from(
    new Set(employees.map((emp) => emp.status)),
  ).filter(Boolean);

  if (!user) {
    return (
      <div className="w-full mx-auto p-4 bg-white">
        <div className="rounded-lg shadow-sm border p-4">
          <div className="flex items-center justify-center py-8">
            <div className="text-gray-500">Loading user information...</div>
          </div>
        </div>
      </div>
    );
  }

  const columns: ColumnDef<EmployeeType>[] = [
    {
      key: "name",
      header: "Employee",
      cell: (employee) => (
        <div className="flex items-center space-x-3">
          <div className="h-10 w-10 rounded-full bg-gray-200 flex items-center justify-center">
            <span className="font-medium text-gray-700">
              {employee.firstname[0]}
              {employee.surname[0]}
            </span>
          </div>
          <div>
            <p className="font-medium text-gray-900">
              {employee.firstname} {employee.surname}
            </p>
            <p className="text-xs text-gray-500">{employee.workemail ?? employee.personal_email}</p>
          </div>
        </div>
      ),
    },
    {
      key: "job_title",
      header: "Position",
      cell: (employee) => (
        <span className="text-sm text-gray-700">{employee.job_title?.title ?? "—"}</span>
      ),
    },
    {
      key: "department",
      header: "Department",
      cell: (employee) => (
        <span className="text-sm text-gray-700">{employee.department?.name ?? "—"}</span>
      ),
    },
    {
      key: "status",
      header: "Status",
      cell: (employee) => getStatusBadge(employee.status),
    },
    {
      key: "salary",
      header: "Salary",
      cell: (employee) => (
        <span className="font-medium text-gray-900">
          {formatCurrency(parseFloat(employee.base_salary))}
        </span>
      ),
    },
    {
      key: "actions",
      header: "Actions",
      cell: (employee) => (
        <RowActions
          actions={[
            {
              key: "view",
              label: "View",
              icon: Eye,
              onClick: () => openDrawer("view", String(employee.id)),
            },
            {
              key: "edit",
              label: "Edit",
              icon: Pencil,
              onClick: () => openDrawer("edit", String(employee.id)),
            },
            {
              key: "delete",
              label: "Delete",
              icon: Trash2,
              variant: "destructive",
              separatorBefore: true,
              onClick: () => handleDeleteClick(employee),
            },
          ]}
        />
      ),
    },
  ];

  const visibleEmployees = employees.filter(
    (emp) =>
      (!selectedDepartment || emp.department?.name === selectedDepartment) &&
      (!selectedJobTitle || emp.job_title?.title === selectedJobTitle) &&
      (!selectedStatus || emp.status === selectedStatus),
  );
  const paginatedEmployees = visibleEmployees.slice((page - 1) * limit, page * limit);

  return (
    <>
      <div className="w-full mx-auto p-4 bg-white">
        <div className="rounded-lg shadow-sm border p-4">
          <div className="flex items-center justify-between mb-6">
            <h1 className="text-xl font-semibold text-gray-900">Employees</h1>
            <div className="flex items-center gap-3">
              <div className="relative">
                <Search className="w-4 h-4 absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400" />
                <input
                  type="text"
                  placeholder="Search by employee name"
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="pl-9 pr-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>
              <button
                onClick={() => setShowFilters(!showFilters)}
                className="flex items-center gap-2 px-4 py-2 border border-gray-300 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors"
              >
                <Filter className="w-4 h-4" />
                Filters
              </button>
              <Button
                className="flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors"
                onClick={() => openDrawer("add")}
              >
                <Plus className="w-4 h-4" />
                Add Employee
              </Button>
            </div>
          </div>

          {showFilters && (
            <div className="mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-medium text-gray-700 mb-1">
                    Department
                  </label>
                  <select
                    value={selectedDepartment}
                    onChange={(e) => setSelectedDepartment(e.target.value)}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                  >
                    <option value="">All Departments</option>
                    {departments.map((dept) => (
                      <option key={dept} value={dept}>
                        {dept}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-medium text-gray-700 mb-1">
                    Job Title
                  </label>
                  <select
                    value={selectedJobTitle}
                    onChange={(e) => setSelectedJobTitle(e.target.value)}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                  >
                    <option value="">All Job Titles</option>
                    {jobTitles.map((title) => (
                      <option key={title} value={title}>
                        {title}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-medium text-gray-700 mb-1">
                    Status
                  </label>
                  <select
                    value={selectedStatus}
                    onChange={(e) => setSelectedStatus(e.target.value)}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                  >
                    <option value="">All Status</option>
                    {statuses.map((status) => (
                      <option key={status} value={status}>
                        {status.charAt(0).toUpperCase() + status.slice(1)}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              <div className="mt-3 flex justify-end">
                <button
                  onClick={clearFilters}
                  className="text-xs text-blue-600 hover:text-blue-700 font-medium"
                >
                  Clear Filters
                </button>
              </div>
            </div>
          )}

          <DataTable
            selection={{
              getId: (r) => r.id,
              resetKey: JSON.stringify(visibleEmployees.map((e) => e.id)),
              fetchAll: async () => visibleEmployees,
              onDone: fetchEmployees,
              actions: [
    { label: "Deactivate", destructive: true, when: (r) => ["active", "on_probation", "on_leave"].includes(String(r.status)), run: (r) => employeeAPI.updateEmployee(user!.organization_id!, r.id, { status: "suspended" } as any) },
    { label: "Delete", destructive: true, run: (r) => employeeAPI.deleteEmployee(user!.organization_id!, r.id) },
    { label: "Export CSV", runAll: (rows) => exportCsv("employees", rows) },
  ],
            }}
            data={paginatedEmployees}
            columns={columns}
            pagination={{
              page,
              limit,
              totalItems: visibleEmployees.length,
              totalPages: Math.max(1, Math.ceil(visibleEmployees.length / limit)),
            }}
            onPageChange={handlePageChange}
            onLimitChange={handleLimitChange}
            onRowClick={(employee) => openDrawer("view", String(employee.id))}
            loading={loading}
            error={error}
            emptyMessage={
              hasActiveFilters
                ? "No employees match your filters"
                : "No employees found"
            }
          />
        </div>
      </div>

      {/* Delete Confirmation Dialog */}
      <AlertDialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete Employee</AlertDialogTitle>
            <AlertDialogDescription>
              Are you sure you want to delete the employee{" "}
              <strong>
                {employeeToDelete?.firstname} {employeeToDelete?.surname}
              </strong>
              ?
              <br />
              <br />
              <strong className="text-red-600">
                This action cannot be undone.
              </strong>
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={deleteLoading}>
              Cancel
            </AlertDialogCancel>
            <AlertDialogAction
              onClick={handleConfirmDelete}
              disabled={deleteLoading}
              className="bg-red-600 hover:bg-red-700"
            >
              {deleteLoading ? "Deleting..." : "Delete Employee"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* ── URL-controlled drawers ──────────────────────────────────────────── */}
      {/* Add drawer */}
      <EmployeeDrawerAdd
        employees={employees}
        onEmployeeAdded={() => { fetchEmployees(); closeDrawer(); }}
        open={drawerType === "add"}
        onOpenChange={(v) => { if (!v) closeDrawer(); }}
      />

      {/* View drawer */}
      {urlEmployee && (
        <EmployeeDrawer
          employee={{
            id: urlEmployee.id.toString(),
            name: [urlEmployee.firstname, urlEmployee.middlename, urlEmployee.surname].filter(Boolean).join(" "),
            email: urlEmployee.workemail || "",
            p_email: urlEmployee.personal_email || "",
            workemail: urlEmployee.workemail || "",
            personalemail: urlEmployee.personalemail || urlEmployee.personal_email || "",
            phone: urlEmployee.phone || "",
            position: urlEmployee.job_title?.title ?? "",
            department: urlEmployee.department?.name ?? "",
            status: urlEmployee.status as DrawerEmployeeStatus,
            salary: parseFloat(urlEmployee.base_salary),
            hire_date: urlEmployee.hire_date,
            start_date: urlEmployee.start_date,
            bank_account_number: urlEmployee.bank_account_number || "",
            work_location: urlEmployee.work_location,
            employment_type: urlEmployee.employment_type,
            report_to: reportToName(urlEmployee),
            location: urlEmployee.work_location,
            img: null,
          }}
          open={drawerType === "view"}
          onOpenChange={(v) => { if (!v) closeDrawer(); }}
        />
      )}

      {/* Edit drawer */}
      {urlEmployee && (
        <EmployeeDrawerEdit
          employee={{
            id: urlEmployee.id.toString(),
            name: [urlEmployee.firstname, urlEmployee.middlename, urlEmployee.surname].filter(Boolean).join(" "),
            firstname: urlEmployee.firstname,
            middlename: urlEmployee.middlename ?? "",
            surname: urlEmployee.surname,
            email: urlEmployee.workemail || "",
            p_email: urlEmployee.personal_email || "",
            personal_email: urlEmployee.personalemail || urlEmployee.personal_email || "",
            phone: urlEmployee.phone || "",
            position: urlEmployee.job_title?.title ?? "",
            department: urlEmployee.department?.name ?? "",
            status: urlEmployee.status as DrawerEmployeeStatus,
            salary: parseFloat(urlEmployee.base_salary),
            hire_date: urlEmployee.hire_date,
            bank_account_number: urlEmployee.bank_account_number || "",
            work_location: urlEmployee.work_location,
            employment_type: urlEmployee.employment_type,
            reports_to: (urlEmployee.report_to?.id ?? urlEmployee.reports_to)?.toString() ?? "",
            report_to: reportToName(urlEmployee),
            location: urlEmployee.work_location,
            img: null,
            department_id: urlEmployee.department?.id ?? urlEmployee.department_id ?? undefined,
            job_title_id: urlEmployee.job_title?.id ?? undefined,
            workemail: urlEmployee.workemail || "",
            personalemail: urlEmployee.personalemail || urlEmployee.personal_email || "",
            start_date: urlEmployee.start_date,
          }}
          key={urlEmployee.id}
          open={drawerType === "edit"}
          onEmployeeUpdated={fetchEmployees}
          onOpenChange={(v) => { if (!v) closeDrawer(); }}
        />
      )}
    </>
  );
};

export { DataTableEmployees };