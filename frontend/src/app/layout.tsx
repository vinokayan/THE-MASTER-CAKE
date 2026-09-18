import type { Metadata, Viewport } from "next";
import { Providers } from "@/components/Providers";
import { Header } from "@/components/Header";
import { Footer } from "@/components/Footer";
import "./globals.css";

export const metadata: Metadata = {
  title: { default: "The Master Bakery — For the everyday and the occasion", template: "%s | The Master Bakery" },
  description: "Explore The Master Bakery. Discover products, choose your favorite options, and find something for your table.",
};
export const viewport: Viewport = { width: "device-width", initialScale: 1, themeColor: "#f9f7f2", colorScheme: "light dark" };
const themeScript = `(function(){try{var t=localStorage.getItem('master-theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t}catch(e){}})()`;
export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="en" suppressHydrationWarning><head><script dangerouslySetInnerHTML={{ __html: themeScript }} /></head><body><a href="#main-content" className="skip-link">Skip to content</a><Providers><Header /><main id="main-content" tabIndex={-1}>{children}</main><Footer /></Providers></body></html>;
}
