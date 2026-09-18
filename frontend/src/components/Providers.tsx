"use client";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { useState, type ReactNode } from "react";
import { retryQuery } from "@/lib/api";
import { Toast } from "./Toast";

export function Providers({ children }: { children: ReactNode }) {
  const [client] = useState(() => new QueryClient({ defaultOptions: { queries: { staleTime: 60000, gcTime: 300000, retry: retryQuery, refetchOnWindowFocus: false }, mutations: { retry: false, networkMode: "always" } } }));
  return <QueryClientProvider client={client}>{children}<Toast /></QueryClientProvider>;
}
