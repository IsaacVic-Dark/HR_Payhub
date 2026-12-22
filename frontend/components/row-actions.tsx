"use client"

import * as React from "react"
import {
  Banknote,
  Check,
  CircleDot,
  Flag,
  MoreVertical,
  Paperclip,
  Scale,
  Trash2,
  Undo2,
  Wallet,
  X,
  type LucideIcon,
} from "lucide-react"

import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/ui/tooltip"

export interface RowAction {
  key: string
  label: string
  icon: LucideIcon
  onClick: () => void
  /** "destructive" renders red (delete, reject, cancel...). */
  variant?: "default" | "destructive"
  /** Hide the action entirely (permissions, status rules). */
  hidden?: boolean
  disabled?: boolean
  /** Draw a divider above this item in the dropdown. */
  separatorBefore?: boolean
}

/**
 * The Actions cell for a table row.
 *  - 3 or more visible actions: a vertical-dots (⋮) button opening a dropdown
 *    menu where every item shows its icon AND its text.
 *  - 2 or fewer: icon-only buttons; the text appears in a tooltip on hover.
 *
 * Clicks never bubble up, so they don't also trigger the row's onRowClick.
 */
export function RowActions({
  actions,
  className,
  layout = "auto",
}: {
  actions: RowAction[]
  className?: string
  /**
   * "auto"  – decide per row: <= 2 visible actions => icons, otherwise the ⋮ menu.
   * "menu"  – always the ⋮ menu. Use for modules that can have 3+ actions in
   *           total, so every row in the column looks the same even when a
   *           particular row currently has only one action available.
   * "icons" – always icon buttons with hover text.
   */
  layout?: "auto" | "menu" | "icons"
}) {
  const visible = actions.filter((a) => !a.hidden)
  if (visible.length === 0) return null

  const asIcons =
    layout === "icons" || (layout === "auto" && visible.length <= 2)

  if (asIcons) {
    return (
      <div
        className={cn("flex items-center gap-1", className)}
        onClick={(e) => e.stopPropagation()}
      >
        {visible.map((a) => (
          <Tooltip key={a.key}>
            <TooltipTrigger asChild>
              <Button
                type="button"
                size="sm"
                variant="ghost"
                aria-label={a.label}
                disabled={a.disabled}
                onClick={(e) => {
                  e.stopPropagation()
                  a.onClick()
                }}
                className={cn(
                  "h-8 w-8 p-0",
                  a.variant === "destructive" &&
                    "text-red-600 hover:bg-red-50 hover:text-red-700"
                )}
              >
                <a.icon className="h-4 w-4" />
              </Button>
            </TooltipTrigger>
            <TooltipContent>{a.label}</TooltipContent>
          </Tooltip>
        ))}
      </div>
    )
  }

  return (
    <div className={className} onClick={(e) => e.stopPropagation()}>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            type="button"
            size="sm"
            variant="ghost"
            aria-label="Open actions menu"
            className="h-8 w-8 p-0"
            onClick={(e) => e.stopPropagation()}
          >
            <MoreVertical className="h-4 w-4" />
          </Button>
        </DropdownMenuTrigger>
        {/* React events bubble through portals, so stop them here as well. */}
        <DropdownMenuContent
          align="end"
          onClick={(e) => e.stopPropagation()}
        >
          {visible.map((a) => (
            <React.Fragment key={a.key}>
              {a.separatorBefore && <DropdownMenuSeparator />}
              <DropdownMenuItem
                disabled={a.disabled}
                onSelect={() => a.onClick()}
                className={cn(
                  "cursor-pointer gap-2",
                  a.variant === "destructive" &&
                    "text-red-600 focus:bg-red-50 focus:text-red-700"
                )}
              >
                <a.icon
                  className={cn(
                    "h-4 w-4",
                    a.variant === "destructive" && "text-red-600"
                  )}
                />
                {a.label}
              </DropdownMenuItem>
            </React.Fragment>
          ))}
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  )
}

// ── Helpers for workflow-style modules (loans, advances, leaves, ...) ────────
// Their actions come from the API as strings such as "manager_approve",
// "reject", "disburse". These map a name to a sensible icon / colour.

export function actionIconFor(action: string): LucideIcon {
  const a = action.toLowerCase()
  if (a.includes("delete")) return Trash2
  if (a.includes("reject") || a.includes("decline") || a.includes("cancel"))
    return X
  if (a.includes("approve") || a.includes("accept") || a.includes("confirm"))
    return Check
  if (a.includes("disburse") || a.includes("pay")) return Banknote
  if (a.includes("repay")) return Wallet
  if (a.includes("reverse") || a.includes("revert") || a.includes("undo"))
    return Undo2
  if (a.includes("attach")) return Paperclip
  if (a.includes("appeal")) return Scale
  if (a.includes("flag")) return Flag
  return CircleDot
}

export function isDestructiveAction(action: string): boolean {
  const a = action.toLowerCase()
  return (
    a.includes("delete") ||
    a.includes("reject") ||
    a.includes("decline") ||
    a.includes("cancel")
  )
}
