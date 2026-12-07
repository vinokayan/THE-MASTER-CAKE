"use client";
import Link from "next/link";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useRef, useState, type FormEvent } from "react";
import { api, ApiError } from "@/lib/api";
import type { AuthEnvelope, User } from "@/lib/contracts";
import { Button } from "@/components/Button";
import { Input } from "@/components/Input";
import { Icon } from "@/components/Icon";

export function AuthForm({ mode, notice }: { mode: "login" | "register"; notice?: string }) {
  const register = mode === "register";
  const client = useQueryClient();
  const errorRef = useRef<HTMLDivElement>(null);
  const [showPassword, setShowPassword] = useState(false);
  const [validation, setValidation] = useState<string | null>(null);
  const inFlight = useRef(false);
  const mutation = useMutation({
    mutationFn: (body: Record<string, string>) => api<AuthEnvelope<{ user: User }>>(`auth/${mode}`, { method: "POST", body: JSON.stringify(body) }),
    onSuccess: () => {
      client.clear();
      try { const channel = new BroadcastChannel("master-session"); channel.postMessage("changed"); channel.close(); } catch { /* Not required for authentication. */ }
      window.location.replace("/profile");
    },
    onError: () => { inFlight.current = false; requestAnimationFrame(() => errorRef.current?.focus()); },
  });
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (inFlight.current) return;
    const values = Object.fromEntries(new FormData(event.currentTarget)) as Record<string, string>;
    if (register && values.password !== values.password_confirmation) {
      setValidation("The passwords don’t match. Please check and try again.");
      requestAnimationFrame(() => errorRef.current?.focus());
      return;
    }
    setValidation(null);
    inFlight.current = true;
    mutation.mutate(values);
  }
  const errors = mutation.error instanceof ApiError ? mutation.error.errors : {};
  const message = validation ?? (mutation.error instanceof ApiError && mutation.error.status === 429 ? "Too many attempts. Please wait a minute before trying again." : mutation.error?.message);
  return <form className="auth-form" onSubmit={submit} aria-busy={mutation.isPending}>
    {notice && <p className="inline-notice" role="status">{notice}</p>}
    {message && <div className="form-error" role="alert" tabIndex={-1} ref={errorRef}>{message}</div>}
    {register && <Input id="name" name="name" label="Full name" autoComplete="name" required maxLength={120} error={errors.name?.[0]} />}
    <Input id="email" name="email" label="Email address" type="email" autoComplete="email" autoCapitalize="none" spellCheck={false} required maxLength={255} error={errors.email?.[0]} />
    {register && <Input id="phone" name="phone" label="Phone number (optional)" type="tel" autoComplete="tel" maxLength={32} error={errors.phone?.[0]} />}
    <div><Input id="password" name="password" label="Password" type={showPassword ? "text" : "password"} autoComplete={register ? "new-password" : "current-password"} required minLength={register ? 8 : undefined} error={errors.password?.[0]} hint={register ? "Use at least 8 characters. A longer, unique password is best." : undefined} /><button className="text-link password-toggle" type="button" aria-controls="password" aria-pressed={showPassword} onClick={() => setShowPassword(!showPassword)}>{showPassword ? "Hide password" : "Show password"}</button></div>
    {register && <Input id="password_confirmation" name="password_confirmation" label="Confirm password" type={showPassword ? "text" : "password"} autoComplete="new-password" required minLength={8} error={errors.password_confirmation?.[0]} />}
    <Button type="submit" disabled={mutation.isPending || mutation.isSuccess} className="w-full">{mutation.isPending || mutation.isSuccess ? "Please wait…" : register ? "Create account" : "Sign in"}<Icon name="arrow" /></Button>
    <p className="auth-switch">{register ? "Already have an account?" : "New to The Master Bakery?"} <Link href={register ? "/login" : "/register"}>{register ? "Sign in" : "Create an account"}</Link></p>
  </form>;
}
