"use client";

import { Fragment, useEffect, useState } from "react";
import { ChevronDown, ChevronRight, Download, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { p9FormAPI, type P9Document } from "@/services/api/p9forms";
import { formatNumber, getOrgCurrency } from "@/utils/currency";

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  organizationId?: number;
  employeeId?: number;
  year?: number;
}

export function P9PreviewModal({ open, onOpenChange, organizationId, employeeId, year }: Props) {
  const [doc, setDoc] = useState<P9Document | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState<number | undefined>();
  const [openMonth, setOpenMonth] = useState<number | null>(null);
  const [downloading, setDownloading] = useState(false);

  useEffect(() => {
    setVersion(undefined);
    setOpenMonth(null);
  }, [employeeId, year, open]);

  useEffect(() => {
    if (!open || !organizationId || !employeeId || !year) return;
    let stale = false;
    setDoc(null);
    setError(null);
    p9FormAPI.previewP9(organizationId, employeeId, year, version).then((res) => {
      if (stale) return;
      if (res.success && res.data) setDoc(res.data);
      else setError(res.error || "Could not load this P9");
    });
    return () => { stale = true; };
  }, [open, organizationId, employeeId, year, version]);

  const download = async () => {
    if (!organizationId || !employeeId || !year) return;
    setDownloading(true);
    const ok = await p9FormAPI.downloadP9Pdf(organizationId, employeeId, year, version);
    if (!ok) toast.error("Could not download the PDF");
    setDownloading(false);
  };

  const card = doc?.card;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="flex h-[90vh] w-[96vw] max-w-[96vw] flex-col gap-3 sm:max-w-6xl">
        <DialogHeader>
          <DialogTitle>
            {card ? `P9 ${card.year}: ${card.employee.other_names} ${card.employee.main_name}` : "P9 preview"}
          </DialogTitle>
        </DialogHeader>

        {error && <p className="text-sm text-red-600">{error}</p>}
        {!doc && !error && <Loader2 className="mx-auto mt-10 h-6 w-6 animate-spin" />}

        {doc && card && (
          <Tabs defaultValue="card" className="flex min-h-0 flex-1 flex-col">
            <div className="flex flex-wrap items-center gap-3">
              <TabsList>
                <TabsTrigger value="card">KRA card</TabsTrigger>
                <TabsTrigger value="months">By month</TabsTrigger>
              </TabsList>
              <span className="text-sm text-muted-foreground">
                {doc.is_saved ? `Saved, ${doc.p9_form?.status}` : "Not generated yet"}
              </span>
              {doc.versions.length > 0 && (
                <select
                  aria-label="P9 version"
                  className="rounded-md border bg-background px-2 py-1 text-sm"
                  value={version ?? ""}
                  onChange={(e) => setVersion(e.target.value ? Number(e.target.value) : undefined)}
                >
                  <option value="">Current version</option>
                  {doc.versions.map((v) => (
                    <option key={v.version} value={v.version}>Version {v.version} ({v.status})</option>
                  ))}
                </select>
              )}
              <Button size="sm" className="ml-auto" onClick={download} disabled={downloading || !card.has_data}>
                <Download className="mr-2 h-4 w-4" />
                {downloading ? "Preparing…" : "Download PDF"}
              </Button>
            </div>

            {card.warnings.map((w) => <p key={w} className="text-sm text-amber-700">{w}</p>)}

            <TabsContent value="card" className="min-h-0 flex-1 overflow-x-auto">
              <iframe title="P9 tax deduction card" sandbox="" srcDoc={doc.html}
                className="h-full w-full min-w-[960px] rounded-md border bg-white" />
            </TabsContent>

            <TabsContent value="months" className="min-h-0 flex-1 overflow-auto">
              <table className="w-full text-sm tabular-nums">
                <thead className="sticky top-0 bg-background">
                  <tr className="border-b text-right">
                    <th className="p-2 text-left">Month ({getOrgCurrency()})</th>
                    <th className="p-2">Gross pay</th>
                    <th className="p-2">Chargeable pay</th>
                    <th className="p-2">PAYE</th>
                  </tr>
                </thead>
                <tbody>
                  {card.months.map((m) => (
                    <Fragment key={m.month}>
                      <tr className="border-b text-right">
                        <td className="p-2 text-left">
                          <button
                            type="button"
                            className="flex items-center gap-1 disabled:opacity-50"
                            disabled={!m.payruns.length}
                            aria-expanded={openMonth === m.month}
                            onClick={() => setOpenMonth(openMonth === m.month ? null : m.month)}
                          >
                            {openMonth === m.month ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                            {m.month_name}
                            {m.payruns.length > 1 && ` (${m.payruns.length} payruns)`}
                          </button>
                        </td>
                        <td className="p-2">{formatNumber(m.d)}</td>
                        <td className="p-2">{formatNumber(m.k)}</td>
                        <td className="p-2">{formatNumber(m.o)}</td>
                      </tr>
                      {openMonth === m.month && m.payruns.map((p) => (
                        <tr key={p.payrun_id} className="border-b bg-muted/40 text-right">
                          <td className="p-2 pl-7 text-left">
                            {p.name}{p.type === "off_cycle" && " (adjustment)"}
                            <span className="block text-xs text-muted-foreground">
                              Paid {p.paid_on}. NSSF {formatNumber(p.nssf)}, SHIF {formatNumber(p.shif)}, housing levy {formatNumber(p.housing_levy)}
                            </span>
                          </td>
                          <td className="p-2">{formatNumber(p.gross)}</td>
                          <td className="p-2">{formatNumber(p.taxable)}</td>
                          <td className="p-2">{formatNumber(p.paye)}</td>
                        </tr>
                      ))}
                    </Fragment>
                  ))}
                </tbody>
              </table>
            </TabsContent>
          </Tabs>
        )}
      </DialogContent>
    </Dialog>
  );
}
