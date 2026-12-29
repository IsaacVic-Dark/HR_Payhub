import { Suspense } from "react";
import { DrawerPageOutlet } from "@/components/drawer-page";
import { SidebarProvider, SidebarInset } from "@/components/ui/sidebar";
import { AppSidebar } from "@/components/app-sidebar";
import { SiteHeader } from "@/components/site-header";

export default function PlatformAdminLayout({ children }: { children: React.ReactNode }) {
  return (
    <SidebarProvider
      style={
        {
          "--sidebar-width": "calc(var(--spacing) * 72)",
          "--header-height": "calc(var(--spacing) * 12)",
        } as React.CSSProperties
      }
    >
      <AppSidebar variant="inset" />
      <SidebarInset>
        <SiteHeader />
        <DrawerPageOutlet>
          <Suspense fallback={null}>{children}</Suspense>
        </DrawerPageOutlet>
      </SidebarInset>
    </SidebarProvider>
  );
}