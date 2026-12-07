import "server-only";
import { ApiError, readResponse } from "./api";

export const sessionCookie = process.env.NODE_ENV === "production" ? "__Host-master_session" : "master_session";

export async function upstream(path: string, init: RequestInit = {}): Promise<Response> {
  const base = (process.env.LARAVEL_API_URL ?? "http://127.0.0.1:8000/api/v1").replace(/\/$/, "");
  try {
    return await fetch(`${base}/${path}`, {
      ...init,
      cache: "no-store",
      redirect: "error",
      signal: AbortSignal.timeout(10000),
      headers: { Accept: "application/json", ...init.headers },
    });
  } catch {
    throw new ApiError(503, "The bakery is temporarily unavailable. Please try again shortly.");
  }
}

export async function serverApi<T>(path: string, token?: string): Promise<T> {
  return readResponse<T>(await upstream(path, { headers: token ? { Authorization: `Bearer ${token}` } : {} }));
}
