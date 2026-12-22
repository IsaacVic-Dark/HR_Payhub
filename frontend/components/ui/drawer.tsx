"use client"

import * as React from "react"
import { Drawer as DrawerPrimitive } from "vaul"
import { Maximize2, Minimize2 } from "lucide-react"

import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/ui/tooltip"

// Lets any element inside a DrawerContent (the header's expand button, or your
// own UI) toggle the drawer between its normal width and a full-page view.
const DrawerExpandContext = React.createContext<{
  expanded: boolean
  toggle: () => void
} | null>(null)

function useDrawerExpand() {
  return React.useContext(DrawerExpandContext)
}

function Drawer({
  ...props
}: React.ComponentProps<typeof DrawerPrimitive.Root>) {
  return <DrawerPrimitive.Root data-slot="drawer" {...props} />
}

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
  const [expanded, setExpanded] = React.useState(false)
  const expandValue = React.useMemo(
    () => ({ expanded, toggle: () => setExpanded((v) => !v) }),
    [expanded]
  )

  return (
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
          className,
          // Full-page view: beat any width/height set by the caller's className.
          expanded &&
            "data-[vaul-drawer-direction=right]:w-screen! data-[vaul-drawer-direction=right]:max-w-none! data-[vaul-drawer-direction=right]:min-w-0! data-[vaul-drawer-direction=left]:w-screen! data-[vaul-drawer-direction=left]:max-w-none! data-[vaul-drawer-direction=bottom]:h-dvh! data-[vaul-drawer-direction=bottom]:max-h-none! data-[vaul-drawer-direction=bottom]:mt-0! data-[vaul-drawer-direction=bottom]:rounded-none! data-[vaul-drawer-direction=right]:border-l-0"
        )}
        data-expanded={expanded ? "true" : undefined}
        {...props}
      >
        <div className="bg-muted mx-auto mt-4 hidden h-2 w-[100px] shrink-0 rounded-full group-data-[vaul-drawer-direction=bottom]/drawer-content:block" />
        <DrawerExpandContext.Provider value={expandValue}>
          {children}
        </DrawerExpandContext.Provider>
      </DrawerPrimitive.Content>
    </DrawerPortal>
  )
}

/** Icon button that toggles the surrounding drawer between side-panel and full-page view. */
function DrawerExpandButton({ className }: { className?: string }) {
  const ctx = useDrawerExpand()
  if (!ctx) return null
  const label = ctx.expanded ? "Exit full page" : "Open full page"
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

/**
 * By default every header shows the full-page toggle in its top-right corner.
 * Pass `hideExpand` for add/edit forms or anywhere a full-page view makes no
 * sense, or place <DrawerExpandButton /> yourself (e.g. next to a close button).
 */
function DrawerHeader({
  className,
  hideExpand = false,
  children,
  ...props
}: React.ComponentProps<"div"> & { hideExpand?: boolean }) {
  const ctx = useDrawerExpand()
  const showExpand = !hideExpand && !!ctx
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

function DrawerFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="drawer-footer"
      className={cn("mt-auto flex flex-col gap-2 p-4", className)}
      {...props}
    />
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
