"use client";

import { formatCurrency } from "@/utils/currency";
import { useUrlModal } from "@/hooks/use-url-modal";
import { useCallback, useEffect, useState } from "react";
import { Plus } from "lucide-react";
import { SectionCards, type CardDetail } from "@/components/section-cards";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from "@/components/ui/dialog";
import MyLoansTable from "@/app/(dashboard)/myloans/components/my-loans-table";
import { LoanApplyForm } from "@/app/(dashboard)/myloans/components/loan-apply-form";
import { loanAPI, LoanType, IN_PROGRESS_STATUSES } from "@/services/api/loan";
import { useAuth } from "@/lib/AuthContext";
import { useLoanSettings } from "@/hooks/use-loan-settings";

export default function MyLoansPage() {
  const { user } = useAuth();
  const orgId = user?.organization_id ?? 0;
  const employeeId = user?.employee?.id ?? 0;
  // Check-off applications stay open when employer loans are switched off.
  const canApply = useLoanSettings() !== null;

  console.log("This is user data:", user);

  const [loans, setLoans] = useState<LoanType[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const createModal = useUrlModal("create");
  const applyOpen = createModal.open;
  const setApplyOpen = createModal.onOpenChange;

  // ── Fetch the employee's loans ────────────────────────────────────────────
  const fetchLoans = useCallback(async () => {
    if (!orgId || !employeeId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    const res = await loanAPI.getEmployeeLoans(orgId, employeeId, { page: 1, per_page: 100 });
    if (res.success && res.data) {
      const data = Array.isArray(res.data) ? res.data : (res.data as any).loans ?? [];
      setLoans(data);
    } else {
      setLoans([]);
      if (!res.message?.toLowerCase().includes("no loans")) {
        setError(res.error ?? "Failed to fetch your loans");
      }
    }
    setLoading(false);
  }, [orgId, employeeId]);

  useEffect(() => { fetchLoans(); }, [fetchLoans]);

  // ── Summary stats (derived client-side from the employee's loans) ────────
  const totalLoans = loans.length;
  const totalLoaned = loans.reduce((sum, l) => sum + (Number(l.amount) || 0), 0);
  const totalOutstanding = loans.reduce((sum, l) => sum + (Number(l.balance_remaining) || 0), 0);
  const totalRepaid = loans.reduce((sum, l) => sum + (Number(l.total_repaid) || 0), 0);
  const inProgressCount = loans.filter((l) => IN_PROGRESS_STATUSES.includes(l.status)).length;
  const activeCount = loans.filter((l) => ["approved", "active"].includes(l.status)).length;

  const cardDetails: CardDetail[] = [
    {
      title: "My Loans",
      value: totalLoans.toString(),
      change: totalLoaned ? `${formatCurrency(totalLoaned)}` : "—",
      changeIcon: null,
      description: "All loan applications you've submitted.",
      footerText: "Across all statuses",
    },
    {
      title: "Outstanding Balance",
      value: `${formatCurrency(totalOutstanding)}`,
      change: totalRepaid ? `${formatCurrency(totalRepaid)} repaid` : "—",
      changeIcon: null,
      description: "Total amount you still owe.",
      footerText: "Sum of active loan balances",
    },
    {
      title: "In Progress",
      value: inProgressCount.toString(),
      change: "Awaiting decision",
      changeIcon: null,
      description: "Applications moving through approval.",
      footerText: "Manager → HR → Finance → Disburse",
    },
    {
      title: "Active Loans",
      value: activeCount.toString(),
      change: "Approved & disbursed",
      changeIcon: null,
      description: "Loans currently being repaid.",
      footerText: "Active repayment schedules",
    },
  ];

  const handleApplySuccess = () => {
    setApplyOpen(false);
    fetchLoans();
  };

  return (
    <div className="flex flex-1 flex-col">
      <div className="@container/main flex flex-1 flex-col gap-2">
        <div className="mt-4 mx-6 flex items-start justify-between gap-4">
          <div className="space-y-1">
            <h1 className="text-2xl font-medium">My Loans</h1>
            <p className="text-sm text-muted-foreground">
              View your loan applications, and track approval progress.
            </p>
          </div>
          {canApply && (
            <Button onClick={() => setApplyOpen(true)} className="flex items-center gap-1.5 shrink-0">
              <Plus className="w-4 h-4" />
              Apply for Loan
            </Button>
          )}
        </div>

        <div className="flex flex-col gap-4 py-4 md:gap-6 md:py-6">
          <SectionCards details={cardDetails} />
          <MyLoansTable loans={loans} loading={loading} error={error} onRefresh={fetchLoans} />
        </div>
      </div>

      {/* Apply for Loan dialog */}
      <Dialog open={applyOpen && canApply} onOpenChange={setApplyOpen}>
        <DialogContent className="max-w-lg max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Apply for a Loan</DialogTitle>
            <DialogDescription>
              Employer loans go to your line manager for approval. Check-off loans go to an admin.
            </DialogDescription>
          </DialogHeader>
          <LoanApplyForm onSuccess={handleApplySuccess} />
        </DialogContent>
      </Dialog>
    </div>
  );
}