import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import type { Metadata } from "next";
import { sessionCookie, serverApi } from "@/lib/server-api";
import { ApiError } from "@/lib/api";
import type { AuthEnvelope, User } from "@/lib/contracts";
import { Profile } from "@/features/auth/Profile";

export const metadata: Metadata = { title: "My account", robots: { index: false, follow: false } };
export const dynamic = "force-dynamic";
export default async function ProfilePage() {
  const token = (await cookies()).get(sessionCookie)?.value;
  if (!token) redirect("/login");
  let initial: AuthEnvelope<User> | undefined;
  try { initial = await serverApi<AuthEnvelope<User>>("auth/me", token); }
  catch (error) { if (error instanceof ApiError && (error.status === 401 || error.status === 403)) redirect("/login?expired=1"); }
  return <div className="container page-space"><div className="page-heading"><p className="eyebrow">MY ACCOUNT</p><h1>Your place at the table.</h1><p>Your account details, all in one place.</p></div><Profile initial={initial} /></div>;
}
