import React from "react";
import {
  Activity, Banknote, Building2, CalendarDays, CircleCheck, CircleX, Clock,
  FileText, Send, TrendingUp, Users, Wallet, type LucideIcon,
} from "lucide-react";
import { Card } from "@/components/ui/card";

// First match wins. Pass `icon` to a card to override.
const ICONS: [RegExp, LucideIcon][] = [
  [/reject|absent|inactive|fail|cancel/i, CircleX],
  [/pending|await|late|overtime|hour/i, Clock],
  [/leave|sick|casual|annual|maternity|paternity|holiday|month|period/i, CalendarDays],
  [/sent|send/i, Send],
  [/approved|active|present|paid|acknowledged|complete|finali/i, CircleCheck],
  [/salary|gross|net|amount|loan|advance|repaid|recover|cost|tax|total pay/i, Banknote],
  [/balance|outstanding|disburs/i, Wallet],
  [/employee|user|staff|admin/i, Users],
  [/department|organi/i, Building2],
  [/payslip|p9|form|payrun|payroll|request|claim/i, FileText],
  [/rate|average/i, TrendingUp],
];

/** "KES 12,450,000.00" → "KES 12.45M". Anything else is returned unchanged. */
export function shortenMoney(value: React.ReactNode): React.ReactNode {
  if (typeof value !== "string") return value;
  return value.replace(/\b([A-Z]{3}) (-?\d{1,3}(?:,\d{3}){2,}(?:\.\d+)?)/g, (_, code, num) => {
    const short = new Intl.NumberFormat("en-US", { notation: "compact", maximumFractionDigits: 2 })
      .format(Number(num.replace(/,/g, "")));
    return `${code} ${short}`;
  });
}

const fullText = (v: React.ReactNode) => (typeof v === "string" || typeof v === "number" ? String(v) : undefined);

export interface StatCardProps {
  title: string;
  value: React.ReactNode;
  footerTitle: React.ReactNode;
  footerDescription: React.ReactNode;
  icon?: React.ElementType;
  iconText?: string | number;
}

export function StatCard({ title, value, footerTitle, footerDescription, icon, iconText }: StatCardProps) {
  const Icon = icon ?? ICONS.find(([re]) => re.test(title))?.[1] ?? Activity;

  return (
    <Card className="h-full min-w-0 gap-2 overflow-hidden px-4">
      <div className="flex min-w-0 items-center justify-between gap-2">
        <h3 className="min-w-0 truncate text-sm font-semibold" title={title}>{title}</h3>
        <div className="flex min-w-0 max-w-[60%] items-center gap-1.5 text-muted-foreground">
          {iconText !== undefined && iconText !== "" && (
            <span className="truncate text-xs" title={fullText(iconText)}>{shortenMoney(iconText)}</span>
          )}
          <Icon className="size-4 shrink-0" aria-hidden />
        </div>
      </div>

      <div className="flex min-w-0 flex-1 items-center py-1">
        <p className="w-full truncate text-2xl font-bold tabular-nums" title={fullText(value)}>
          {shortenMoney(value)}
        </p>
      </div>

      <div className="min-w-0">
        <p className="truncate text-sm font-bold" title={fullText(footerTitle)}>{shortenMoney(footerTitle)}</p>
        <p className="truncate text-xs text-muted-foreground" title={fullText(footerDescription)}>
          {shortenMoney(footerDescription)}
        </p>
      </div>
    </Card>
  );
}
