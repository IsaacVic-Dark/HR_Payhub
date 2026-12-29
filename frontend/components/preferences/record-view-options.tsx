"use client";

import { toast } from "sonner";
import { useRecordView, type RecordView } from "@/components/preferences/record-view-provider";

const OPTIONS: { value: RecordView; label: string; description: string }[] = [
  { value: "drawer", label: "Side drawer", description: "Records open in a panel over the list." },
  { value: "page", label: "Full page", description: "Records fill the page, beside the sidebar and below the top bar." },
];

export function RecordViewOptions() {
  const { recordView, setRecordView } = useRecordView();

  const choose = async (next: RecordView) => {
    try {
      await setRecordView(next);
      toast.success("Display preference saved");
    } catch {
      toast.error("Could not save your preference. Try again.");
    }
  };

  return (
    <fieldset className="space-y-2">
      <legend className="mb-2 text-sm font-medium">Open records as</legend>
      {OPTIONS.map((o) => (
        <label
          key={o.value}
          className="flex cursor-pointer items-start gap-3 rounded-md border p-3 has-checked:border-brand has-checked:bg-brand/5"
        >
          <input
            type="radio"
            name="record-view"
            value={o.value}
            checked={recordView === o.value}
            onChange={() => choose(o.value)}
            className="mt-1 accent-[var(--color-brand)]"
          />
          <span>
            <span className="block text-sm font-medium">{o.label}</span>
            <span className="block text-sm text-muted-foreground">{o.description}</span>
          </span>
        </label>
      ))}
      <p className="text-xs text-muted-foreground">Phones always use the drawer.</p>
    </fieldset>
  );
}
