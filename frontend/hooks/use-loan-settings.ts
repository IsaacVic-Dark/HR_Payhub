"use client";

import { useEffect, useState } from "react";
import { loanAPI, type LoanSettings } from "@/services/api/loan";
import { useAuth } from "@/lib/AuthContext";

const CHANGED = "loan-settings-changed";

/** Tell the sidebar and open pages to reload the settings. */
export const refreshLoanSettings = () => window.dispatchEvent(new Event(CHANGED));

/** null while loading or if the request fails. */
export function useLoanSettings(employeeId?: number): LoanSettings | null {
  const { user } = useAuth();
  const orgId = user?.organization_id;
  const [settings, setSettings] = useState<LoanSettings | null>(null);

  useEffect(() => {
    if (!orgId || user?.user_type === "super_admin") return;
    let stale = false;
    const load = () =>
      loanAPI.getLoanSettings(orgId, employeeId).then((res) => {
        if (!stale && res.success && res.data) setSettings(res.data as LoanSettings);
      });
    load();
    window.addEventListener(CHANGED, load);
    return () => {
      stale = true;
      window.removeEventListener(CHANGED, load);
    };
  }, [orgId, user?.user_type, employeeId]);

  return settings;
}
