import type { Metadata } from "next";
import { AuthForm } from "@/features/auth/AuthForm";
export const metadata: Metadata = { title: "Create an account", robots: { index: false, follow: false } };
export default function Register() {
  return <div className="container auth-layout"><aside className="auth-editorial"><p className="eyebrow">THE MASTER BAKERY</p><h2>Make yourself<br />at home.</h2><p>A place for everyday treats and special occasions.</p><div className="editorial-rule" /></aside><section className="auth-panel"><p className="eyebrow">JOIN THE TABLE</p><h1>A little introduction.</h1><p className="auth-intro">Create your customer account.</p><AuthForm mode="register" /></section></div>;
}
