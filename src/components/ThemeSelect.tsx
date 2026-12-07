"use client";
import { useSyncExternalStore } from "react";
import type { Theme } from "@/lib/ui-store";

function getTheme(): Theme {
  try { const theme = localStorage.getItem("master-theme"); return theme === "light" || theme === "dark" ? theme : "system"; } catch { return "system"; }
}
function subscribe(callback: () => void) {
  window.addEventListener("storage", callback);
  window.addEventListener("master-theme", callback);
  return () => { window.removeEventListener("storage", callback); window.removeEventListener("master-theme", callback); };
}
export function ThemeSelect() {
  const theme = useSyncExternalStore(subscribe, getTheme, () => "system" as Theme);
  return <div className="theme-select"><label htmlFor="theme">Appearance</label><select id="theme" value={theme} onChange={(event) => {
    const value = event.target.value;
    document.documentElement.dataset.theme = value;
    try { localStorage.setItem("master-theme", value); } catch { /* Theme still applies without storage. */ }
    window.dispatchEvent(new Event("master-theme"));
  }}><option value="system">Use device setting</option><option value="light">Light</option><option value="dark">Dark</option></select></div>;
}
