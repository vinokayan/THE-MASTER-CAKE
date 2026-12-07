"use client";
import { useEffect, useRef, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { api, ApiError } from "@/lib/api";
import type { AuthEnvelope, User } from "@/lib/contracts";
import { Button, ButtonLink } from "@/components/Button";
import { ErrorState } from "@/components/ErrorState";
import { Skeleton } from "@/components/Skeleton";

export function Profile({ initial }: { initial?: AuthEnvelope<User> }) {
  const client = useQueryClient();
  const [loggingOut, setLoggingOut] = useState(false);
  const leaving = useRef(false);
  const [logoutError, setLogoutError] = useState<string | null>(null);
  const me = useQuery({ queryKey: ["me"], queryFn: ({ signal }) => api<AuthEnvelope<User>>("auth/me", { signal }), initialData: initial, staleTime: 0, refetchOnMount: "always", refetchOnWindowFocus: true, retry: false });
  const expired = me.error instanceof ApiError && (me.error.status === 401 || me.error.status === 403);
  useEffect(() => {
    if (expired && !leaving.current) { client.clear(); window.location.replace("/login?expired=1"); }
  }, [expired, client]);
  useEffect(() => {
    if (!("BroadcastChannel" in window)) return;
    const channel = new BroadcastChannel("master-session");
    channel.onmessage = () => { if (!leaving.current) { client.clear(); window.location.replace("/profile"); } };
    return () => channel.close();
  }, [client]);
  async function logout() {
    if (leaving.current) return;
    leaving.current = true;
    setLoggingOut(true);
    setLogoutError(null);
    let result = "success";
    try { await api<AuthEnvelope<null>>("auth/logout", { method: "POST", body: "{}" }); }
    catch (error) {
      if (error instanceof ApiError && error.status === 0) {
        leaving.current = false;
        setLoggingOut(false);
        setLogoutError("You’re offline. Reconnect and try again to securely sign out of this device.");
        return;
      }
      if (error instanceof ApiError && error.status >= 400 && error.status < 500 && error.status !== 401) {
        leaving.current = false;
        setLoggingOut(false);
        setLogoutError("We couldn’t sign you out. Refresh this page and try again.");
        return;
      }
      if (!(error instanceof ApiError && error.status === 401)) result = "local";
    }
    await client.cancelQueries();
    client.clear();
    try { const channel = new BroadcastChannel("master-session"); channel.postMessage("changed"); channel.close(); } catch { /* Optional cross-tab notification. */ }
    window.location.replace(`/login?logout=${result}`);
  }
  if (expired || me.isPending) return <div role="status" aria-label="Checking your session"><Skeleton className="h-48 w-full" /></div>;
  if (me.isError) return <><ErrorState title="We couldn’t verify your account" message={me.error.message} retry={() => me.refetch()} />{logoutError && <p className="form-error" role="alert">{logoutError}</p>}<Button variant="secondary" disabled={loggingOut} onClick={logout}>{loggingOut ? "Signing out…" : "Sign out"}</Button></>;
  const user = me.data?.data;
  if (!user) return null;
  return <div className="profile-layout"><section className="account-details" aria-labelledby="details-title"><div className="section-heading"><h2 id="details-title">Your details</h2><span className="account-badge">Customer account</span></div><dl><div><dt>Full name</dt><dd>{user.name}</dd></div><div><dt>Email address</dt><dd>{user.email}</dd></div><div><dt>Phone number</dt><dd>{user.phone || "Not provided"}</dd></div></dl><p className="field-hint">Profile editing is not available in this release.</p>{logoutError && <p className="form-error" role="alert">{logoutError}</p>}<Button variant="secondary" onClick={logout} disabled={loggingOut}>{loggingOut ? "Signing out…" : "Sign out"}</Button></section><aside className="account-aside"><p className="eyebrow">BACK TO THE GOOD THINGS</p><h2>Something for your next occasion.</h2><p>Explore the collection and find a little inspiration for your table.</p><ButtonLink href="/products">Explore the bakery</ButtonLink></aside></div>;
}
