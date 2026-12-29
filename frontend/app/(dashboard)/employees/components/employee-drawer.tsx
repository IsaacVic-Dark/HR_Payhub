"use client";

import { AmountInput } from "@/components/ui/amount-input";
import * as React from "react";
import { useIsMobile } from "@/hooks/use-mobile";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { CheckCheck, X, Mail, Briefcase, Banknote, User } from "lucide-react";
import { Input } from "@/components/ui/input";
import { DateField } from "@/components/ui/date-field";
import {
  Drawer,
  DrawerClose,
  DrawerContent,
  DrawerDescription,
  DrawerExpandButton,
  DrawerFooter,
  DrawerHeader,
  DrawerTitle,
} from "@/components/ui/drawer";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useAuth } from "@/lib/AuthContext";
import {
  employeeAPI,
  EmployeeType as ApiEmployeeType,
} from "@/services/api/employee";
import { departmentAPI } from "@/services/api/department";
import { jobTitleAPI } from "@/services/api/job-title";
import { formatCurrency } from "@/utils/currency";
import { cn } from "@/lib/utils";
import { toast } from "sonner";

type EmploymentType = "full_time" | "part_time" | "contract";

type WorkLocation = "on-site" | "remote" | "hybrid";

export type Employee = {
  firstname?: string;
  middlename?: string;
  surname?: string;
  id: string;
  img: React.ReactNode;
  salary: number;
  status:
  | "active"
  | "inactive"
  | "on_leave"
  | "terminated"
  | "resigned"
  | "suspended"
  | "probation";
  name: string;
  position: string;
  job_title_id?: number;
  // department: number | string;
  department_id?: number;
  department?: string;
  p_email: string;
  email: string;
  personalemail?: string;
  workemail?: string | null;
  phone?: string;
  hire_date?: string;
  start_date?: string;
  bank_account_number?: string;
  work_location?: string;
  employment_type?: string;
  reports_to?: string;
  report_to?: string;
  location?: string;
  personal_email?: string;
};

const employeeStatuses: { label: string; value: Employee["status"] }[] = [
  { label: "Active", value: "active" },
  { label: "Inactive", value: "inactive" },
  { label: "On Leave", value: "on_leave" },
  { label: "Terminated", value: "terminated" },
  { label: "Resigned", value: "resigned" },
  { label: "Suspended", value: "suspended" },
  { label: "Probation", value: "probation" },
];

const employmentTypes = [
  { label: "Full Time", value: "full_time" },
  { label: "Part Time", value: "part_time" },
  { label: "Contract", value: "contract" },
  { label: "Intern", value: "intern" },
];

const workLocations = [
  { label: "On-site", value: "on-site" },
  { label: "Remote", value: "remote" },
  { label: "Hybrid", value: "hybrid" },
];

type MinimalJobTitle = { id: number; title: string; grade: string | null };

// Cascading Job Title select — scoped to whichever department is currently
// selected, plus an inline "+ Add new" quick-create that always attaches the
// new title to that same department (a job title must belong to a department).
function JobTitleField({
  organizationId,
  departmentId,
  departmentName,
  value,
  onChange,
  error,
}: {
  organizationId?: number;
  departmentId: number | null;
  departmentName?: string;
  value: string;
  onChange: (jobTitleId: string) => void;
  error?: string;
}) {
  const [jobTitles, setJobTitles] = React.useState<MinimalJobTitle[]>([]);
  const [loading, setLoading] = React.useState(false);
  const [showAdd, setShowAdd] = React.useState(false);
  const [newTitle, setNewTitle] = React.useState("");
  const [newGrade, setNewGrade] = React.useState("");
  const [adding, setAdding] = React.useState(false);

  React.useEffect(() => {
    if (!organizationId || !departmentId) {
      setJobTitles([]);
      return;
    }
    setLoading(true);
    jobTitleAPI
      .getJobTitlesMinimal(organizationId, { department_id: departmentId })
      .then((res) => {
        if (res.success && res.data) {
          setJobTitles(
            res.data.map((jt) => ({ id: jt.id, title: jt.title, grade: jt.grade })),
          );
        } else {
          setJobTitles([]);
        }
      })
      .finally(() => setLoading(false));
  }, [organizationId, departmentId]);

  const handleAddJobTitle = async () => {
    if (!organizationId || !departmentId || !newTitle.trim()) return;
    setAdding(true);
    try {
      const res = await jobTitleAPI.createJobTitle(organizationId, {
        title: newTitle.trim(),
        department_id: departmentId,
        grade: newGrade.trim() || undefined,
      });
      if (res.success && res.data) {
        const created = {
          id: res.data.id,
          title: res.data.title,
          grade: res.data.grade,
        };
        setJobTitles((prev) =>
          [...prev, created].sort((a, b) => a.title.localeCompare(b.title)),
        );
        onChange(created.id.toString());
        setShowAdd(false);
        setNewTitle("");
        setNewGrade("");
        toast.success("Job title added");
      } else {
        toast.error(res.error || "Failed to add job title");
      }
    } catch (err) {
      console.error("Error creating job title:", err);
      toast.error("An error occurred while adding the job title");
    } finally {
      setAdding(false);
    }
  };

  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between">
        <label className="text-sm font-medium text-gray-700">
          Job Title <span className="text-red-500">*</span>
        </label>
        {departmentId && (
          <button
            type="button"
            onClick={() => setShowAdd((s) => !s)}
            className="text-xs font-medium text-blue-600 hover:text-blue-700"
          >
            {showAdd ? "Cancel" : "+ Add new"}
          </button>
        )}
      </div>

      {showAdd ? (
        <div className="space-y-2 rounded-md border border-gray-200 p-3">
          <Input
            placeholder="Job title name"
            value={newTitle}
            onChange={(e) => setNewTitle(e.target.value)}
          />
          <Input
            placeholder="Grade (optional)"
            value={newGrade}
            onChange={(e) => setNewGrade(e.target.value)}
          />
          <Button
            type="button"
            size="sm"
            onClick={handleAddJobTitle}
            disabled={adding || !newTitle.trim()}
            className="bg-blue-600 hover:bg-blue-700 w-full"
          >
            {adding ? "Adding..." : `Add to ${departmentName || "department"}`}
          </Button>
        </div>
      ) : (
        <>
          <Select value={value} onValueChange={onChange} disabled={!departmentId}>
            <SelectTrigger className={cn("w-full", error ? "border-red-500" : "")}>
              <SelectValue
                placeholder={
                  !departmentId
                    ? "Select department first"
                    : loading
                      ? "Loading job titles..."
                      : "Select job title"
                }
              />
            </SelectTrigger>
            <SelectContent searchable searchPlaceholder="Search job titles...">
              {jobTitles.length > 0 ? (
                jobTitles.map((jt) => (
                  <SelectItem key={jt.id} value={jt.id.toString()}>
                    {jt.title}
                    {jt.grade ? ` (${jt.grade})` : ""}
                  </SelectItem>
                ))
              ) : (
                <SelectItem value="no-job-titles" disabled>
                  {departmentId
                    ? "No job titles in this department yet"
                    : "Select a department first"}
                </SelectItem>
              )}
            </SelectContent>
          </Select>
          {error && <p className="text-xs text-red-500">{error}</p>}
        </>
      )}
    </div>
  );
}

interface EmployeeDrawerAddProps {
  children?: React.ReactNode;
  employees: ApiEmployeeType[];
  onEmployeeAdded?: () => void;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
}

export function EmployeeDrawerAdd({
  children,
  employees,
  onEmployeeAdded,
  open: openProp,
  onOpenChange: onOpenChangeProp,
}: EmployeeDrawerAddProps) {
  const isMobile = useIsMobile();
  const [isDrawerOpenInternal, setIsDrawerOpenInternal] = React.useState(false);
  const [loading, setLoading] = React.useState(false);
  const { user } = useAuth();
  // Support both controlled (open/onOpenChange) and uncontrolled (trigger-wrapper) usage.
  const isControlled = openProp !== undefined;
  const isDrawerOpen = isControlled ? openProp : isDrawerOpenInternal;
  const setIsDrawerOpen = isControlled
    ? (v: boolean) => onOpenChangeProp?.(v)
    : setIsDrawerOpenInternal;

  const [formData, setFormData] = React.useState({
    employee_number: "",
    firstname: "",
    middle_name: "",
    surname: "",
    email: "",
    personalemail: "",
    workemail: "",
    phone: "",
    hire_date: new Date().toISOString().split("T")[0],
    start_date: new Date().toISOString().split("T")[0],
    job_title_id: "",
    department: "",
    reports_to: "",
    base_salary: "",
    bank_account_number: "",
    status: "active" as const,
    employment_type: "full_time" as const,
    work_location: "on-site" as const,
  });

  const [errors, setErrors] = React.useState<Record<string, string>>({});
  const [departments, setDepartments] = React.useState<
    { id: number; name: string }[]
  >([]);

  React.useEffect(() => {
    if (!user?.organization_id) return;
    departmentAPI.getDepartments(user.organization_id).then((res) => {
      if (res.success && res.data) {
        setDepartments(res.data.map((d) => ({ id: d.id, name: d.name })));
      }
    });
  }, [user?.organization_id]);

  const selectedDepartmentId = formData.department
    ? parseInt(formData.department)
    : null;
  const selectedDepartmentName = departments.find(
    (d) => d.id === selectedDepartmentId,
  )?.name;

  const validateForm = () => {
    const newErrors: Record<string, string> = {};

    if (!formData.firstname.trim()) {
      newErrors.firstname = "First name is required";
    }
    if (!formData.surname.trim()) {
      newErrors.surname = "Surname is required";
    }
    if (!formData.workemail.trim()) {
      newErrors.workemail = "Work email is required";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.workemail)) {
      newErrors.workemail = "Invalid email format";
    }
    if (!formData.personalemail.trim()) {
      newErrors.personalemail = "Personal email is required";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.personalemail)) {
      newErrors.personalemail = "Invalid email format";
    }
    if (!formData.phone.trim()) {
      newErrors.phone = "Phone number is required";
    }
    if (!formData.department.trim()) {
      newErrors.department = "Department is required";
    }
    if (!formData.job_title_id.trim()) {
      newErrors.job_title_id = "Job title is required";
    }
    if (!formData.base_salary.trim()) {
      newErrors.base_salary = "Base salary is required";
    } else if (
      isNaN(parseFloat(formData.base_salary)) ||
      parseFloat(formData.base_salary) <= 0
    ) {
      newErrors.base_salary = "Please enter a valid salary";
    }
    if (!formData.hire_date.trim()) {
      newErrors.hire_date = "Hire date is required";
    }
    if (!formData.start_date.trim()) {
      newErrors.start_date = "Start date is required";
    }

    if (!formData.employee_number.trim()) {
      newErrors.employee_number = "Employee number is required";
    }

    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!validateForm() || !user?.organization_id) {
      return;
    }

    setLoading(true);
    try {
      // Build payload with proper types - no null values
      const payload: {
        firstname: string;
        middlename?: string;
        surname: string;
        email: string;
        employee_number: string;
        personalemail: string;
        workemail?: string;
        phone: string;
        hire_date: string;
        start_date: string;
        role: string;
        job_title_id: number;
        department_id: number;
        reports_to?: number;
        base_salary: string;
        bank_account_number?: string;
        tax_id?: string;
        status: Employee["status"]; // Use the specific type
        employment_type: EmploymentType;
        work_location: WorkLocation;
        username: string;
        user_id: number;
      } = {
        firstname: formData.firstname.trim(),
        surname: formData.surname.trim(),
        workemail: formData.workemail,
        // personalemail is NOT NULL + UNIQUE in the employees table.
        personalemail: formData.personalemail.trim(),
        email: formData.workemail,
        employee_number: formData.employee_number,
        phone: formData.phone,
        hire_date: formData.hire_date,
        start_date: formData.start_date,
        // TODO: hardcoded until we build a proper role & permissions module —
        // grab the intended role from the form/user selection once that module exists.
        role: "employee",
        job_title_id: parseInt(formData.job_title_id),
        department_id: parseInt(formData.department),
        base_salary: formData.base_salary,
        status: formData.status as Employee["status"], // Cast to the correct type
        employment_type: formData.employment_type as EmploymentType,
        work_location: formData.work_location as WorkLocation,
        username: `${formData.firstname.toLowerCase()}.${formData.surname.toLowerCase()}`,
        user_id: 0, // This should come from user creation
      };

      // Only add optional fields if they have values
      if (formData.middle_name && formData.middle_name.trim()) {
        payload.middlename = formData.middle_name.trim();
      }

      if (
        formData.reports_to &&
        formData.reports_to.trim() &&
        formData.reports_to !== "none"
      ) {
        payload.reports_to = parseInt(formData.reports_to);
      }

      if (formData.bank_account_number && formData.bank_account_number.trim()) {
        payload.bank_account_number = formData.bank_account_number;
      }

      const response = await employeeAPI.createEmployee(
        user.organization_id,
        payload,
      );

      if (response.success) {
        toast.success("Employee created successfully!");
        setIsDrawerOpen(false);
        resetForm();
        if (onEmployeeAdded) {
          onEmployeeAdded();
        }
      } else {
        toast.error(response.error || "Failed to create employee");
      }
    } catch (error) {
      console.error("Error creating employee:", error);
      toast.error("An error occurred while creating employee");
    } finally {
      setLoading(false);
    }
  };

  const resetForm = () => {
    setFormData({
      employee_number: "",
      firstname: "",
      middle_name: "",
      surname: "",
      email: "",
      personalemail: "",
      workemail: "",
      phone: "",
      hire_date: new Date().toISOString().split("T")[0],
      start_date: new Date().toISOString().split("T")[0],
      job_title_id: "",
      department: "",
      reports_to: "",
      base_salary: "",
      bank_account_number: "",
      status: "active",
      employment_type: "full_time",
      work_location: "on-site",
    });
    setErrors({});
  };

  const handleInputChange = (field: string, value: string) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
    if (errors[field]) {
      setErrors((prev) => ({ ...prev, [field]: "" }));
    }
  };

  const initials =
    `${formData.firstname[0] || ""}${formData.surname[0] || ""}`.toUpperCase();

  const operationsManagers =
    employees?.filter((emp) =>
      emp.job_title.title?.toLowerCase().includes("manager"),
    ) || [];


  const selectedManager = operationsManagers.find(
    (manager) => manager.id.toString() === formData.reports_to,
  );

  console.log("Operations Managers:", operationsManagers);

  return (
    <>
      {!isControlled && (
        <div onClick={() => setIsDrawerOpen(true)}>{children}</div>
      )}

      <Drawer
        open={isDrawerOpen}
        onOpenChange={setIsDrawerOpen}
        direction={isMobile ? "bottom" : "right"}
      >
        <DrawerContent data-vaul-no-drag className="select-text h-full min-w-xl ml-auto bg-white">
          <DrawerHeader hideExpand className="select-text border-b">
            <div className="flex items-center justify-between">
              <div className="flex items-center space-x-3">
                <div className="h-12 w-12 bg-blue-100 rounded-full flex items-center justify-center">
                  <User className="h-6 w-6 text-blue-600" />
                </div>
                <div>
                  <DrawerTitle className="text-xl font-semibold">
                    Add New Employee
                  </DrawerTitle>
                  <DrawerDescription>
                    Fill in the employee details below
                  </DrawerDescription>
                </div>
              </div>
              <div className="flex items-center gap-1">
                <DrawerExpandButton />
                <DrawerClose asChild>
                  <Button variant="ghost" size="icon">
                    <X className="h-4 w-4" />
                  </Button>
                </DrawerClose>
              </div>
            </div>
          </DrawerHeader>

          <div className="select-text flex-1 overflow-y-auto p-6">
            <form data-drawer-cards onSubmit={handleSubmit} className="space-y-6">
              {/* Employee Profile Section */}
              <div className="bg-blue-50 p-4 rounded-lg">
                <div className="flex items-center space-x-4">
                  <div className="relative">
                    <div className="h-16 w-16 rounded-full bg-white flex items-center justify-center border-2 border-blue-200">
                      <span className="text-xl font-bold text-blue-600">
                        {initials || "?"}
                      </span>
                    </div>
                    <div className="absolute -bottom-1 -right-1 h-6 w-6 bg-green-500 rounded-full border-2 border-white"></div>
                  </div>
                  <div className="flex-1">
                    <div className="flex items-center space-x-2 mb-1">
                      <div className="flex-1">
                        <Input
                          placeholder="Employee Number (e.g. EMP001)"
                          value={formData.employee_number}
                          onChange={(e) =>
                            handleInputChange("employee_number", e.target.value)
                          }
                          className={
                            errors.employee_number ? "border-red-500" : ""
                          }
                        />
                        {errors.employee_number && (
                          <p className="text-xs text-red-500 mt-1">
                            {errors.employee_number}
                          </p>
                        )}
                      </div>
                    </div>
                    <div className="grid grid-cols-3 gap-2">
                      <div>
                        <Input
                          placeholder="First Name"
                          value={formData.firstname}
                          onChange={(e) =>
                            handleInputChange("firstname", e.target.value)
                          }
                          className={errors.firstname ? "border-red-500" : ""}
                        />
                        {errors.firstname && (
                          <p className="text-xs text-red-500 mt-1">
                            {errors.firstname}
                          </p>
                        )}
                      </div>
                      <div>
                        <Input
                          placeholder="Middle Name (Optional)"
                          value={formData.middle_name}
                          onChange={(e) =>
                            handleInputChange("middle_name", e.target.value)
                          }
                        />
                      </div>
                      <div>
                        <Input
                          placeholder="Surname"
                          value={formData.surname}
                          onChange={(e) =>
                            handleInputChange("surname", e.target.value)
                          }
                          className={errors.surname ? "border-red-500" : ""}
                        />
                        {errors.surname && (
                          <p className="text-xs text-red-500 mt-1">
                            {errors.surname}
                          </p>
                        )}
                      </div>
                    </div>
                    <div className="mt-2">
                      <span className="inline-flex items-center px-2 py-1 text-xs font-medium text-green-800 bg-green-100 rounded-full">
                        <CheckCheck size={12} className="mr-1" />
                        Active
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              {/* Contact Information */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Mail className="h-4 w-4 mr-2" />
                  Contact Information
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Work Email <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="email"
                      placeholder="employee@company.com"
                      value={formData.workemail}
                      onChange={(e) =>
                        handleInputChange("workemail", e.target.value)
                      }
                      className={errors.workemail ? "border-red-500" : ""}
                    />
                    {errors.workemail && (
                      <p className="text-xs text-red-500">{errors.workemail}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Personal Email <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="email"
                      placeholder="personal@email.com"
                      value={formData.personalemail}
                      onChange={(e) =>
                        handleInputChange("personalemail", e.target.value)
                      }
                      className={errors.personalemail ? "border-red-500" : ""}
                    />
                    {errors.personalemail && (
                      <p className="text-xs text-red-500">
                        {errors.personalemail}
                      </p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Phone Number <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="tel"
                      placeholder="+1 (555) 123-4567"
                      value={formData.phone}
                      onChange={(e) =>
                        handleInputChange("phone", e.target.value)
                      }
                      className={errors.phone ? "border-red-500" : ""}
                    />
                    {errors.phone && (
                      <p className="text-xs text-red-500">{errors.phone}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Hire Date <span className="text-red-500">*</span>
                    </label>
                    <DateField
                      value={formData.hire_date}
                      onChange={(v) => handleInputChange("hire_date", v)}
                      placeholder="Select hire date"
                      className={errors.hire_date ? "border-red-500" : ""}
                    />
                    {errors.hire_date && (
                      <p className="text-xs text-red-500">{errors.hire_date}</p>
                    )}
                  </div>
                </div>
              </div>

              {/* Employment Details */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Briefcase className="h-4 w-4 mr-2" />
                  Employment Details
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Department <span className="text-red-500">*</span>
                    </label>
                    <Select
                      value={formData.department}
                      onValueChange={(value) => {
                        handleInputChange("department", value);
                        handleInputChange("job_title_id", "");
                      }}
                    >
                      <SelectTrigger
                        className={cn("w-full", errors.department ? "border-red-500" : "")}
                      >
                        <SelectValue placeholder="Select department" />
                      </SelectTrigger>
                      <SelectContent searchable searchPlaceholder="Search departments...">
                        {departments.length > 0 ? (
                          departments.map((dept) => (
                            <SelectItem
                              key={dept.id}
                              value={dept.id.toString()}
                            >
                              {dept.name}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-departments" disabled>
                            No departments found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                    {errors.department && (
                      <p className="text-xs text-red-500">
                        {errors.department}
                      </p>
                    )}
                  </div>
                  <JobTitleField
                    organizationId={user?.organization_id}
                    departmentId={selectedDepartmentId}
                    departmentName={selectedDepartmentName}
                    value={formData.job_title_id}
                    onChange={(id) => handleInputChange("job_title_id", id)}
                    error={errors.job_title_id}
                  />
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Employment Type
                    </label>
                    <Select
                      value={formData.employment_type}
                      onValueChange={(value: EmploymentType) =>
                        handleInputChange("employment_type", value)
                      }
                    >
                      <SelectTrigger className={cn("w-full")}>
                        <SelectValue placeholder="Select type" />
                      </SelectTrigger>

                      <SelectContent>
                        {employmentTypes && employmentTypes.length > 0 ? (
                          employmentTypes.map((type) => (
                            <SelectItem key={type.value} value={type.value}>
                              {type.label}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-employment-types" disabled>
                            No employment types found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Work Location
                    </label>
                    <Select
                      value={formData.work_location}
                      onValueChange={(value: WorkLocation) =>
                        handleInputChange("work_location", value)
                      }
                    >
                      <SelectTrigger className={cn("w-full")}>
                        <SelectValue placeholder="Select location" />
                      </SelectTrigger>

                      <SelectContent>
                        {workLocations && workLocations.length > 0 ? (
                          workLocations.map((location) => (
                            <SelectItem
                              key={location.value}
                              value={location.value}
                            >
                              {location.label}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-work-locations" disabled>
                            No work locations found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Reports To (Optional)
                    </label>
                    <Select
                      value={formData.reports_to}
                      onValueChange={(value) =>
                        handleInputChange("reports_to", value)
                      }
                    >
                      <SelectTrigger className={cn("w-full")}>
                        <SelectValue placeholder="Select manager">
                          {selectedManager
                            ? `${selectedManager.firstname}${selectedManager.middlename ? ` ${selectedManager.middlename}` : ""
                            } ${selectedManager.surname}`
                            : "Select manager"}
                        </SelectValue>
                      </SelectTrigger>

                      <SelectContent searchable searchPlaceholder="Search managers...">
                        {operationsManagers && operationsManagers.length > 0 ? (
                          operationsManagers.map((manager) => (
                            <SelectItem
                              key={manager.id}
                              value={manager.id.toString()}
                            >
                              <div className="flex flex-col">
                                <span>
                                  {manager.firstname}{" "}
                                  {manager.middlename ? `${manager.middlename} ` : ""}
                                  {manager.surname}
                                </span>
                                <span className="text-xs text-gray-400">
                                  {manager.job_title.title}
                                </span>
                              </div>
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-manager" disabled>
                            No high rank employee found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Start Date <span className="text-red-500">*</span>
                    </label>
                    <DateField
                      value={formData.start_date}
                      onChange={(v) => handleInputChange("start_date", v)}
                      placeholder="Select start date"
                      className={errors.start_date ? "border-red-500" : ""}
                    />
                    {errors.start_date && (
                      <p className="text-xs text-red-500">{errors.start_date}</p>
                    )}
                  </div>
                </div>
              </div>

              {/* Compensation Details */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Banknote className="h-4 w-4 mr-2" />
                  Compensation Details
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Base Salary <span className="text-red-500">*</span>
                    </label>
                    <AmountInput
                      placeholder="e.g., 75000"
                      value={formData.base_salary}
                      onChange={(e) =>
                        handleInputChange("base_salary", e.target.value)
                      }
                      className={errors.base_salary ? "border-red-500" : ""}
                    />
                    {errors.base_salary && (
                      <p className="text-xs text-red-500">
                        {errors.base_salary}
                      </p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Bank Account Number (Optional)
                    </label>
                    <Input
                      placeholder="e.g., 1234567890"
                      value={formData.bank_account_number}
                      onChange={(e) =>
                        handleInputChange("bank_account_number", e.target.value)
                      }
                    />
                  </div>
                </div>
              </div>
            </form>
          </div>

          <DrawerFooter inline className="select-text border-t p-6">
            <div className="flex items-center justify-end space-x-3">
              <DrawerClose asChild>
                <Button variant="outline" onClick={resetForm}>
                  Cancel
                </Button>
              </DrawerClose>
              <Button
                onClick={handleSubmit}
                disabled={loading}
                className="bg-blue-600 hover:bg-blue-700"
              >
                {loading ? (
                  <>
                    <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent mr-2" />
                    Saving...
                  </>
                ) : (
                  <>
                    Save Employee
                  </>
                )}
              </Button>
            </div>
          </DrawerFooter>
        </DrawerContent>
      </Drawer>
    </>
  );
}

export function EmployeeDrawer({
  employee,
  children,
  open: openProp,
  onOpenChange: onOpenChangeProp,
}: {
  employee: Employee;
  children?: React.ReactNode;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
}) {
  const isMobile = useIsMobile();
  const [isDrawerOpenInternal, setIsDrawerOpenInternal] = React.useState(false);
  // Support both controlled (open/onOpenChange) and uncontrolled (trigger-wrapper) usage.
  const isControlled = openProp !== undefined;
  const isDrawerOpen = isControlled ? openProp : isDrawerOpenInternal;
  const setIsDrawerOpen = isControlled
    ? (v: boolean) => onOpenChangeProp?.(v)
    : setIsDrawerOpenInternal;

  const formatDate = (dateString?: string) => {
    if (!dateString) return "N/A";
    return new Date(dateString).toLocaleDateString("en-US", {
      year: "numeric",
      month: "long",
      day: "numeric",
    });
  };

  const getStatusBadge = (status: string) => {
    const statusConfig: Record<string, { color: string; label: string }> = {
      active: { color: "bg-green-100 text-green-800", label: "Active" },
      inactive: { color: "bg-gray-100 text-gray-800", label: "Inactive" },
      on_leave: { color: "bg-blue-100 text-blue-800", label: "On Leave" },
      terminated: { color: "bg-red-100 text-red-800", label: "Terminated" },
      resigned: { color: "bg-orange-100 text-orange-800", label: "Resigned" },
      suspended: { color: "bg-yellow-100 text-yellow-800", label: "Suspended" },
      probation: { color: "bg-purple-100 text-purple-800", label: "Probation" },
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

  return (
    <>
      {!isControlled && (
        <div onClick={() => setIsDrawerOpen(true)}>
          {children || (
            <Button variant="link" className="p-0 h-auto">
              {employee.name}
            </Button>
          )}
        </div>
      )}

      <Drawer
        data-vaul-no-drag
        open={isDrawerOpen}
        onOpenChange={setIsDrawerOpen}
        direction={isMobile ? "bottom" : "right"}
      >
        <DrawerContent className="select-text h-full min-w-xl ml-auto bg-white">
          <DrawerHeader hideExpand className="select-text border-b"
          summary={{
            title: employee.name,
            code: (employee as Employee & { employee_number?: string }).employee_number ?? `ID ${employee.id}`,
            status: employee.status,
            stats: [
              { label: "Base salary", value: formatCurrency(employee.salary) },
              { label: "Position", value: employee.position || "Not set" },
              { label: "Hire date", value: employee.hire_date ? new Date(employee.hire_date).toLocaleDateString("en-GB", { dateStyle: "medium" }) : "Not set" },
            ],
          }}
        >
            <div className="flex items-center justify-between">
              <div className="flex items-center space-x-3">
                <div className="h-12 w-12 bg-blue-100 rounded-full flex items-center justify-center">
                  <User className="h-6 w-6 text-blue-600" />
                </div>
                <div>
                  <DrawerTitle className="text-xl font-semibold">
                    Employee Details
                  </DrawerTitle>
                  <DrawerDescription>{employee.name}</DrawerDescription>
                </div>
              </div>
              <div className="flex items-center gap-1">
                <DrawerExpandButton />
                <DrawerClose asChild>
                  <Button variant="ghost" size="icon">
                    <X className="h-4 w-4" />
                  </Button>
                </DrawerClose>
              </div>
            </div>
          </DrawerHeader>

          <div data-drawer-cards className="select-text flex-1 overflow-y-auto p-6 space-y-6">
            {/* Employee Profile */}
            <div data-page-hidden className="bg-blue-50 p-4 rounded-lg">
              <div className="flex items-center space-x-4">
                <div className="relative">
                  <div className="h-16 w-16 rounded-full bg-white flex items-center justify-center border-2 border-blue-200">
                    <span className="text-xl font-bold text-blue-600">
                      {employee.name
                        .split(" ")
                        .map((n) => n[0])
                        .filter((_, i, all) => i === 0 || i === all.length - 1)
                        .join("")
                        .toUpperCase()}
                    </span>
                  </div>
                  <div className="absolute -bottom-1 -right-1 h-6 w-6 bg-green-500 rounded-full border-2 border-white"></div>
                </div>
                <div className="flex-1">
                  <div className="flex items-center space-x-2 mb-1">
                    <span className="text-xs text-gray-500 bg-white px-2 py-1 rounded">
                      ID: {employee.id}
                    </span>
                  </div>
                  <h3 className="text-lg font-semibold text-gray-800 mb-1">
                    {employee.name}
                  </h3>
                  <div className="flex items-center space-x-2 mb-2">
                    <span className="text-sm text-gray-600">
                      {employee.position}
                      {employee.location && ` (${employee.location})`}
                    </span>
                  </div>
                  <div className="mt-2">{getStatusBadge(employee.status)}</div>
                </div>
              </div>
            </div>

            {/* Contact Information */}
            <div>
              <h3 className="font-semibold mb-4 flex items-center">
                <Mail className="h-4 w-4 mr-2" />
                Contact Information
              </h3>
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div>
                  <span className="text-gray-600">Work Email</span>
                  <p className="font-medium">{employee.workemail || "N/A"}</p>
                </div>
                <div>
                  <span className="text-gray-600">Personal Email</span>
                  <p className="font-medium">
                    {employee.personalemail || "N/A"}
                  </p>
                </div>
                <div>
                  <span className="text-gray-600">Phone</span>
                  <p className="font-medium">{employee.phone || "N/A"}</p>
                </div>
                <div>
                  <span className="text-gray-600">Hire Date</span>
                  <p className="font-medium">
                    {formatDate(employee.hire_date)}
                  </p>
                </div>

                <div>
                  <span className="text-gray-600">Start Date</span>
                  <p className="font-medium">
                    {formatDate(employee.start_date)}
                  </p>
                </div>
              </div>
            </div>

            {/* Employment Details */}
            <div>
              <h3 className="font-semibold mb-4 flex items-center">
                <Briefcase className="h-4 w-4 mr-2" />
                Employment Details
              </h3>
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div>
                  <span className="text-gray-600">Department</span>
                  <p className="font-medium">{employee.department}</p>
                </div>
                <div>
                  <span className="text-gray-600">Position</span>
                  <p className="font-medium">{employee.position}</p>
                </div>
                <div>
                  <span className="text-gray-600">Employment Type</span>
                  <p className="font-medium">
                    {employee.employment_type || "Full Time"}
                  </p>
                </div>
                <div>
                  <span className="text-gray-600">Work Location</span>
                  <p className="font-medium">
                    {employee.work_location || "On-site"}
                  </p>
                </div>
                <div>
                  <span className="text-gray-600">Reports To</span>
                  <p className="font-medium">
                    {employee.report_to || "N/A"}
                  </p>
                </div>
              </div>
            </div>

            {/* Compensation Details */}
            <div>
              <h3 className="font-semibold mb-4 flex items-center">
                <Banknote className="h-4 w-4 mr-2" />
                Compensation Details
              </h3>
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div>
                  <span className="text-gray-600">Base Salary</span>
                  <p className="font-medium">
                    {formatCurrency(employee.salary)}
                  </p>
                </div>
                <div>
                  <span className="text-gray-600">Bank Account</span>
                  <p className="font-medium">
                    {employee.bank_account_number || "N/A"}
                  </p>
                </div>
              </div>
            </div>
          </div>

          <DrawerFooter className="select-text border-t p-6">
            <div className="flex items-center justify-end space-x-3">
              <DrawerClose asChild>
                <Button variant="outline">Close</Button>
              </DrawerClose>
              <EmployeeDrawerEdit employee={employee}>
                <Button className="bg-blue-600 hover:bg-blue-700">
                  Edit Employee
                </Button>
              </EmployeeDrawerEdit>
            </div>
          </DrawerFooter>
        </DrawerContent>
      </Drawer>
    </>
  );
}

export function EmployeeDrawerEdit({
  employee,
  children,
  open: openProp,
  onOpenChange: onOpenChangeProp,
  onEmployeeUpdated,
}: {
  employee: Employee;
  children?: React.ReactNode;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  onEmployeeUpdated?: () => void;
}) {
  const isMobile = useIsMobile();
  const [isDrawerOpenInternal, setIsDrawerOpenInternal] = React.useState(false);
  const [loading, setLoading] = React.useState(false);
  const { user } = useAuth();
  // Support both controlled (open/onOpenChange) and uncontrolled (trigger-wrapper) usage.
  const isControlled = openProp !== undefined;
  const isDrawerOpen = isControlled ? openProp : isDrawerOpenInternal;
  const setIsDrawerOpen = isControlled
    ? (v: boolean) => onOpenChangeProp?.(v)
    : setIsDrawerOpenInternal;

  const [formData, setFormData] = React.useState({
    firstname: employee.firstname || "",
    middle_name: employee.middlename || "",
    surname: employee.surname || "",
    email: employee.email || "",
    personalemail: employee.personalemail || "",
    workemail: employee.workemail || "",
    phone: employee.phone || "",
    hire_date: employee.hire_date || new Date().toISOString().split("T")[0],
    start_date: employee.start_date || new Date().toISOString().split("T")[0],
    job_title_id: employee.job_title_id?.toString() || "",
    department: employee.department_id?.toString() || "",
    reports_to: employee.reports_to || "",
    base_salary: employee.salary.toString() || "",
    bank_account_number: employee.bank_account_number || "",
    status: employee.status || ("active" as const),
    employment_type:
      (employee.employment_type as any) || ("full_time" as const),
    work_location: (employee.work_location as any) || ("on-site" as const),
  });

  const [errors, setErrors] = React.useState<Record<string, string>>({});
  const [departments, setDepartments] = React.useState<
    { id: number; name: string }[]
  >([]);

  React.useEffect(() => {
    if (!user?.organization_id) return;
    departmentAPI.getDepartments(user.organization_id).then((res) => {
      if (res.success && res.data) {
        setDepartments(res.data.map((d) => ({ id: d.id, name: d.name })));
      }
    });
  }, [user?.organization_id]);

  React.useEffect(() => {
    if (departments.length > 0 && employee.department_id) {
      const match = departments.find((d) => d.id === employee.department_id);
      if (match) {
        setFormData((prev) => ({
          ...prev,
          department: match.id.toString(),
        }));
      }
    }
  }, [departments, employee.department_id]);

  const selectedDepartmentId = formData.department
    ? parseInt(formData.department)
    : null;
  const selectedDepartmentName = departments.find(
    (d) => d.id === selectedDepartmentId,
  )?.name;

  const validateForm = () => {
    const newErrors: Record<string, string> = {};

    if (!formData.firstname.trim()) {
      newErrors.firstname = "First name is required";
    }
    if (!formData.surname.trim()) {
      newErrors.surname = "Surname is required";
    }
    if (!formData.email.trim()) {
      newErrors.email = "Email is required";
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email)) {
      newErrors.email = "Invalid email format";
    }
    if (!formData.phone.trim()) {
      newErrors.phone = "Phone number is required";
    }
    if (!formData.department.trim()) {
      newErrors.department = "Department is required";
    }
    if (!formData.job_title_id.trim()) {
      newErrors.job_title_id = "Job title is required";
    }
    if (!formData.base_salary.trim()) {
      newErrors.base_salary = "Base salary is required";
    } else if (
      isNaN(parseFloat(formData.base_salary)) ||
      parseFloat(formData.base_salary) <= 0
    ) {
      newErrors.base_salary = "Please enter a valid salary";
    }

    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!validateForm() || !user?.organization_id) {
      return;
    }

    setLoading(true);
    try {
      // Build payload with only changed fields
      const payload: {
        firstname?: string;
        middlename?: string;
        surname?: string;
        email?: string;
        personalemail?: string;
        workemail?: string;
        phone?: string;
        hire_date?: string;
        start_date?: string;
        job_title_id?: number;
        department_id?: number;
        reports_to?: number | null;
        base_salary?: string;
        bank_account_number?: string;
        status?: Employee["status"];
        employment_type?: EmploymentType;
        work_location?: WorkLocation;
      } = {};

      // Compare with original employee data
      if (formData.firstname !== (employee.firstname || ""))
        payload.firstname = formData.firstname;
      // An empty string clears the middle name
      if (formData.middle_name.trim() !== (employee.middlename || ""))
        payload.middlename = formData.middle_name.trim();
      if (formData.surname !== (employee.surname || ""))
        payload.surname = formData.surname;
      if (formData.workemail !== (employee.workemail || ""))
        payload.workemail = formData.workemail;

      // Fix for personalemail - use undefined instead of null
      if (formData.personalemail !== (employee.personalemail || "")) {
        // Only include if it has a value, otherwise omit (undefined)
        if (formData.personalemail && formData.personalemail.trim()) {
          payload.personalemail = formData.personalemail;
        }
        // If it's empty and the original had a value, we want to clear it
        // But since we can't send null, we need to check if the API accepts empty string
        // Option 1: Send empty string if the API accepts it
        else if (employee.personalemail) {
          payload.personalemail = ""; // or omit this line if you don't want to clear it
        }
      }

      if (formData.phone !== (employee.phone || ""))
        payload.phone = formData.phone;
      if (formData.hire_date !== employee.hire_date)
        payload.hire_date = formData.hire_date;
      if (formData.start_date !== employee.start_date)
        payload.start_date = formData.start_date;
      if (formData.department !== employee.department_id?.toString())
        payload.department_id = parseInt(formData.department);
      if (formData.job_title_id !== (employee.job_title_id?.toString() || ""))
        payload.job_title_id = parseInt(formData.job_title_id);
      if (formData.reports_to !== (employee.reports_to || "")) {
        payload.reports_to = formData.reports_to
          ? parseInt(formData.reports_to)
          : null;
      }
      if (formData.base_salary !== employee.salary.toString())
        payload.base_salary = formData.base_salary;

      // Fix for bank_account_number - use undefined instead of null
      if (
        formData.bank_account_number !== (employee.bank_account_number || "")
      ) {
        if (
          formData.bank_account_number &&
          formData.bank_account_number.trim()
        ) {
          payload.bank_account_number = formData.bank_account_number;
        }
        // If clearing the field, omit it (undefined) or send empty string if API accepts it
        else if (employee.bank_account_number) {
          payload.bank_account_number = ""; // or omit this line
        }
      }

      if (formData.status !== employee.status) payload.status = formData.status;
      if (
        formData.employment_type !==
        (employee.employment_type as EmploymentType)
      )
        payload.employment_type = formData.employment_type;
      if (formData.work_location !== (employee.work_location as WorkLocation))
        payload.work_location = formData.work_location;

      // Fix the syntax error in your if statements (they were nested incorrectly)
      // The original code had a syntax error with nested if statements without braces

      if (Object.keys(payload).length === 0) {
        // If nothing changed, don't make API call
        toast.info("No changes detected");
        setLoading(false);
        return;
      }

      const response = await employeeAPI.updateEmployee(
        user.organization_id,
        parseInt(employee.id),
        payload,
      );

      if (response.success) {
        toast.success("Employee updated successfully!");
        onEmployeeUpdated?.();
        setIsDrawerOpen(false);
      } else {
        toast.error(response.error || "Failed to update employee");
      }
    } catch (error) {
      console.error("Error updating employee:", error);
      toast.error("An error occurred while updating employee");
    } finally {
      setLoading(false);
    }
  };

  const handleInputChange = (field: string, value: string) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
    if (errors[field]) {
      setErrors((prev) => ({ ...prev, [field]: "" }));
    }
  };

  const initials =
    `${formData.firstname[0] || ""}${formData.surname[0] || ""}`.toUpperCase();

  return (
    <>
      {!isControlled && (
        <div onClick={() => setIsDrawerOpen(true)}>{children}</div>
      )}

      <Drawer
        data-vaul-no-drag
        open={isDrawerOpen}
        onOpenChange={setIsDrawerOpen}
        direction={isMobile ? "bottom" : "right"}
      >
        <DrawerContent className="select-text h-full min-w-xl ml-auto bg-white">
          <DrawerHeader hideExpand className="border-b">
            <div className="flex items-center justify-between">
              <div className="flex items-center space-x-3">
                <div className="h-12 w-12 bg-blue-100 rounded-full flex items-center justify-center">
                  <User className="h-6 w-6 text-blue-600" />
                </div>
                <div>
                  <DrawerTitle className="text-xl font-semibold">
                    Edit Employee
                  </DrawerTitle>
                  <DrawerDescription>Update employee details</DrawerDescription>
                </div>
              </div>
              <div className="flex items-center gap-1">
                <DrawerExpandButton />
                <DrawerClose asChild>
                  <Button variant="ghost" size="icon">
                    <X className="h-4 w-4" />
                  </Button>
                </DrawerClose>
              </div>
            </div>
          </DrawerHeader>

          <div className="flex-1 overflow-y-auto p-6">
            <form data-drawer-cards onSubmit={handleSubmit} className="space-y-6">
              {/* Employee Profile Section */}
              <div className="bg-blue-50 p-4 rounded-lg">
                <div className="flex items-center space-x-4">
                  <div className="relative">
                    <div className="h-16 w-16 rounded-full bg-white flex items-center justify-center border-2 border-blue-200">
                      <span className="text-xl font-bold text-blue-600">
                        {initials || "?"}
                      </span>
                    </div>
                    <div className="absolute -bottom-1 -right-1 h-6 w-6 bg-green-500 rounded-full border-2 border-white"></div>
                  </div>
                  <div className="flex-1">
                    <div className="flex items-center space-x-2 mb-1">
                      <span className="text-xs text-gray-500 bg-white px-2 py-1 rounded">
                        ID: {employee.id}
                      </span>
                    </div>
                    <div className="grid grid-cols-3 gap-2">
                      <div>
                        <Input
                          placeholder="First Name"
                          value={formData.firstname}
                          onChange={(e) =>
                            handleInputChange("firstname", e.target.value)
                          }
                          className={errors.firstname ? "border-red-500" : ""}
                        />
                        {errors.firstname && (
                          <p className="text-xs text-red-500 mt-1">
                            {errors.firstname}
                          </p>
                        )}
                      </div>
                      <div>
                        <Input
                          placeholder="Middle Name (Optional)"
                          value={formData.middle_name}
                          onChange={(e) =>
                            handleInputChange("middle_name", e.target.value)
                          }
                        />
                      </div>
                      <div>
                        <Input
                          placeholder="Surname"
                          value={formData.surname}
                          onChange={(e) =>
                            handleInputChange("surname", e.target.value)
                          }
                          className={errors.surname ? "border-red-500" : ""}
                        />
                        {errors.surname && (
                          <p className="text-xs text-red-500 mt-1">
                            {errors.surname}
                          </p>
                        )}
                      </div>
                    </div>
                    <div className="mt-2">
                      <span className="inline-flex items-center px-2 py-1 text-xs font-medium text-green-800 bg-green-100 rounded-full">
                        <CheckCheck size={12} className="mr-1" />
                        {formData.status.charAt(0).toUpperCase() +
                          formData.status.slice(1)}
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              {/* Contact Information */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Mail className="h-4 w-4 mr-2" />
                  Contact Information
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Work Email <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="email"
                      placeholder="employee@company.com"
                      value={formData.workemail}
                      onChange={(e) =>
                        handleInputChange("workemail", e.target.value)
                      }
                      className={errors.workemail ? "border-red-500" : ""}
                    />
                    {errors.workemail && (
                      <p className="text-xs text-red-500">{errors.workemail}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Personal Email <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="email"
                      placeholder="personal@email.com"
                      value={formData.personalemail}
                      onChange={(e) =>
                        handleInputChange("personalemail", e.target.value)
                      }
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Phone Number <span className="text-red-500">*</span>
                    </label>
                    <Input
                      type="tel"
                      placeholder="0700 000 000"
                      value={formData.phone}
                      onChange={(e) =>
                        handleInputChange("phone", e.target.value)
                      }
                      className={errors.phone ? "border-red-500" : ""}
                    />
                    {errors.phone && (
                      <p className="text-xs text-red-500">{errors.phone}</p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Hire Date
                    </label>
                    <DateField
                      value={formData.hire_date}
                      onChange={(v) => handleInputChange("hire_date", v)}
                      placeholder="Select hire date"
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Start Date
                    </label>
                    <DateField
                      value={formData.start_date}
                      onChange={(v) => handleInputChange("start_date", v)}
                      placeholder="Select start date"
                    />
                  </div>
                </div>
              </div>

              {/* Employment Details */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Briefcase className="h-4 w-4 mr-2" />
                  Employment Details
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Department <span className="text-red-500">*</span>
                    </label>
                    <Select
                      value={formData.department}
                      onValueChange={(value) => {
                        handleInputChange("department", value);
                        handleInputChange("job_title_id", "");
                      }}
                    >
                      <SelectTrigger
                        className={errors.department ? "border-red-500" : ""}
                      >
                        <SelectValue placeholder="Select department ..." />
                      </SelectTrigger>
                      <SelectContent searchable>
                        {departments.length > 0 ? (
                          departments.map((dept) => (
                            <SelectItem
                              key={dept.id}
                              value={dept.id.toString()}
                            >
                              {dept.name}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-departments" disabled>
                            No departments found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                    {errors.department && (
                      <p className="text-xs text-red-500">
                        {errors.department}
                      </p>
                    )}
                  </div>
                  <JobTitleField
                    organizationId={user?.organization_id}
                    departmentId={selectedDepartmentId}
                    departmentName={selectedDepartmentName}
                    value={formData.job_title_id}
                    onChange={(id) => handleInputChange("job_title_id", id)}
                    error={errors.job_title_id}
                  />
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Employment Type
                    </label>
                    <Select
                      value={formData.employment_type}
                      onValueChange={(value: EmploymentType) =>
                        handleInputChange("employment_type", value)
                      }
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Select type" />
                      </SelectTrigger>

                      <SelectContent>
                        {employmentTypes && employmentTypes.length > 0 ? (
                          employmentTypes.map((type) => (
                            <SelectItem key={type.value} value={type.value}>
                              {type.label}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-employment-types" disabled>
                            No employment types found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Work Location
                    </label>
                    <Select
                      value={formData.work_location}
                      onValueChange={(value: WorkLocation) =>
                        handleInputChange("work_location", value)
                      }
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Select location" />
                      </SelectTrigger>

                      <SelectContent>
                        {workLocations && workLocations.length > 0 ? (
                          workLocations.map((location) => (
                            <SelectItem
                              key={location.value}
                              value={location.value}
                            >
                              {location.label}
                            </SelectItem>
                          ))
                        ) : (
                          <SelectItem value="no-locations" disabled>
                            No work locations found
                          </SelectItem>
                        )}
                      </SelectContent>
                    </Select>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Reports To (Optional)
                    </label>
                    <Input
                      placeholder="Manager ID or Name"
                      value={formData.reports_to}
                      onChange={(e) =>
                        handleInputChange("reports_to", e.target.value)
                      }
                    />
                  </div>
                </div>
              </div>

              {/* Compensation Details */}
              <div>
                <h3 className="font-semibold mb-4 flex items-center">
                  <Banknote className="h-4 w-4 mr-2" />
                  Compensation Details
                </h3>
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Base Salary <span className="text-red-500">*</span>
                    </label>
                    <AmountInput
                      placeholder="e.g., 75000"
                      value={formData.base_salary}
                      onChange={(e) =>
                        handleInputChange("base_salary", e.target.value)
                      }
                      className={errors.base_salary ? "border-red-500" : ""}
                    />
                    {errors.base_salary && (
                      <p className="text-xs text-red-500">
                        {errors.base_salary}
                      </p>
                    )}
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700">
                      Bank Account Number (Optional)
                    </label>
                    <Input
                      placeholder="e.g., 1234567890"
                      value={formData.bank_account_number}
                      onChange={(e) =>
                        handleInputChange("bank_account_number", e.target.value)
                      }
                    />
                  </div>
                </div>
              </div>

              {/* Status */}
              <div>
                <h3 className="font-semibold mb-4">Status</h3>
                <div className="grid grid-cols-4 gap-2">
                  {employeeStatuses.map(({ label, value }) => (
                    <div key={value} className="flex items-center space-x-2">
                      <Checkbox
                        id={`edit-status-${value}`}
                        checked={formData.status === value}
                        onCheckedChange={() =>
                          handleInputChange("status", value)
                        }
                      />
                      <Label
                        htmlFor={`edit-status-${value}`}
                        className="text-sm"
                      >
                        {label}
                      </Label>
                    </div>
                  ))}
                </div>
              </div>
            </form>
          </div>

          <DrawerFooter inline className="select-text border-t p-6">
            <div className="flex items-center justify-end space-x-3">
              <DrawerClose asChild>
                <Button variant="outline">Cancel</Button>
              </DrawerClose>
              <Button
                onClick={handleSubmit}
                disabled={loading}
                className="bg-blue-600 hover:bg-blue-700"
              >
                {loading ? (
                  <>
                    <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent mr-2" />
                    Saving...
                  </>
                ) : (
                  <>
                    <CheckCheck className="h-4 w-4 mr-2" />
                    Save Changes
                  </>
                )}
              </Button>
            </div>
          </DrawerFooter>
        </DrawerContent>
      </Drawer>
    </>
  );
}