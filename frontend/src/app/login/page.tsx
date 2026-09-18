import type { Metadata } from "next";
import { AuthForm } from "@/features/auth/AuthForm";
export const metadata: Metadata = { title: "Sign in", robots: { index: false, follow: false } };
export default async function Login({ searchParams }: { searchParams: Promise<Record<string, string | undefined>> }) {
  const params = await searchParams;
  const notice = params.expired ? "Your session has ended. Sign in again to continue." : params.logout === "success" ? "You’ve been signed out." : params.logout === "local" ? "Signed out on this device. The server could not confirm token revocation; the server session will expire automatically." : undefined;
  return <div className="container auth-layout"><aside className="auth-editorial"><p className="eyebrow">THE MASTER BAKERY</p><h2>A familiar place.<br />A new favorite.</h2><p>Your next little treat starts here.</p><div className="editorial-rule" /></aside><section className="auth-panel"><p className="eyebrow">YOUR ACCOUNT</p><h1>Welcome back.</h1><p className="auth-intro">Sign in to your bakery account.</p><AuthForm mode="login" notice={notice} /></section></div>;
}
