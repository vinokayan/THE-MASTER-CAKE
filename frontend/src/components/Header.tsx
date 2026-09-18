"use client";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";
import { Button } from "./Button";
import { Icon } from "./Icon";

export function Header() {
  const pathname = usePathname();
  const [menuPath, setMenuPath] = useState<string | null>(null);
  const open = menuPath === pathname;
  return <header className="site-header"><div className="container header-inner">
    <Link href="/" className="wordmark" aria-label="The Master Bakery home"><Icon name="wheat" width="27" height="36" /><span>THE MASTER<small>BAKERY</small></span></Link>
    <nav aria-label="Main navigation" className="desktop-nav"><Link href="/products" aria-current={pathname.startsWith("/products") ? "page" : undefined}>Explore the bakery</Link><Link href="/profile" aria-current={pathname === "/profile" ? "page" : undefined}><Icon name="user" /> My account</Link></nav>
    <Button className="mobile-menu-button" variant="quiet" aria-expanded={open} aria-controls="mobile-navigation" aria-label={open ? "Close navigation" : "Open navigation"} onClick={() => setMenuPath(open ? null : pathname)}><Icon name={open ? "close" : "menu"} /></Button>
  </div><nav id="mobile-navigation" className="mobile-nav container" aria-label="Mobile navigation" hidden={!open} onKeyDown={(event) => { if (event.key === "Escape") { setMenuPath(null); document.querySelector<HTMLButtonElement>(".mobile-menu-button")?.focus(); } }}>
    <Link href="/products" onClick={() => setMenuPath(null)}>Explore the bakery <Icon name="arrow" /></Link><Link href="/profile" onClick={() => setMenuPath(null)}>My account <Icon name="user" /></Link>
  </nav></header>;
}
