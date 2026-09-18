import Link from "next/link";
import type { Product } from "@/lib/contracts";
import { price } from "@/lib/api";
import { ProductPhoto } from "./ProductGallery";

export function ProductCard({ product, priority = false }: { product: Product; priority?: boolean }) {
  const prices = product.variants.filter((variant) => variant.is_active).map((variant) => variant.price_amount);
  const lowest = prices.length ? Math.min(...prices) : null;
  return <article className="product-card"><Link prefetch={false} href={`/products/${encodeURIComponent(product.slug)}`} className="product-link">
    <div className="product-photo"><ProductPhoto image={product.primary_image} name={product.name} priority={priority} />{product.is_featured && <span className="product-badge">Featured</span>}</div>
    <div className="product-card-copy"><p className="eyebrow">{product.category?.name ?? "From the bakery"}</p><h3>{product.name}</h3><p className="product-price">{lowest === null ? "Options coming soon" : <>{prices.some((amount) => amount !== lowest) && <span>From </span>}{price(lowest)}</>}</p></div>
  </Link></article>;
}
