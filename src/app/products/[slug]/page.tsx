import { cache } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";
import type { Metadata } from "next";
import { ApiError } from "@/lib/api";
import { serverApi } from "@/lib/server-api";
import type { Envelope, Product } from "@/lib/contracts";
import { ProductGallery } from "@/components/ProductGallery";
import { ProductOptions } from "@/features/catalog/ProductOptions";

export const dynamic = "force-dynamic";
const getProduct = cache(async (slug: string) => {
  try { return await serverApi<Envelope<Product>>(`products/${encodeURIComponent(slug)}`); }
  catch (error) { if (error instanceof ApiError && error.status === 404) notFound(); throw error; }
});
type Props = { params: Promise<{ slug: string }> };
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { data } = await getProduct((await params).slug);
  return { title: data.name, description: data.description?.slice(0, 160) ?? `Explore ${data.name} at The Master Bakery.` };
}
export default async function ProductPage({ params }: Props) {
  const { data: product } = await getProduct((await params).slug);
  return <div className="container page-space"><nav aria-label="Breadcrumb" className="breadcrumb"><Link href="/products">Our products</Link><span aria-hidden="true">/</span><span aria-current="page">{product.name}</span></nav><div className="product-detail"><ProductGallery images={product.images} primary={product.primary_image} name={product.name} /><div className="product-detail-copy"><p className="eyebrow">{product.category?.name ?? "THE MASTER BAKERY"}</p><h1>{product.name}</h1>{product.description && <p className="product-description">{product.description}</p>}<ProductOptions product={product} /></div></div></div>;
}
