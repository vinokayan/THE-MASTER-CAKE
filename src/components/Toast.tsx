"use client";
import { useEffect } from "react";
import { useUI } from "@/lib/ui-store";
import { Button } from "./Button";
import { Icon } from "./Icon";

export function Toast() {
  const toast = useUI((state) => state.toast);
  const dismiss = useUI((state) => state.dismiss);
  useEffect(() => {
    if (!toast) return;
    const timer = window.setTimeout(dismiss, 8000);
    return () => window.clearTimeout(timer);
  }, [toast, dismiss]);
  return <div className="toast-region" aria-live="polite" aria-atomic="true">
    {toast && <div className="toast"><Icon name="check" /><p>{toast.message}</p><Button variant="quiet" onClick={dismiss} aria-label="Dismiss notification"><Icon name="close" /></Button></div>}
  </div>;
}
