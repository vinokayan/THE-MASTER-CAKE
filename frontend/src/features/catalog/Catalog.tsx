"use client";
import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { api, productQuery } from "@/lib/api";
import type { Category, Envelope, Page, Product, ProductFilters } from "@/lib/contracts";
import { ProductCard } from "@/components/ProductCard";
import { Button } from "@/components/Button";
import { Input } from "@/components/Input";
import { Icon } from "@/components/Icon";
import { LoadingState } from "@/components/LoadingState";
import { EmptyState } from "@/components/EmptyState";
import { ErrorState } from "@/components/ErrorState";
import { Pagination } from "@/components/Pagination";

export function Catalog({ filters, initial, categories: initialCategories }: { filters: ProductFilters; initial?: Page<Product>; categories?: Envelope<Category[]> }) {
  const router = useRouter();
  const [search, setSearch] = useState(filters.search ?? "");
  const products = useQuery({ queryKey: ["products", filters], queryFn: ({ signal }) => api<Page<Product>>(`products?${productQuery(filters)}`, { signal }), initialData: initial });
  const categories = useQuery({ queryKey: ["categories"], queryFn: ({ signal }) => api<Envelope<Category[]>>("categories", { signal }), initialData: initialCategories, staleTime: 300000 });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const params = new URLSearchParams();
    if (search.trim()) params.set("search", search.trim());
    if (filters.category_id) params.set("category_id", filters.category_id);
    router.push(`/products${params.size ? `?${params}` : ""}`);
  }
  function categoryLink(id?: number) {
    const params = new URLSearchParams();
    if (filters.search) params.set("search", filters.search);
    if (id) params.set("category_id", String(id));
    return `/products${params.size ? `?${params}` : ""}`;
  }

  return <>
    <div className="catalog-tools"><form className="search-form" role="search" onSubmit={submit}><Input id="product-search" label="Find something you’ll love" type="search" placeholder="Search cakes, breads and more" maxLength={100} value={search} onChange={(event) => setSearch(event.target.value)} /><Button type="submit" variant="secondary" aria-label="Search products"><Icon name="search" /><span>Search</span></Button></form>
    <nav className="category-nav" aria-label="Filter by category"><Link href={categoryLink()} aria-current={!filters.category_id ? "true" : undefined}>All products</Link>{categories.data?.data.map((category) => <Link key={category.id} href={categoryLink(category.id)} aria-current={filters.category_id === String(category.id) ? "true" : undefined}>{category.name}</Link>)}</nav>
    {categories.isError && <p className="inline-notice" role="status">Categories are unavailable. You can still search all products. <button type="button" className="text-link" onClick={() => categories.refetch()}>Retry categories</button></p>}
    </div>
    <div className="catalog-result-label" aria-live="polite">{products.data ? <p>{products.data.meta.total === 0 ? "No products found" : `${products.data.meta.from}–${products.data.meta.to} of ${products.data.meta.total} products`}{filters.search && <> for <strong>“{filters.search}”</strong></>}</p> : <p>From our bakery</p>}{products.isFetching && !products.isPending && <span>Updating…</span>}</div>
    {products.isPending ? <LoadingState count={8} /> : products.isError ? <ErrorState message={products.error.message} retry={() => products.refetch()} /> : !products.data?.data.length ? <EmptyState title={filters.search || filters.category_id ? "No matches this time" : "The bakery’s next chapter"} description={filters.search || filters.category_id ? "Try a different search or browse all products." : "Our online collection is being prepared. Please check back soon."} reset={Boolean(filters.search || filters.category_id)} /> : <>
      <div className="product-grid">{products.data.data.map((product, index) => <ProductCard key={product.id} product={product} priority={index < 2} />)}</div>
      <Pagination meta={products.data.meta} filters={filters} />
    </>}
  </>;
}
