"use client";

import { AmountInput } from "@/components/ui/amount-input";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";
import { formatCurrency } from "@/utils/currency";

export const emptyCheckoff = {
  lender_name: "",
  loan_number: "",
  amount: "",
  monthly_deduction: "",
  months: "",
  start_date: "",
  form: null as File | null,
};
export type CheckoffValues = typeof emptyCheckoff;

/** First problem with the form, or null. */
export function checkoffError(v: CheckoffValues): string | null {
  if (!v.lender_name.trim()) return "Enter the lender's name";
  if (!v.loan_number.trim()) return "Enter the loan number";
  if (!(Number(v.amount) > 0)) return "Enter the loan amount";
  if (!(Number(v.monthly_deduction) > 0)) return "Enter the monthly deduction";
  if (!Number.isInteger(Number(v.months)) || Number(v.months) < 1) return "Enter the number of months";
  if (!v.start_date) return "Select a start date";
  if (!v.form) return "Attach the check-off form";
  if (v.form.size > 5 * 1024 * 1024) return "The form must be 5 MB or smaller";
  return null;
}

export function checkoffFormData(v: CheckoffValues, employeeId?: number) {
  const data = new FormData();
  Object.entries(v).forEach(([key, value]) => value && data.append(key, value));
  if (employeeId) data.append("employee_id", String(employeeId));
  return data;
}

export function LoanSourceSwitch({ value, onChange }: { value: "employer" | "check_off"; onChange: (v: "employer" | "check_off") => void }) {
  return (
    <div className="grid grid-cols-2 gap-2">
      {(["employer", "check_off"] as const).map((s) => (
        <Button key={s} type="button" size="sm" variant={value === s ? "default" : "outline"} onClick={() => onChange(s)}>
          {s === "employer" ? "Employer loan" : "Check-off loan"}
        </Button>
      ))}
    </div>
  );
}

export function CheckoffFields({
  value,
  onChange,
  max,
}: {
  value: CheckoffValues;
  onChange: (v: CheckoffValues) => void;
  max?: number | null;
}) {
  const set = (patch: Partial<CheckoffValues>) => onChange({ ...value, ...patch });
  const field = (id: keyof CheckoffValues, label: string, input: React.ReactNode) => (
    <div className="space-y-1.5">
      <Label htmlFor={`co_${id}`}>{label}</Label>
      {input}
    </div>
  );
  const text = (id: "lender_name" | "loan_number" | "months" | "start_date", type = "text") => (
    <Input id={`co_${id}`} type={type} value={value[id]} onChange={(e) => set({ [id]: e.target.value })} />
  );

  return (
    <div className="grid grid-cols-2 gap-3">
      {field("lender_name", "Lender's name", text("lender_name"))}
      {field("loan_number", "Loan number", text("loan_number"))}
      {field("amount", "Loan amount", <AmountInput id="co_amount" min={1} value={value.amount} onChange={(e) => set({ amount: e.target.value })} />)}
      {field("monthly_deduction", "Monthly deduction", <AmountInput id="co_monthly_deduction" min={1} value={value.monthly_deduction} onChange={(e) => set({ monthly_deduction: e.target.value })} />)}
      {field("months", "Number of months", text("months", "number"))}
      {field("start_date", "First deduction date", text("start_date", "date"))}
      {max != null && <p className="col-span-2 text-xs text-muted-foreground">Maximum monthly deduction: {formatCurrency(max)}</p>}
      <div className="col-span-2 space-y-1.5">
        <Label htmlFor="co_form">Check-off form (PDF, JPG or PNG, up to 5 MB)</Label>
        <Input id="co_form" type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => set({ form: e.target.files?.[0] ?? null })} />
      </div>
    </div>
  );
}
