"use client";

import { useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { loanAPI } from "@/services/api/loan";
import { refreshLoanSettings, useLoanSettings } from "@/hooks/use-loan-settings";
import { useAuth } from "@/lib/AuthContext";

export function LoanSettingsCard() {
  const { user } = useAuth();
  const settings = useLoanSettings();
  const [enabled, setEnabled] = useState(true);
  const [percent, setPercent] = useState("50");
  const [saving, setSaving] = useState(false);
  const isAdmin = user?.user_type === "admin";

  useEffect(() => {
    if (!settings) return;
    setEnabled(settings.enabled);
    setPercent(String(settings.max_percent));
  }, [settings]);

  const value = Number(percent);
  const valid = value >= 1 && value <= 50;

  const save = async () => {
    if (!user?.organization_id) return;
    setSaving(true);
    const res = await loanAPI.updateLoanSettings(user.organization_id, { enabled, max_percent: value });
    setSaving(false);
    if (!res.success) {
      toast.error(res.error ?? "Could not save loan settings");
      return;
    }
    toast.success("Loan settings saved");
    refreshLoanSettings();
  };

  return (
    <div className="mx-6 mt-6 max-w-4xl space-y-4 rounded-lg border p-4">
      <div className="flex items-center justify-between gap-4">
        <div>
          <Label htmlFor="loans-enabled">Offer employee loans</Label>
          <p className="text-sm text-muted-foreground">
            When off, nobody can apply or create a loan. Running loans are still recovered through payroll.
          </p>
        </div>
        <Switch id="loans-enabled" checked={enabled} onCheckedChange={setEnabled} disabled={!isAdmin || !settings} />
      </div>

      <div className="space-y-1.5">
        <Label htmlFor="loan-threshold">Maximum loan deduction (% of pay after other deductions)</Label>
        <Input id="loan-threshold" type="number" min={1} max={50} step="0.5" className="w-32"
          value={percent} onChange={(e) => setPercent(e.target.value)} disabled={!isAdmin || !settings} />
        <p className={`text-sm ${valid ? "text-muted-foreground" : "text-red-600"}`}>
          Between 1 and 50. The Employment Act allows no more than 50. A change applies to new loans only.
        </p>
      </div>

      {isAdmin && (
        <Button size="sm" onClick={save} disabled={!settings || !valid || saving}>
          {saving ? "Saving…" : "Save loan settings"}
        </Button>
      )}
    </div>
  );
}
