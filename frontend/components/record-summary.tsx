import { AlertCircle, Check, Info } from "lucide-react";
import { cn } from "@/lib/utils";

/** What the full-page view shows above a record's sections. */
export type RecordSummary = {
  title: React.ReactNode;
  code?: React.ReactNode;
  status?: string | null;
  steps?: { labels: string[]; current: number; failed?: boolean };
  note?: React.ReactNode;
  alert?: React.ReactNode;
  stats?: { label: string; value: React.ReactNode }[];
};

const TONES = {
  success: "border-emerald-200 bg-emerald-50 text-emerald-700",
  warning: "border-amber-200 bg-amber-50 text-amber-700",
  danger: "border-red-200 bg-red-50 text-red-700",
  neutral: "border-slate-200 bg-slate-50 text-slate-600",
};

function toneOf(status: string): keyof typeof TONES {
  const s = status.toLowerCase();
  if (/reject|fail|terminat|cancel/.test(s)) return "danger";
  if (/pending|draft|review|probation|leave|suspend|scheduled|_approved|managerapproved|hrapproved|financeapproved/.test(s)) return "warning";
  if (/^active|approved|paid|finalized|completed|sent|acknowledged|disbursed|generated/.test(s)) return "success";
  return "neutral";
}

const label = (s: string) => {
  const t = s.replace(/_/g, " ").toLowerCase();
  return t.charAt(0).toUpperCase() + t.slice(1);
};

export function StatusPill({ status }: { status: string }) {
  return (
    <span className={cn("inline-flex items-center gap-1.5 rounded-full border px-3 py-0.5 text-sm", TONES[toneOf(status)])}>
      <span className="size-1.5 rounded-full bg-current" />
      {label(status)}
    </span>
  );
}

/**
 * Progress through an ordered workflow. `stages` lists the statuses that count
 * as each step. Returns undefined for a status outside the workflow.
 */
export function stepsFor(status: string | null | undefined, stages: [string, ...string[]][]) {
  const s = (status ?? "").toLowerCase();
  const labels = stages.map(([name]) => name);
  if (s.includes("reject") || s === "cancelled") return { labels, current: Math.min(1, labels.length - 1), failed: true };
  const current = stages.findIndex(([, ...statuses]) => statuses.includes(s));
  return current < 0 ? undefined : { labels, current };
}

export function RecordProgress({ steps, note }: Pick<RecordSummary, "steps" | "note">) {
  if (!steps) return null;
  const last = steps.labels.length - 1;
  return (
    <div className="rounded-xl border bg-white px-5 py-4">
      <ol className="flex gap-1.5">
        {steps.labels.map((name, i) => {
          const failed = steps.failed && i === steps.current;
          // Reaching the last step means the whole workflow is done.
          const done = i < steps.current || (!steps.failed && steps.current === last);
          const current = i === steps.current && !done;
          return (
            <li key={name} className="min-w-0 flex-1" aria-current={i === steps.current ? "step" : undefined}>
              <div className={cn("h-1.5 rounded-full", done ? "bg-emerald-300" : failed ? "bg-red-500" : current ? "bg-amber-500" : "bg-slate-100")} />
              <p className={cn("mt-2 flex items-center gap-1 truncate text-xs uppercase", current ? "font-medium text-foreground" : "text-muted-foreground")}>
                {done && <Check className="size-3.5 shrink-0" />}
                {failed ? "Stopped" : name}
              </p>
            </li>
          );
        })}
      </ol>
      {note && (
        <p className="mt-3 flex items-start gap-2 text-sm">
          <Info className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
          <span>{note}</span>
        </p>
      )}
    </div>
  );
}

/** Alert and headline figures, at the top of the content panel. */
export function RecordHighlights({ alert, stats }: Pick<RecordSummary, "alert" | "stats">) {
  if (!alert && !stats?.length) return null;
  return (
    <div data-drawer-highlights>
      {alert && (
        <p className="flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-900">
          <AlertCircle className="size-5 shrink-0 text-red-600" />
          <span>{alert}</span>
        </p>
      )}
      {!!stats?.length && (
        <dl className="grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(13rem,1fr))]">
          {stats.map((s) => (
            <div key={s.label} className="rounded-xl border bg-white px-5 py-4">
              <dt className="text-xs uppercase text-muted-foreground">{s.label}</dt>
              <dd className="mt-1.5 text-xl font-semibold">{s.value}</dd>
            </div>
          ))}
        </dl>
      )}
    </div>
  );
}
