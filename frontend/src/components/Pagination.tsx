import Link from "next/link";
import type { Page, Product, ProductFilters } from "@/lib/contracts";

export function Pagination({ meta, filters }: { meta: Page<Product>["meta"]; filters: ProductFilters }) {
  if (meta.last_page <= 1) return null;
  const href = (page: number) => {
    const params = new URLSearchParams();
    if (filters.search) params.set("search", filters.search);
    if (filters.category_id) params.set("category_id", filters.category_id);
    if (page > 1) params.set("page", String(page));
    return `/products${params.size ? `?${params}` : ""}`;
  };
  const pages = Array.from(new Set([1, meta.current_page - 1, meta.current_page, meta.current_page + 1, meta.last_page])).filter((page) => page > 0 && page <= meta.last_page).sort((a, b) => a - b);
  return <nav className="pagination" aria-label="Product pagination">
    {meta.current_page > 1 ? <Link className="button button-secondary" href={href(meta.current_page - 1)} aria-label="Previous page">Previous</Link> : <span />}
    <div className="page-numbers">{pages.map((page, index) => <span key={page}>{index > 0 && page - pages[index - 1] > 1 && <span className="page-ellipsis">…</span>}<Link className="page-number" href={href(page)} aria-current={page === meta.current_page ? "page" : undefined} aria-label={`Page ${page}`}>{page}</Link></span>)}</div>
    <span className="page-mobile">{meta.current_page} / {meta.last_page}</span>
    {meta.current_page < meta.last_page ? <Link className="button button-secondary" href={href(meta.current_page + 1)} aria-label="Next page">Next</Link> : <span />}
  </nav>;
}
