import type { FieldErrors, ProductFilters } from "./contracts";

export class ApiError extends Error {
  constructor(public status: number, message: string, public errors: FieldErrors = {}) {
    super(message);
    this.name = "ApiError";
  }
}

export async function readResponse<T>(response: Response): Promise<T> {
  const body = await response.json().catch(() => null);
  if (!response.ok) {
    throw new ApiError(response.status, body?.message ?? "The service is temporarily unavailable. Please try again.", body?.errors ?? {});
  }
  if (!body || typeof body !== "object" || !("data" in body)) {
    throw new ApiError(502, "We received an unexpected response. Please try again.");
  }
  return body as T;
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  try {
    const response = await fetch(`/api/store/${path}`, {
      ...init,
      credentials: "same-origin",
      signal: init.signal ? AbortSignal.any([init.signal, AbortSignal.timeout(15000)]) : AbortSignal.timeout(15000),
      cache: "no-store",
      headers: { Accept: "application/json", ...(init.body ? { "Content-Type": "application/json" } : {}), ...init.headers },
    });
    return await readResponse<T>(response);
  } catch (error) {
    if (error instanceof ApiError || (error instanceof Error && error.name === "AbortError")) throw error;
    throw new ApiError(0, "We couldn’t connect. Check your connection and try again.");
  }
}

export function productQuery(filters: ProductFilters): string {
  const query = new URLSearchParams();
  if (filters.search) query.set("search", filters.search);
  if (filters.category_id) query.set("category_id", filters.category_id);
  if (filters.featured !== undefined) query.set("featured", filters.featured ? "1" : "0");
  query.set("page", String(filters.page ?? 1));
  query.set("per_page", String(filters.per_page ?? 12));
  return query.toString();
}

export function price(amount: number): string {
  return new Intl.NumberFormat("id-ID", {
    style: "currency", currency: process.env.NEXT_PUBLIC_CURRENCY ?? "IDR", maximumFractionDigits: 0,
  }).format(amount);
}

export const retryQuery = (attempt: number, error: Error) => attempt < 1 && (!(error instanceof ApiError) || error.status === 0 || error.status >= 500);
