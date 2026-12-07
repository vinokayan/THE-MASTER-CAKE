"use client";
import { ErrorState } from "@/components/ErrorState";
export default function ErrorPage({ reset }: { error: Error & { digest?: string }; reset: () => void }) {
  return <div className="container page-space"><ErrorState title="A little interruption" message="We couldn’t reach this page. Please try again in a moment." retry={reset} /></div>;
}
