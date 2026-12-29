"use client";

import * as React from "react";
import { useAuth } from "@/lib/AuthContext";
import { authAPI } from "@/services/api/auth";

/** How records open: in the side drawer, or as a page inside the dashboard. */
export type RecordView = "drawer" | "page";

const RecordViewContext = React.createContext<{
  recordView: RecordView;
  /** Saves to the database. Rejects (and rolls back) if the save fails. */
  setRecordView: (next: RecordView) => Promise<void>;
}>({ recordView: "drawer", setRecordView: async () => {} });

export const useRecordView = () => React.useContext(RecordViewContext);

const cacheKey = (userId: number | string) => `payhub:record-view:${userId}`;

function readCache(key: string): RecordView | null {
  try {
    const v = localStorage.getItem(key);
    return v === "page" || v === "drawer" ? v : null;
  } catch {
    return null;
  }
}

function writeCache(key: string, value: RecordView) {
  try {
    localStorage.setItem(key, value);
  } catch {
    /* storage unavailable: the database still holds the value */
  }
}

export function RecordViewProvider({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  const userId = user?.id;
  const [recordView, setState] = React.useState<RecordView>("drawer");

  React.useEffect(() => {
    if (!userId) {
      setState("drawer");
      return;
    }
    const key = cacheKey(userId);
    setState(readCache(key) ?? "drawer");

    let cancelled = false;
    authAPI
      .get("/auth/preferences")
      .then((res) => {
        const v = res.data?.data?.record_view;
        if (cancelled || (v !== "page" && v !== "drawer")) return;
        setState(v);
        writeCache(key, v);
      })
      .catch(() => {
        /* keep the cached value */
      });
    return () => {
      cancelled = true;
    };
  }, [userId]);

  const setRecordView = React.useCallback(
    async (next: RecordView) => {
      if (!userId) return;
      const previous = recordView;
      setState(next);
      try {
        await authAPI.put("/auth/preferences", { record_view: next });
        writeCache(cacheKey(userId), next);
      } catch (error) {
        setState(previous);
        throw error;
      }
    },
    [userId, recordView],
  );

  const value = React.useMemo(() => ({ recordView, setRecordView }), [recordView, setRecordView]);
  return <RecordViewContext.Provider value={value}>{children}</RecordViewContext.Provider>;
}
