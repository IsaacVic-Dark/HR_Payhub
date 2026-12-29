"use client";

import * as React from "react";

/**
 * The place inside the dashboard shell where full-page records are rendered.
 * Records stack: only the newest is visible, so closing a nested record
 * returns to the one underneath.
 */
const DrawerPageContext = React.createContext<{
  slot: HTMLElement | null;
  stack: string[];
  register: (id: string) => () => void;
} | null>(null);

export const useDrawerPageHost = () => React.useContext(DrawerPageContext);

export function DrawerPageOutlet({ children }: { children: React.ReactNode }) {
  const [slot, setSlot] = React.useState<HTMLDivElement | null>(null);
  const [stack, setStack] = React.useState<string[]>([]);

  const register = React.useCallback((id: string) => {
    setStack((s) => [...s, id]);
    return () => setStack((s) => s.filter((x) => x !== id));
  }, []);

  // Start a record at the top; put the list back where it was afterwards.
  const active = stack.length > 0;
  const listScroll = React.useRef(0);
  React.useLayoutEffect(() => {
    if (!active) return;
    listScroll.current = window.scrollY;
    window.scrollTo(0, 0);
    return () => {
      const y = listScroll.current;
      requestAnimationFrame(() => window.scrollTo(0, y));
    };
  }, [active]);

  const value = React.useMemo(() => ({ slot, stack, register }), [slot, stack, register]);

  return (
    <DrawerPageContext.Provider value={value}>
      <div ref={setSlot} />
      {/* The list stays mounted (filters, paging) while a record covers it. */}
      <div className={active ? "hidden" : "contents"}>{children}</div>
    </DrawerPageContext.Provider>
  );
}
