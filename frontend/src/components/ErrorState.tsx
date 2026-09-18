"use client";
import { Button } from "./Button";

export function ErrorState({ title = "We couldn’t load this", message = "Check your connection and try again.", retry }: { title?: string; message?: string; retry?: () => void }) {
  return <div className="state-panel" role="alert"><h2>{title}</h2><p>{message}</p>{retry && <Button variant="secondary" onClick={retry}>Try again</Button>}</div>;
}
