"use client";

import { useState } from "react";
import { toast } from "sonner";
import { AmountInput } from "@/components/ui/amount-input";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { checkoffAPI } from "@/services/api/checkoff";
import type { LoanType } from "@/services/api/loan";

export type CheckoffAction = "approve" | "reject" | "update" | "stop";

export const CHECKOFF_LABELS: Record<CheckoffAction, string> = {
  approve: "Approve",
  reject: "Reject",
  update: "Edit terms",
  stop: "Stop deductions",
};

/** Mount with a `key` per loan and action so the fields start fresh. */
export function CheckoffManageDialog({
  orgId,
  loan,
  action,
  onClose,
  onDone,
}: {
  orgId: number;
  loan: LoanType;
  action: CheckoffAction;
  onClose: () => void;
  onDone: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [v, setV] = useState({
    reason: "",
    loan_number: loan.lender_loan_number ?? "",
    amount: String(loan.amount),
    monthly_deduction: String(loan.monthly_deduction ?? ""),
    months: String(loan.months_remaining ?? loan.instalment_count ?? ""),
  });
  const set = (patch: Partial<typeof v>) => setV((old) => ({ ...old, ...patch }));

  const confirm = async () => {
    if (action !== "approve" && !v.reason.trim()) return toast.error("Give a reason");
    setBusy(true);
    const res = await checkoffAPI.action(orgId, loan.loan_id, action, v);
    setBusy(false);
    if (!res.success) return toast.error(res.message);
    toast.success(res.message);
    onDone();
  };

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{CHECKOFF_LABELS[action]}</DialogTitle>
          <DialogDescription>
            {loan.employee.full_name}, {loan.loan_type.name}
          </DialogDescription>
        </DialogHeader>

        {action === "update" && (
          <div className="grid grid-cols-2 gap-3">
            <div className="space-y-1.5">
              <Label>Loan number</Label>
              <Input value={v.loan_number} onChange={(e) => set({ loan_number: e.target.value })} />
            </div>
            <div className="space-y-1.5">
              <Label>Loan amount</Label>
              <AmountInput value={v.amount} onChange={(e) => set({ amount: e.target.value })} />
            </div>
            <div className="space-y-1.5">
              <Label>Monthly deduction</Label>
              <AmountInput value={v.monthly_deduction} onChange={(e) => set({ monthly_deduction: e.target.value })} />
            </div>
            <div className="space-y-1.5">
              <Label>Months left</Label>
              <Input type="number" min={1} value={v.months} onChange={(e) => set({ months: e.target.value })} />
            </div>
          </div>
        )}

        {action !== "approve" && (
          <div className="space-y-1.5">
            <Label>Reason</Label>
            <Input value={v.reason} onChange={(e) => set({ reason: e.target.value })} />
          </div>
        )}

        <div className="flex justify-end gap-2">
          <Button variant="outline" onClick={onClose} disabled={busy}>Cancel</Button>
          <Button onClick={confirm} disabled={busy}>{busy ? "Saving…" : CHECKOFF_LABELS[action]}</Button>
        </div>
      </DialogContent>
    </Dialog>
  );
}
