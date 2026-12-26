"use client";

import { AmountInput } from "@/components/ui/amount-input";
import { formatCurrency } from "@/utils/currency";
import { useState, useEffect } from "react";
import { useAuth } from "@/lib/AuthContext";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { loanAPI, type MinimalLoanType } from "@/services/api/loan";
import { useLoanSettings } from "@/hooks/use-loan-settings";
import { CheckoffFields, LoanSourceSwitch, emptyCheckoff, checkoffError, checkoffFormData } from "@/app/(dashboard)/loans/components/checkoff-fields";
import { checkoffAPI } from "@/services/api/checkoff";

interface LoanApplyFormProps {
  onSuccess: () => void;
}

export function LoanApplyForm({ onSuccess }: LoanApplyFormProps) {
  const { user } = useAuth();
  const orgId     = user?.organization_id ?? 0;
  const employeeId = user?.employee?.id ?? 0;

  const [loanTypes, setLoanTypes]   = useState<MinimalLoanType[]>([]);
  const [loading, setLoading]       = useState(false);
  const [typesLoading, setTypesLoading] = useState(true);
  const [selectedType, setSelectedType] = useState<MinimalLoanType | null>(null);

  const settings = useLoanSettings();
  const maxMonthly = settings?.max_monthly_deduction;
  const [source, setSource] = useState<"employer" | "check_off">("employer");
  const [checkoff, setCheckoff] = useState(emptyCheckoff);
  const employerOn = settings?.enabled !== false;
  const canCheckoff = ["employee", "admin", "hr_manager"].includes(user?.user_type ?? "");
  const activeSource = !canCheckoff ? "employer" : employerOn ? source : "check_off";
  const overLimit = (value: string) => maxMonthly != null && Number(value) > maxMonthly;

  const [form, setForm] = useState({
    config_id:         "",
    amount:            "",
    start_date:        "",
    end_date:          "",
    monthly_deduction: "",
    purpose:           "",
  });

  useEffect(() => {
    if (!orgId) return;
    loanAPI.getLoanTypes(orgId).then((res) => {
      if (res.success && res.data) setLoanTypes(res.data as MinimalLoanType[]);
    }).finally(() => setTypesLoading(false));
  }, [orgId]);

  const handleTypeChange = (id: string) => {
    const t = loanTypes.find((lt) => lt.id === Number(id)) ?? null;
    setSelectedType(t);
    setForm((f) => ({ ...f, config_id: id }));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (activeSource === "check_off") {
      const problem = checkoffError(checkoff);
      if (problem) return void toast.error(problem);
      setLoading(true);
      const res = await checkoffAPI.create(orgId, checkoffFormData(checkoff, employeeId));
      setLoading(false);
      if (!res.success) return void toast.error(res.message);
      toast.success(res.message);
      setCheckoff(emptyCheckoff);
      return onSuccess();
    }
    if (!form.config_id || !form.amount || !form.start_date) {
        toast.error("Loan type, amount, and start date are required.");      return;
    }
    if (!form.monthly_deduction || overLimit(form.monthly_deduction)) {
      toast.error(maxMonthly != null
        ? `Enter a monthly deduction of at most ${formatCurrency(maxMonthly)}.`
        : "Enter a monthly deduction.");
      return;
    }
    setLoading(true);
    const res = await loanAPI.applyLoan(orgId, employeeId, {
      config_id:         Number(form.config_id),
      amount:            Number(form.amount),
      start_date:        form.start_date,
      end_date:          form.end_date || null,
      monthly_deduction: form.monthly_deduction ? Number(form.monthly_deduction) : null,
      purpose:           form.purpose || null,
    });
    setLoading(false);

    if (res.success) {
      toast.success(
        res.message ??
            "Your loan application has been submitted for review."
        );
      setForm({ config_id: "", amount: "", start_date: "", end_date: "", monthly_deduction: "", purpose: "" });
      setSelectedType(null);
      onSuccess();
    } else {
      toast.error(res.error ?? res.message ?? "Failed to submit loan application.");
    }
  };

  if (activeSource === "check_off") {
    return (
      <form onSubmit={handleSubmit} className="space-y-4">
        {employerOn && <LoanSourceSwitch value={source} onChange={setSource} />}
        <CheckoffFields value={checkoff} onChange={setCheckoff} max={settings?.max_checkoff_deduction} />
        <Button type="submit" className="w-full" disabled={loading}>
          {loading ? "Submitting…" : "Submit for approval"}
        </Button>
      </form>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      {canCheckoff && <LoanSourceSwitch value={source} onChange={setSource} />}
      {/* Loan type */}
      <div className="space-y-1.5">
        <Label htmlFor="lt_select">Loan Type <span className="text-red-500">*</span></Label>
        {typesLoading ? (
          <div className="h-9 bg-muted rounded animate-pulse" />
        ) : (
          <Select
            value={form.config_id}
            onValueChange={handleTypeChange}
            disabled={loading}
          >
            <SelectTrigger id="lt_select" className="w-full">
              <SelectValue placeholder="Select a loan type…" />
            </SelectTrigger>
            <SelectContent searchable searchPlaceholder="Search loan types...">
              <SelectGroup>
                <SelectLabel>Loan Types</SelectLabel>
                {loanTypes.map((lt) => (
                  <SelectItem key={lt.id} value={String(lt.id)}>
                    {lt.name}
                    {lt.max_amount ? ` — max ${formatCurrency(Number(lt.max_amount))}` : ""}
                    {lt.interest_rate ? ` · ${lt.interest_rate}% p.a.` : ""}
                  </SelectItem>
                ))}
              </SelectGroup>
            </SelectContent>
          </Select>
        )}
        {selectedType && (
          <p className="text-xs text-muted-foreground">
            {selectedType.max_amount && `Maximum: ${formatCurrency(Number(selectedType.max_amount))}`}
            {selectedType.interest_rate && ` · Interest: ${selectedType.interest_rate}% p.a.`}
          </p>
        )}
      </div>

      {/* Amount */}
      <div className="space-y-1.5">
        <Label htmlFor="apply_amount">
          Amount <span className="text-red-500">*</span>
          {selectedType?.max_amount && (
            <span className="ml-2 text-xs text-muted-foreground font-normal">
              Max: {formatCurrency(selectedType.max_amount)}
            </span>
          )}
        </Label>
        <AmountInput
          id="apply_amount"
          min={1}
          placeholder="e.g. 50000"
          value={form.amount}
          onChange={(e) => setForm((f) => ({ ...f, amount: e.target.value }))}
          disabled={loading}
        />
      </div>

      {/* Dates */}
      <div className="grid grid-cols-2 gap-4">
        <div className="space-y-1.5">
          <Label htmlFor="apply_start">Start Date <span className="text-red-500">*</span></Label>
          <Input
            id="apply_start"
            type="date"
            value={form.start_date}
            onChange={(e) => setForm((f) => ({ ...f, start_date: e.target.value }))}
            disabled={loading}
          />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="apply_end">End Date</Label>
          <Input
            id="apply_end"
            type="date"
            value={form.end_date}
            onChange={(e) => setForm((f) => ({ ...f, end_date: e.target.value }))}
            disabled={loading}
          />
        </div>
      </div>

      {/* Monthly deduction */}
      <div className="space-y-1.5">
        <Label htmlFor="apply_monthly">Monthly Deduction <span className="text-red-500">*</span></Label>
        <AmountInput
          id="apply_monthly"
          min={1}
          placeholder="e.g. 5000"
          value={form.monthly_deduction}
          onChange={(e) => setForm((f) => ({ ...f, monthly_deduction: e.target.value }))}
          disabled={loading}
        />
        {maxMonthly != null && (
          <p className={`text-xs ${overLimit(form.monthly_deduction) ? "text-red-600" : "text-muted-foreground"}`}>
            Maximum allowed: {formatCurrency(maxMonthly)} a month
          </p>
        )}
      </div>

      {/* Purpose */}
      <div className="space-y-1.5">
        <Label htmlFor="apply_purpose">Purpose</Label>
        <textarea
          id="apply_purpose"
          rows={3}
          className="w-full px-3 py-2 border border-input rounded-md text-sm bg-background focus:outline-none focus:ring-2 focus:ring-ring resize-none"
          placeholder="Briefly describe why you need this loan…"
          value={form.purpose}
          onChange={(e) => setForm((f) => ({ ...f, purpose: e.target.value }))}
          disabled={loading}
        />
      </div>

      <Button type="submit" className="w-full" disabled={loading || !form.config_id || !form.amount || !form.start_date || !form.monthly_deduction || overLimit(form.monthly_deduction)}>
        {loading ? "Submitting…" : "Submit Application"}
      </Button>
    </form>
  );
}