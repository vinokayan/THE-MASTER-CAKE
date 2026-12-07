import Link from "next/link";
import { ThemeSelect } from "./ThemeSelect";

export function Footer() {
  return <footer className="site-footer"><div className="container footer-top"><div><Link className="footer-brand" href="/">THE MASTER BAKERY</Link><p>A little something to look forward to.</p></div><nav aria-label="Footer navigation"><Link href="/products">Our products</Link><Link href="/profile">My account</Link></nav><ThemeSelect /></div><div className="container footer-bottom"><span>© {new Date().getFullYear()} The Master Bakery</span><span>Good things belong on the table.</span></div></footer>;
}
