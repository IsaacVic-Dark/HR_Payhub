"use client"

import * as React from "react"
import { CalendarIcon } from "lucide-react"

import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import { Calendar } from "@/components/ui/calendar"
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover"

// "YYYY-MM-DD" <-> Date in *local* time, so the picked day never shifts by a
// timezone offset (new Date("2026-12-01") is UTC midnight and can show Nov 30).
function parseYmd(value?: string): Date | undefined {
  if (!value) return undefined
  const [y, m, d] = value.slice(0, 10).split("-").map(Number)
  if (!y || !m || !d) return undefined
  return new Date(y, m - 1, d)
}

function toYmd(date: Date): string {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, "0")
  const d = String(date.getDate()).padStart(2, "0")
  return `${y}-${m}-${d}`
}

interface DateFieldProps {
  /** ISO date string, "YYYY-MM-DD". */
  value: string
  onChange: (value: string) => void
  placeholder?: string
  disabled?: boolean
  className?: string
  /** Earliest / latest year offered in the year dropdown. */
  fromYear?: number
  toYear?: number
}

/**
 * Date input built on Popover + Calendar instead of <input type="date">.
 *
 * The native picker does not open reliably inside a vaul Drawer (vaul captures
 * the pointer on pointerdown), so this stops pointerdown from reaching the
 * drawer. Works the same inside dialogs and plain pages.
 */
export function DateField({
  value,
  onChange,
  placeholder = "Pick a date",
  disabled,
  className,
  fromYear = 1960,
  toYear = new Date().getFullYear() + 10,
}: DateFieldProps) {
  const [open, setOpen] = React.useState(false)
  const selected = parseYmd(value)

  return (
    <div onPointerDown={(e) => e.stopPropagation()} data-vaul-no-drag>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <Button
            type="button"
            variant="outline"
            disabled={disabled}
            className={cn(
              "w-full justify-between font-normal",
              !selected && "text-muted-foreground",
              className
            )}
          >
            {selected
              ? selected.toLocaleDateString("en-GB", {
                  day: "2-digit",
                  month: "short",
                  year: "numeric",
                })
              : placeholder}
            <CalendarIcon className="h-4 w-4 opacity-60" />
          </Button>
        </PopoverTrigger>
        <PopoverContent
          className="w-auto overflow-hidden p-0"
          align="start"
          data-vaul-no-drag
        >
          <Calendar
            mode="single"
            selected={selected}
            defaultMonth={selected}
            captionLayout="dropdown"
            startMonth={new Date(fromYear, 0)}
            endMonth={new Date(toYear, 11)}
            onSelect={(date) => {
              if (date) onChange(toYmd(date))
              setOpen(false)
            }}
          />
        </PopoverContent>
      </Popover>
    </div>
  )
}
