"use client";

import React, { ReactNode, useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import {
  Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from "@/components/ui/dialog";

export type RowId = string | number;

export interface BulkAction<T> {
  label: string;
  destructive?: boolean;
  /** Ask for one reason and pass it to every row. */
  needsReason?: boolean;
  /** Rows for which this returns false are skipped and reported. */
  when?: (row: T) => boolean;
  skipMessage?: string;
  /** Runs once per selected row, after a confirmation. */
  run?: (row: T, reason: string) => unknown | Promise<unknown>;
  /** Runs once with all selected rows, no confirmation (exports). */
  runAll?: (rows: T[]) => void;
}

export interface Selection<T> {
  getId: (row: T) => RowId;
  getLabel?: (row: T) => ReactNode;
  actions: BulkAction<T>[];
  /** Change this when filters or search change, to clear the selection. */
  resetKey?: string;
  /** Loads every matching row, for "Select all N results". */
  fetchAll?: () => Promise<T[]>;
  /** Called after an action so the table can reload. */
  onDone?: () => void;
}

/** Walks every page of a paginated endpoint. */
export async function fetchAllPages(load: (page: number) => Promise<any>): Promise<any[]> {
  const rows: any[] = [];
  let last = 1;
  for (let page = 1; page <= last; page++) {
    const res = await load(page);
    if (!res?.success) throw new Error(res?.message || "Could not load all results");
    const list = Array.isArray(res.data) ? res.data : Object.values(res.data ?? {}).find(Array.isArray);
    rows.push(...((list as any[]) ?? []));
    const meta = res.metadata?.pagination ?? res.data?.pagination;
    last = meta?.total_pages ?? meta?.last_page ?? 1;
  }
  return rows;
}

export function exportCsv(filename: string, rows: object[]) {
  const flat = rows.map((row) => {
    const out: Record<string, unknown> = {};
    Object.entries(row).forEach(([key, value]) => {
      if (value && typeof value === "object") {
        Object.entries(value).forEach(([k, v]) => {
          if (!v || typeof v !== "object") out[`${key}_${k}`] = v;
        });
      } else out[key] = value;
    });
    return out;
  });
  const headers = Array.from(new Set(flat.flatMap((r) => Object.keys(r))));
  const cell = (v: unknown) => {
    let s = v === null || v === undefined ? "" : String(v);
    if (/^[=+@]|^-(?!\d)/.test(s)) s = `'${s}`; // stops spreadsheet formula injection
    return `"${s.replace(/"/g, '""')}"`;
  };
  const csv = [headers.map(cell).join(","), ...flat.map((r) => headers.map((h) => cell(r[h])).join(","))].join("\n");
  const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
  const a = document.createElement("a");
  a.href = url;
  a.download = `${filename}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

export function saveBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}

const defaultLabel = (r: any) => r?.employee?.full_name ?? r?.employee_name ?? r?.name ?? r?.title;

export function useSelection<T>(data: T[], selection?: Selection<T>) {
  const [selected, setSelected] = useState<Map<RowId, T>>(new Map());
  const resetKey = selection?.resetKey;
  useEffect(() => setSelected(new Map()), [resetKey]);

  const getId = selection?.getId;
  const onPage = getId ? data.filter((r) => selected.has(getId(r))).length : 0;

  const set = (rows: T[], checked: boolean) =>
    setSelected((prev) => {
      const next = new Map(prev);
      rows.forEach((r) => (checked ? next.set(getId!(r), r) : next.delete(getId!(r))));
      return next;
    });

  return {
    rows: Array.from(selected.values()),
    has: (row: T) => !!getId && selected.has(getId(row)),
    toggle: (row: T, checked: boolean) => set([row], checked),
    togglePage: (checked: boolean) => set(data, checked),
    pageState: (onPage === 0 ? false : onPage === data.length ? true : "indeterminate") as boolean | "indeterminate",
    replace: (rows: T[]) => setSelected(new Map(rows.map((r) => [getId!(r), r]))),
    clear: () => setSelected(new Map()),
  };
}

interface BarProps<T> {
  selection: Selection<T>;
  state: ReturnType<typeof useSelection<T>>;
  total: number;
}

export function BulkBar<T>({ selection, state, total }: BarProps<T>) {
  const [pending, setPending] = useState<BulkAction<T> | null>(null);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [selectingAll, setSelectingAll] = useState(false);
  const [failures, setFailures] = useState<{ label: ReactNode; message: string }[]>([]);
  const count = state.rows.length;

  const selectAll = async () => {
    setSelectingAll(true);
    try {
      state.replace(await selection.fetchAll!());
    } catch (e: any) {
      toast.error(e?.message || "Could not select all results");
    } finally {
      setSelectingAll(false);
    }
  };

  const execute = async () => {
    const action = pending!;
    const failed: { label: ReactNode; message: string }[] = [];
    let done = 0;
    setBusy(true);
    // One at a time, so server-side balances and limits are checked in order.
    for (const row of state.rows) {
      const label = selection.getLabel?.(row) ?? defaultLabel(row) ?? `#${selection.getId(row)}`;
      if (action.when && !action.when(row)) {
        failed.push({ label, message: action.skipMessage ?? "Not allowed in its current status" });
        continue;
      }
      try {
        const res: any = await action.run!(row, reason.trim());
        if (res === false || res?.success === false) {
          failed.push({ label, message: res?.message || res?.error || "The request failed" });
        } else done++;
      } catch (e: any) {
        failed.push({ label, message: e?.message || "The request failed" });
      }
    }
    setBusy(false);
    setPending(null);
    state.clear();
    if (done) toast.success(`${action.label}: ${done} done`);
    setFailures(failed);
    selection.onDone?.();
  };

  return (
    <>
      {count > 0 && (
        <div className="mb-3 flex flex-wrap items-center gap-2 rounded-md border bg-muted/50 px-3 py-2 text-xs">
          <span className="font-medium">{count} selected</span>
          {selection.fetchAll && count < total && (
            <button type="button" className="text-blue-600 underline" disabled={selectingAll} onClick={selectAll}>
              {selectingAll ? "Selecting…" : `Select all ${total} results`}
            </button>
          )}
          <button type="button" className="text-muted-foreground underline" onClick={state.clear}>Clear</button>
          <div className="ml-auto flex flex-wrap gap-2">
            {selection.actions.map((action) => (
              <Button
                key={action.label}
                size="sm"
                variant={action.destructive ? "destructive" : "outline"}
                onClick={() => {
                  if (action.runAll) return action.runAll(state.rows);
                  setReason("");
                  setPending(action);
                }}
              >
                {action.label}
              </Button>
            ))}
          </div>
        </div>
      )}

      <Dialog open={!!pending} onOpenChange={(open) => !open && !busy && setPending(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{pending?.label}: {count} selected</DialogTitle>
            <DialogDescription>
              {pending?.destructive ? "This may not be reversible." : "This applies to every selected record."}
            </DialogDescription>
          </DialogHeader>
          {pending?.needsReason && (
            <Textarea value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Reason (applies to all)" />
          )}
          <DialogFooter>
            <Button variant="outline" disabled={busy} onClick={() => setPending(null)}>Back</Button>
            <Button
              variant={pending?.destructive ? "destructive" : "default"}
              disabled={busy || (!!pending?.needsReason && !reason.trim())}
              onClick={execute}
            >
              {busy ? "Working…" : "Confirm"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={failures.length > 0} onOpenChange={(open) => !open && setFailures([])}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{failures.length} not processed</DialogTitle>
            <DialogDescription>The reason for each one is listed below.</DialogDescription>
          </DialogHeader>
          <ul className="max-h-72 space-y-2 overflow-y-auto text-sm">
            {failures.map((f, i) => (
              <li key={i}><span className="font-medium">{f.label}</span>: {f.message}</li>
            ))}
          </ul>
        </DialogContent>
      </Dialog>
    </>
  );
}
