"use client";

import { formatCurrency } from "@/utils/currency";
import React, { useState, useEffect, useCallback } from "react";
import { Download, Eye, FileText } from "lucide-react";
import { p9API, P9FormType } from "@/services/api/p9";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { DataTable, ColumnDef } from "@/components/table";
import { RowActions } from "@/components/row-actions";
import { useAuth } from "@/lib/AuthContext";
import { p9FormAPI } from "@/services/api/p9forms";
import { P9PreviewModal } from "@/components/p9/p9-preview-modal";
import { toast } from "sonner";

const P9Table: React.FC = () => {
  const { user } = useAuth();
  const [forms, setForms] = useState<P9FormType[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const [previewYear, setPreviewYear] = useState<number | undefined>();

  const fetchP9Forms = useCallback(async () => {
    if (!user?.organization_id || !user?.employee?.id) {
      setError("No organization or employee ID found. Please log in again.");
      setLoading(false);
      return;
    }

    try {
      setLoading(true);
      setError(null);

      const response = await p9API.getEmployeeP9Forms(
        user.organization_id,
        user.employee.id,
      );

      if (response.success && response.data) {
        setForms(Array.isArray(response.data) ? response.data : []);
      } else {
        setError(response.error || "Failed to fetch P9 forms");
        setForms([]);
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : "An error occurred");
      setForms([]);
    } finally {
      setLoading(false);
    }
  }, [user?.organization_id, user?.employee?.id]);

  useEffect(() => {
    if (user?.organization_id && user?.employee?.id) {
      fetchP9Forms();
    }
  }, [fetchP9Forms, user?.organization_id, user?.employee?.id]);

  const handleDownload = async (form: P9FormType) => {
    if (!user?.organization_id || !user?.employee?.id) return;
    setDownloadingId(form.id);
    const ok = await p9FormAPI.downloadP9Pdf(user.organization_id, user.employee.id, form.year);
    if (!ok) toast.error("Could not download the PDF");
    setDownloadingId(null);
  };

  const getStatusBadge = (status: string) => {
    const config: Record<string, string> = {
      filed: "bg-green-100 text-green-800",
      pending: "bg-yellow-100 text-yellow-800",
      draft: "bg-gray-100 text-gray-700",
    };
    return (
      <Badge className={config[status] ?? "bg-gray-100 text-gray-700"}>
        {status.charAt(0).toUpperCase() + status.slice(1)}
      </Badge>
    );
  };

  const columns: ColumnDef<P9FormType>[] = [
    {
      key: "year",
      header: "Tax Year",
      cell: (row) => (
        <span className="font-semibold">{row.year}</span>
      ),
    },
    {
      key: "p9number",
      header: "P9 Number",
      cell: (row) => (
        <div className="flex items-center gap-2">
          <FileText className="h-4 w-4 text-blue-500 shrink-0" />
          <span className="font-mono text-sm">{row.p9number}</span>
        </div>
      ),
    },
    {
      key: "employee_pin",
      header: "Employee PIN",
      cell: (row) => (
        <span className="font-mono text-sm">{row.employee_pin}</span>
      ),
    },
    {
      key: "total_gross_pay",
      header: "Gross Pay",
      cell: (row) => (
        <span className="tabular-nums">
          {formatCurrency(row.total_gross_pay)}
        </span>
      ),
    },
    {
      key: "total_taxable_pay",
      header: "Taxable Pay",
      cell: (row) => (
        <span className="tabular-nums">
          {formatCurrency(row.total_taxable_pay)}
        </span>
      ),
    },
    {
      key: "total_paye",
      header: "Total PAYE",
      cell: (row) => (
        <span className="tabular-nums font-semibold">
          {formatCurrency(row.total_paye)}
        </span>
      ),
    },
    {
      key: "status",
      header: "Status",
      cell: (row) => getStatusBadge(row.status),
    },
    {
      key: "generatedat",
      header: "Generated",
      cell: (row) => (
        <span className="text-sm text-gray-600">
          {new Date(row.generatedat).toLocaleDateString("en-KE", {
            day: "numeric",
            month: "short",
            year: "numeric",
          })}
        </span>
      ),
    },
        {
      key: "actions",
      header: "Actions",
      cell: (row) => {
        const isDownloading = downloadingId === row.id;
        return (
          <RowActions
            layout="icons"
            actions={[
              { key: "preview", label: "Preview P9", icon: Eye, onClick: () => setPreviewYear(row.year) },
              { key: "download", label: isDownloading ? "Preparing..." : "Download PDF", icon: Download, disabled: isDownloading, onClick: () => handleDownload(row) },
            ]}
          />
        );
      },
    },
  ];

  return (
    <div className="bg-white rounded-xl border shadow-sm">
      <div className="flex items-center justify-between px-6 py-4 border-b">
        <div>
          <h2 className="text-base font-semibold text-gray-900">P9 Forms</h2>
          <p className="text-sm text-muted-foreground mt-0.5">
            Your annual tax deduction cards issued by the employer
          </p>
        </div>
        <Button variant="outline" size="sm" onClick={() => setPreviewYear(new Date().getFullYear())}>
          <Eye className="mr-2 h-4 w-4" />
          Preview {new Date().getFullYear()}
        </Button>
      </div>

      <div className="p-4">
        <DataTable
          selection={{
            getId: (r) => r.year,
            actions: [
    { label: "Download", run: (r) => p9FormAPI.downloadP9Pdf(user!.organization_id!, user!.employee!.id, r.year) },
  ],
          }}
          data={forms}
          columns={columns}
          loading={loading}
          error={error}
          emptyMessage="No P9 forms found"
        />
      </div>
      <P9PreviewModal
        open={previewYear !== undefined}
        onOpenChange={(value) => !value && setPreviewYear(undefined)}
        organizationId={user?.organization_id}
        employeeId={user?.employee?.id}
        year={previewYear}
      />
    </div>
  );
};

export default P9Table;