"use client"

import * as React from "react"
import { createPortal } from "react-dom"
import { Drawer as DrawerPrimitive } from "vaul"
import { ArrowLeft, Maximize2, Minimize2, MoreVertical, X } from "lucide-react"

import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import { useDrawerPageHost } from "@/components/drawer-page"
import { useRecordView, type RecordView } from "@/components/preferences/record-view-provider"
import {
  RecordHighlights,
  RecordProgress,
  StatusPill,
  type RecordSummary,
} from "@/components/record-summary"
import { useIsMobile } from "@/hooks/use-mobile"
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/ui/tooltip"

type DrawerState = {
  open: boolean
  /** True when this record is shown as a page instead of a side panel. */
  expanded: boolean
  /** True when a page is available (dashboard layout, not on a phone). */
  canExpand: boolean
  /** True when another full-page record sits underneath this one. */
  nested: boolean
  toggle: () => void
  close: () => void
}

const DrawerStateContext = React.createContext<DrawerState | null>(null)

// Header elements that DrawerFooter renders into in full-page view.
const DrawerPageHeaderContext = React.createContext<{
  menu: HTMLElement | null
  inline: HTMLElement | null
  setMenu: (el: HTMLElement | null) => void
  setInline: (el: HTMLElement | null) => void
  hasActions: boolean
  setHasActions: (v: boolean) => void
} | null>(null)

function useDrawerExpand() {
  return React.useContext(DrawerStateContext)
}

function Drawer({
  open: openProp,
  defaultOpen,
  onOpenChange,
  children,
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Root>) {
  const [ownOpen, setOwnOpen] = React.useState(defaultOpen ?? false)
  const open = openProp ?? ownOpen
  const { recordView } = useRecordView()
  const host = useDrawerPageHost()
  const isMobile = useIsMobile()
  // The icon in the header overrides the saved preference until the record closes.
  const [override, setOverride] = React.useState<RecordView | null>(null)

  React.useEffect(() => {
    if (!open) setOverride(null)
  }, [open])

  const canExpand = !!host && !isMobile
  // A drawer opened from another follows it, so a page never sits behind a modal.
  const parent = useDrawerExpand()
  const inherited = parent ? (parent.expanded ? "page" : "drawer") : recordView
  const expanded = canExpand && (override ?? inherited) === "page"

  const change = React.useCallback(
    (next: boolean) => {
      setOwnOpen(next)
      onOpenChange?.(next)
    },
    [onOpenChange]
  )

  const id = React.useId()
  const register = host?.register
  React.useLayoutEffect(() => {
    if (open && expanded && register) return register(id)
  }, [open, expanded, register, id])

  const nested = !!host && host.stack.indexOf(id) > 0

  const state = React.useMemo<DrawerState>(
    () => ({
      open,
      expanded,
      canExpand,
      nested,
      toggle: () => setOverride(expanded ? "drawer" : "page"),
      close: () => change(false),
    }),
    [open, expanded, canExpand, nested, change]
  )

  return (
    <DrawerStateContext.Provider value={state}>
      <DrawerPageIdContext.Provider value={id}>
        <DrawerPrimitive.Root
          data-slot="drawer"
          {...(props as any)}
          open={open}
          onOpenChange={change}
          // A page must leave the sidebar and top bar usable.
          modal={!expanded}
        >
          {children}
        </DrawerPrimitive.Root>
      </DrawerPageIdContext.Provider>
    </DrawerStateContext.Provider>
  )
}

const DrawerPageIdContext = React.createContext("")

function DrawerTrigger({
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Trigger>) {
  return <DrawerPrimitive.Trigger data-slot="drawer-trigger" {...props} />
}

function DrawerPortal({
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Portal>) {
  return <DrawerPrimitive.Portal data-slot="drawer-portal" {...props} />
}

function DrawerClose({
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Close>) {
  return <DrawerPrimitive.Close data-slot="drawer-close" {...props} />
}

function DrawerOverlay({
  className,
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Overlay>) {
  return (
    <DrawerPrimitive.Overlay
      data-slot="drawer-overlay"
      className={cn(
        "data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed inset-0 z-50 bg-black/50",
        className
      )}
      {...props}
    />
  )
}

function DrawerContent({
  className,
  children,
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Content>) {
  const state = useDrawerExpand()
  const host = useDrawerPageHost()
  const id = React.useContext(DrawerPageIdContext)

  const [menu, setMenu] = React.useState<HTMLElement | null>(null)
  const [inline, setInline] = React.useState<HTMLElement | null>(null)
  const [hasActions, setHasActions] = React.useState(false)
  const header = React.useMemo(
    () => ({ menu, inline, setMenu, setInline, hasActions, setHasActions }),
    [menu, inline, hasActions]
  )

  if (state?.expanded) {
    if (!state.open || !host?.slot) return null
    const visible = host.stack[host.stack.length - 1] === id
    return createPortal(
      <DrawerPageHeaderContext.Provider value={header}>
        <div data-drawer-page hidden={!visible}>
          {children}
        </div>
      </DrawerPageHeaderContext.Provider>,
      host.slot
    )
  }

  return (
    <DrawerPageHeaderContext.Provider value={null}>
    <DrawerPortal data-slot="drawer-portal">
      <DrawerOverlay />
      <DrawerPrimitive.Content
        data-slot="drawer-content"
        className={cn(
          "group/drawer-content bg-background fixed z-50 flex h-auto flex-col",
          "data-[vaul-drawer-direction=top]:inset-x-0 data-[vaul-drawer-direction=top]:top-10 data-[vaul-drawer-direction=top]:mb-24 data-[vaul-drawer-direction=top]:max-h-[80vh] data-[vaul-drawer-direction=top]:rounded-b-lg data-[vaul-drawer-direction=top]:border-b",
          "data-[vaul-drawer-direction=bottom]:inset-x-0 data-[vaul-drawer-direction=bottom]:bottom-0 data-[vaul-drawer-direction=bottom]:mt-24 data-[vaul-drawer-direction=bottom]:max-h-[80vh] data-[vaul-drawer-direction=bottom]:rounded-t-lg data-[vaul-drawer-direction=bottom]:border-t",
          "data-[vaul-drawer-direction=right]:inset-y-0 data-[vaul-drawer-direction=right]:right-0 data-[vaul-drawer-direction=right]:w-1/2 data-[vaul-drawer-direction=right]:border-l data-[vaul-drawer-direction=right]:max-w-xl",
          "data-[vaul-drawer-direction=left]:inset-y-0 data-[vaul-drawer-direction=left]:left-0 data-[vaul-drawer-direction=left]:w-3/4 data-[vaul-drawer-direction=left]:border-r data-[vaul-drawer-direction=left]:sm:max-w-sm",
          className
        )}
        {...props}
      >
        <div className="bg-muted mx-auto mt-4 hidden h-2 w-[100px] shrink-0 rounded-full group-data-[vaul-drawer-direction=bottom]/drawer-content:block" />
        {children}
      </DrawerPrimitive.Content>
    </DrawerPortal>
    </DrawerPageHeaderContext.Provider>
  )
}

function ExpandToggle({ className }: { className?: string }) {
  const ctx = useDrawerExpand()
  if (!ctx?.canExpand) return null
  const label = ctx.expanded ? "Open as drawer" : "Open full page"
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <Button
          type="button"
          variant="ghost"
          size="icon"
          aria-label={label}
          data-vaul-no-drag
          onClick={ctx.toggle}
          className={cn("h-8 w-8 text-muted-foreground", className)}
        >
          {ctx.expanded ? (
            <Minimize2 className="h-4 w-4" />
          ) : (
            <Maximize2 className="h-4 w-4" />
          )}
        </Button>
      </TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  )
}

/** Drawer to full page. In full-page view the header draws its own controls. */
function DrawerExpandButton({ className }: { className?: string }) {
  const ctx = useDrawerExpand()
  return ctx?.expanded ? null : <ExpandToggle className={className} />
}

/** White header card of the full-page view: title, form buttons, menu, X. */
function DrawerPageHeader({
  children,
  summary,
}: {
  children: React.ReactNode
  summary?: RecordSummary
}) {
  const ctx = useDrawerExpand()!
  const header = React.useContext(DrawerPageHeaderContext)!
  const [menuOpen, setMenuOpen] = React.useState(false)
  const menuRef = React.useRef<HTMLDivElement>(null)

  React.useEffect(() => {
    if (!menuOpen) return
    const onPointer = (e: PointerEvent) => {
      if (!menuRef.current?.contains(e.target as Node)) setMenuOpen(false)
    }
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setMenuOpen(false)
    document.addEventListener("pointerdown", onPointer)
    document.addEventListener("keydown", onKey)
    return () => {
      document.removeEventListener("pointerdown", onPointer)
      document.removeEventListener("keydown", onKey)
    }
  }, [menuOpen])

  return (
    <div data-drawer-top>
      <Button type="button" variant="ghost" onClick={ctx.close} className="-ml-2 gap-2 text-base">
        <ArrowLeft className="h-4 w-4" />
        Back
      </Button>
      <div data-slot="drawer-header">
      <div data-drawer-heading className="min-w-0 flex-1">
        {summary ? (
          <>
            <DrawerTitle className="truncate text-3xl font-bold tracking-tight">{summary.title}</DrawerTitle>
            <div className="mt-2 flex flex-wrap items-center gap-3">
              {summary.code && <span className="font-mono text-sm text-muted-foreground">{summary.code}</span>}
              {summary.status && <StatusPill status={summary.status} />}
            </div>
          </>
        ) : (
          children
        )}
      </div>
      <div className="flex shrink-0 items-center gap-1 self-start">
        <div ref={header.setInline} />
        <ExpandToggle />
        <div ref={menuRef} className="relative">
          <Button
            type="button"
            variant="ghost"
            size="icon"
            aria-label="Actions"
            aria-expanded={menuOpen}
            className={cn("h-8 w-8", !header.hasActions && "hidden")}
            onClick={() => setMenuOpen((v) => !v)}
          >
            <MoreVertical className="h-4 w-4" />
          </Button>
          {/* Stays mounted when closed so dialogs opened from it survive. */}
          <div
            ref={header.setMenu}
            data-drawer-menu
            hidden={!menuOpen}
            onClick={() => setMenuOpen(false)}
          />
        </div>
        <Button type="button" variant="ghost" size="icon" aria-label="Close" className="h-8 w-8" onClick={ctx.close}>
          <X className="h-4 w-4" />
        </Button>
      </div>
      </div>
      {summary && <RecordProgress steps={summary.steps} note={summary.note} />}
      {summary && <RecordHighlights alert={summary.alert} stats={summary.stats} />}
    </div>
  )
}

/**
 * By default every header shows the full-page toggle in its top-right corner.
 * Pass `hideExpand` when you place <DrawerExpandButton /> yourself.
 */
function DrawerHeader({
  className,
  hideExpand = false,
  summary,
  children,
  ...props
}: React.ComponentProps<"div"> & { hideExpand?: boolean; summary?: RecordSummary }) {
  const ctx = useDrawerExpand()
  if (ctx?.expanded) return <DrawerPageHeader summary={summary}>{children}</DrawerPageHeader>
  const showExpand = !hideExpand && !!ctx?.canExpand
  return (
    <div
      data-slot="drawer-header"
      className={cn(
        "relative flex flex-col gap-0.5 p-4 group-data-[vaul-drawer-direction=bottom]/drawer-content:text-center group-data-[vaul-drawer-direction=top]/drawer-content:text-center md:gap-1.5 md:text-left",
        showExpand && "pr-14",
        className
      )}
      {...props}
    >
      {children}
      {showExpand && <DrawerExpandButton className="absolute right-3 top-3" />}
    </div>
  )
}

/**
 * In full-page view the footer moves into the header: into the ⋮ menu, or, with
 * `inline` (forms), as visible buttons so Save is never hidden.
 */
function DrawerFooter({
  className,
  inline = false,
  children,
  ...props
}: React.ComponentProps<"div"> & { inline?: boolean }) {
  const ctx = useDrawerExpand()
  const header = React.useContext(DrawerPageHeaderContext)
  const ref = React.useRef<HTMLDivElement>(null)

  React.useEffect(() => {
    if (!header || inline) return
    // "Close" buttons don't count: the header already has an X.
    header.setHasActions(
      !!ref.current?.querySelector('button:not([data-slot="drawer-close"]), a')
    )
  })

  if (ctx?.expanded && header) {
    const target = inline ? header.inline : header.menu
    if (!target) return null
    return createPortal(
      <div ref={ref} data-drawer-actions={inline ? "inline" : "menu"}>
        {children}
      </div>,
      target
    )
  }

  return (
    <div
      data-slot="drawer-footer"
      className={cn("mt-auto flex flex-col gap-2 p-4", className)}
      {...props}
    >
      {children}
    </div>
  )
}

function DrawerTitle({
  className,
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Title>) {
  return (
    <DrawerPrimitive.Title
      data-slot="drawer-title"
      className={cn("text-foreground font-semibold", className)}
      {...props}
    />
  )
}

function DrawerDescription({
  className,
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Description>) {
  return (
    <DrawerPrimitive.Description
      data-slot="drawer-description"
      className={cn("text-muted-foreground text-sm", className)}
      {...props}
    />
  )
}

export {
  Drawer,
  DrawerPortal,
  DrawerOverlay,
  DrawerTrigger,
  DrawerClose,
  DrawerContent,
  DrawerHeader,
  DrawerFooter,
  DrawerTitle,
  DrawerDescription,
  DrawerExpandButton,
  useDrawerExpand,
}
