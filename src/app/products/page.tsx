import type { Metadata } from "next";
import { Suspense } from "react";
import { serverApi } from "@/lib/server-api";
import { productQuery } from "@/lib/api";
import type { Category, Envelope, Page, Product, ProductFilters } from "@/lib/contracts";
import { Catalog } from "@/features/catalog/Catalog";
import { LoadingState } from "@/components/LoadingState";

export const metadata: Metadata = { title: "Explore the bakery", description: "Explore The Master Bakery collection. Find your favorite, choose an option, and make it your own." };
export const dynamic = "force-dynamic";
type Search = Promise<Record<string, string | string[] | undefined>>;

async function Results({ searchParams }: { searchParams: Search }) {
  const params = await searchParams;
  const search = typeof params.search === "string" ? params.search.slice(0, 100) : undefined;
  const category_id = typeof params.category_id === "string" && /^\d+$/.test(params.category_id) ? params.category_id : undefined;
  const page = typeof params.page === "string" && /^\d+$/.test(params.page) ? Math.min(100000, Math.max(1, Number(params.page))) : 1;
  const filters: ProductFilters = { search, category_id, page, per_page: 12 };
  const [products, categories] = await Promise.allSettled([serverApi<Page<Product>>(`products?${productQuery(filters)}`), serverApi<Envelope<Category[]>>("categories")]);
  return <Catalog key={JSON.stringify(filters)} filters={filters} initial={products.status === "fulfilled" ? products.value : undefined} categories={categories.status === "fulfilled" ? categories.value : undefined} />;
}

export default function ProductsPage({ searchParams }: { searchParams: Search }) {
  return <div className="container page-space"><div className="page-heading"><p className="eyebrow">THE COLLECTION</p><h1>Find your next favorite.</h1><p>A little treat, a table to share, a reason to celebrate.</p></div><Suspense fallback={<LoadingState count={8} />}><Results searchParams={searchParams} /></Suspense></div>;
}
