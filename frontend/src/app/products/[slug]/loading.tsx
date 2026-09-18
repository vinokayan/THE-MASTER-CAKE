import { Skeleton } from "@/components/Skeleton";
export default function Loading() {
  return <div className="container page-space" role="status" aria-label="Loading product"><div className="product-detail"><Skeleton className="gallery-main" /><div><Skeleton className="h-5 w-1/3" /><Skeleton className="mt-5 h-14 w-4/5" /><Skeleton className="mt-8 h-24 w-full" /><Skeleton className="mt-8 h-48 w-full" /></div></div></div>;
}
