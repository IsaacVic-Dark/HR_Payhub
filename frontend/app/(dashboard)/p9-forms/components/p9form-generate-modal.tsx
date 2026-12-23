"use client";

import { useEffect, useState } from "react";
import { employeeAPI } from "@/services/api/employee";
import { P9PreviewModal } from "@/components/p9/p9-preview-modal";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/lib/AuthContext";
import { p9FormAPI } from "@/services/api/p9forms";
import { toast } from "sonner";
import { Loader2 } from "lucide-react";

interface P9FormGenerateModalProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSuccess: () => void;
}

export function P9FormGenerateModal({
  open,
  onOpenChange,
  onSuccess,
}: P9FormGenerateModalProps) {
  const { user } = useAuth();
  const [loading, setLoading] = useState(false);
  const [selectedYear, setSelectedYear] = useState<number>(new Date().getFullYear());
  const [regenerate, setRegenerate] = useState(false);
  const [employees, setEmployees] = useState<any[]>([]);
  const [employeeId, setEmployeeId] = useState<number | undefined>();
  const [previewOpen, setPreviewOpen] = useState(false);

  useEffect(() => {
    if (!open || !user?.organization_id) return;
    employeeAPI.getEmployees(user.organization_id).then((res) => {
      const data = res.data as any;
      setEmployees(Array.isArray(data) ? data : data?.employees ?? []);
    });
  }, [open, user?.organization_id]);

  const handleGenerate = async () => {
    if (!user?.organization_id) return;

    try {
      setLoading(true);
      
      const response = await p9FormAPI.generateP9Forms(user.organization_id, {
        year: selectedYear,
        regenerate,
        employee_ids: employeeId ? [employeeId] : undefined,
      });

      if (response.success) {
        const result = response.data as any;
        toast.success(response.message || "P9 forms generated");
        if (result?.skipped?.length) toast.info(`${result.skipped.length} skipped. ${result.skipped[0].reason}`);
        onSuccess();
        onOpenChange(false);
      } else {
        toast.error(response.error || "Failed to generate P9 forms");
      }
    } catch {
      toast.error("An error occurred while generating P9 forms");
    } finally {
      setLoading(false);
    }
  };

  const years = [0, 1, 2].map((i) => new Date().getFullYear() - i);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-[425px]">
        <DialogHeader>
          <DialogTitle>Generate P9 Forms</DialogTitle>
        </DialogHeader>

        <div className="py-4">
          <div className="space-y-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Tax Year
              </label>
              <select
                value={selectedYear}
                onChange={(e) => setSelectedYear(parseInt(e.target.value))}
                className="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                {years.map((year) => (
                  <option key={year} value={year}>
                    {year}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="p9-employee" className="block text-sm font-medium text-gray-700 mb-1">
                Employee
              </label>
              <div className="flex gap-2">
                <select
                  id="p9-employee"
                  value={employeeId ?? ""}
                  onChange={(e) => setEmployeeId(e.target.value ? Number(e.target.value) : undefined)}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md text-sm"
                >
                  <option value="">All employees</option>
                  {employees.map((emp) => (
                    <option key={emp.id} value={emp.id}>{emp.firstname} {emp.surname}</option>
                  ))}
                </select>
                <Button variant="outline" disabled={!employeeId} onClick={() => setPreviewOpen(true)}>
                  Preview
                </Button>
              </div>
            </div>

            <div className="flex items-center gap-2">
              <input
                type="checkbox"
                id="regenerate"
                checked={regenerate}
                onChange={(e) => setRegenerate(e.target.checked)}
                className="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500"
              />
              <label htmlFor="regenerate" className="text-sm text-gray-700">
                Regenerate existing forms
              </label>
            </div>

            <p className="text-xs text-gray-500 bg-blue-50 p-3 rounded-md">
              Uses finalized payruns paid in {selectedYear}.
              {regenerate
                ? " Existing forms are updated; sent or filed forms with changes get a new version."
                : " Employees who already have a form are skipped."}
            </p>
          </div>
        </div>

        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={loading}
          >
            Cancel
          </Button>
          <Button
            onClick={handleGenerate}
            disabled={loading}
            className="bg-blue-600 hover:bg-blue-700"
          >
            {loading ? (
              <>
                <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                Generating...
              </>
            ) : (
              "Generate"
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
      <P9PreviewModal
        open={previewOpen}
        onOpenChange={setPreviewOpen}
        organizationId={user?.organization_id}
        employeeId={employeeId}
        year={selectedYear}
      />
    </Dialog>
  );
}