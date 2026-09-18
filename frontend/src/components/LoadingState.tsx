import { Skeleton } from "./Skeleton";

export function LoadingState({ count = 4, label = "Loading products…" }: { count?: number; label?: string }) {
  return <div role="status" aria-label={label} aria-busy="true">
    <span className="sr-only">{label}</span>
    <div className="product-grid">{Array.from({ length: count }, (_, index) => <div key={index}><Skeleton className="product-photo" /><Skeleton className="mt-5 h-4 w-1/3" /><Skeleton className="mt-3 h-6 w-3/4" /><Skeleton className="mt-3 h-4 w-1/2" /></div>)}</div>
  </div>;
}
