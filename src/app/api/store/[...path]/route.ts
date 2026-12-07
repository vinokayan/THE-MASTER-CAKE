import { cookies } from "next/headers";
import { NextRequest, NextResponse } from "next/server";
import { ApiError } from "@/lib/api";
import { sessionCookie, upstream } from "@/lib/server-api";

export const dynamic = "force-dynamic";
const cookieOptions = { httpOnly: true, secure: process.env.NODE_ENV === "production", sameSite: "lax" as const, path: "/" };
const headers = { "Cache-Control": "private, no-store", Vary: "Cookie" };
type Context = { params: Promise<{ path: string[] }> };

async function handle(request: NextRequest, context: Context) {
  const { path: segments } = await context.params;
  const path = segments.join("/");
  const isPost = request.method === "POST";
  const authAction = /^auth\/(login|register|logout)$/.test(path);
  const allowed = isPost ? authAction : path === "categories" || path === "products" || (segments.length === 2 && segments[0] === "products" && !/[\\/]/.test(segments[1])) || path === "auth/me";
  if (!allowed) return NextResponse.json({ message: "Not found." }, { status: 404, headers });

  if (isPost) {
    const origin = process.env.APP_ORIGIN ?? (process.env.NODE_ENV === "production" ? "" : request.nextUrl.origin);
    if (!origin || request.headers.get("origin") !== origin || request.headers.get("sec-fetch-site") === "cross-site") {
      return NextResponse.json({ message: "Please refresh the page and try again." }, { status: 403, headers });
    }
    if (!request.headers.get("content-type")?.startsWith("application/json")) {
      return NextResponse.json({ message: "JSON is required." }, { status: 415, headers });
    }
    if (Number(request.headers.get("content-length")) > 16384) {
      return NextResponse.json({ message: "Request is too large." }, { status: 413, headers });
    }
  }

  const jar = await cookies();
  const token = jar.get(sessionCookie)?.value;
  const protectedRequest = path === "auth/me" || path === "auth/logout";
  if (protectedRequest && !token) {
    const response = NextResponse.json({ message: "Your session has ended. Please sign in again." }, { status: 401, headers });
    response.cookies.set(sessionCookie, "", { ...cookieOptions, maxAge: 0 });
    return response;
  }

  try {
    const body = isPost ? await request.text() : undefined;
    if (body && Buffer.byteLength(body) > 16384) return NextResponse.json({ message: "Request is too large." }, { status: 413, headers });
    if (isPost) {
      try { JSON.parse(body || "{}"); } catch { return NextResponse.json({ message: "Invalid JSON." }, { status: 400, headers }); }
    }
    const query = new URLSearchParams();
    if (path === "products") {
      for (const key of ["search", "category_id", "featured", "per_page", "page"]) {
        const value = request.nextUrl.searchParams.get(key);
        if (value !== null) query.set(key, value);
      }
    }
    const encodedPath = segments.map(encodeURIComponent).join("/");
    const result = await upstream(`${encodedPath}${query.size ? `?${query}` : ""}`, {
      method: request.method,
      body,
      headers: {
        ...(isPost ? { "Content-Type": "application/json" } : {}),
        ...(protectedRequest && token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });
    let data = await result.json().catch(() => ({ message: "The service returned an unexpected response." }));
    let newToken: string | undefined;
    if (result.ok && (path === "auth/login" || path === "auth/register")) {
      if (typeof data?.data?.token !== "string" || !data?.data?.user) throw new ApiError(502, "Unable to establish a session. Please try again.");
      newToken = data.data.token;
      data = { success: data.success, message: data.message, data: { user: data.data.user } };
    }
    if (result.status >= 500) data = { message: "The bakery is temporarily unavailable. Please try again shortly." };
    const response = NextResponse.json(data, { status: result.status, headers });
    const retryAfter = result.headers.get("retry-after");
    if (retryAfter) response.headers.set("Retry-After", retryAfter);
    if (newToken) {
      const configuredAge = Number(process.env.SESSION_MAX_AGE_SECONDS ?? 86400);
      const maxAge = Number.isFinite(configuredAge) ? Math.max(60, Math.min(configuredAge, 86400)) : 86400;
      response.cookies.set(sessionCookie, newToken, { ...cookieOptions, maxAge });
    }
    if (path === "auth/logout" || (protectedRequest && (result.status === 401 || result.status === 403))) {
      response.cookies.set(sessionCookie, "", { ...cookieOptions, maxAge: 0 });
    }
    return response;
  } catch (error) {
    const response = NextResponse.json({ message: error instanceof ApiError ? error.message : "The service is temporarily unavailable." }, { status: error instanceof ApiError ? error.status : 503, headers });
    if (path === "auth/logout") response.cookies.set(sessionCookie, "", { ...cookieOptions, maxAge: 0 });
    return response;
  }
}

export const GET = handle;
export const POST = handle;
