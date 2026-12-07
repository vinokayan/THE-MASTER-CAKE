"use client";
import { create } from "zustand";

export type Theme = "system" | "light" | "dark";
interface UIState {
  toast: { id: number; message: string } | null;
  notify: (message: string) => void;
  dismiss: () => void;
}
// UI feedback only. Credentials and server data never live in this store.
export const useUI = create<UIState>((set) => ({
  toast: null,
  notify: (message) => set({ toast: { id: Date.now(), message } }),
  dismiss: () => set({ toast: null }),
}));
