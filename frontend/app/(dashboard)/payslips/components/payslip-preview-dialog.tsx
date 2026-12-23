"use client";

import { useEffect, useState } from "react";
import { Download, ExternalLink } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { payslipAPI, type PayslipType } from "@/services/api/payslip";

function saveFile(url: string, name: string) {
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
}

export async function downloadPayslip(organizationId: number, payslip: PayslipType) {
  const res = await payslipAPI.downloadPdf(organizationId, payslip.payslip_id);
  if (!res.success || !res.blob) {
    toast.error(res.error ?? "Could not download the payslip");
    return;
  }
  const url = URL.createObjectURL(res.blob);
  saveFile(url, `${payslip.payslip_number}.pdf`);
  setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

export function PayslipPreviewDialog({
  organizationId,
  payslip,
  onClose,
}: {
  organizationId?: number;
  payslip: PayslipType | null;
  onClose: () => void;
}) {
  const [url, setUrl] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const payslipId = payslip?.payslip_id;

  useEffect(() => {
    if (!organizationId || !payslipId) return;
    let cancelled = false;
    let objectUrl: string | null = null;
    setUrl(null);
    setError(null);
    payslipAPI.downloadPdf(organizationId, payslipId).then((res) => {
      if (cancelled) return;
      if (!res.success || !res.blob) {
        setError(res.error ?? "Could not load the payslip");
        return;
      }
      objectUrl = URL.createObjectURL(res.blob);
      setUrl(objectUrl);
    });
    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [organizationId, payslipId]);

  return (
    <Dialog open={!!payslip} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="">
        <DialogHeader>
          <DialogTitle>{payslip?.payslip_number}</DialogTitle>
        </DialogHeader>

        <div className="flex-1 overflow-hidden rounded-md border bg-gray-50">
          {url ? (
            <iframe src={`${url}#view=FitH`} title="Payslip preview" className="h-full w-full" />
          ) : (
            <p className="p-6 text-sm text-muted-foreground">{error ?? "Loading payslip…"}</p>
          )}
        </div>

        {url && payslip && (
          <div className="flex justify-end gap-2">
            {/* Some mobile browsers cannot show a PDF inside a frame */}
            <Button variant="outline" asChild>
              <a href={url} target="_blank" rel="noreferrer">
                <ExternalLink className="h-4 w-4" /> Open in new tab
              </a>
            </Button>
            <Button onClick={() => saveFile(url, `${payslip.payslip_number}.pdf`)}>
              <Download className="h-4 w-4" /> Download
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}