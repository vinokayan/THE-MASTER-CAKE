import Link from "next/link";
import { Suspense } from "react";
import { serverApi } from "@/lib/server-api";
import type { Page, Product } from "@/lib/contracts";
import { ProductCard } from "@/components/ProductCard";
import { ButtonLink } from "@/components/Button";
import { Icon } from "@/components/Icon";
import { LoadingState } from "@/components/LoadingState";
import { EmptyState } from "@/components/EmptyState";

export const dynamic = "force-dynamic";
async function Collection() {
  let products: Page<Product>;
  try { products = await serverApi<Page<Product>>("products?featured=1&per_page=4"); }
  catch { return <div className="state-panel" role="status"><h3>The collection is taking a moment.</h3><p>We couldn’t reach the bakery. You can try again on the products page.</p><ButtonLink variant="secondary" href="/products">Browse products</ButtonLink></div>; }
  if (!products.data.length) return <EmptyState title="Good things are on their way." description="Our featured collection is being prepared. Explore all products to see what’s available." />;
  return <div className="product-grid">{products.data.map((product, index) => <ProductCard key={product.id} product={product} priority={index < 2} />)}</div>;
}
export default function Home() {
  return <>
    <section className="home-intro container" aria-labelledby="home-title"><div><p className="eyebrow">WELCOME TO THE MASTER BAKERY</p><h1 id="home-title">For the everyday.<br /><em>And the occasion.</em></h1></div><div className="home-intro-aside"><p>Something for the morning table.<br />Something worth gathering around.<br />Find your next favorite in our collection.</p><ButtonLink href="/products">Explore the bakery <Icon name="arrow" /></ButtonLink></div></section>
    <section className="container home-collection" aria-labelledby="collection-heading"><div className="section-heading"><div><p className="eyebrow">FROM OUR COLLECTION</p><h2 id="collection-heading">A few good places to start.</h2></div><Link className="text-link" href="/products">View all products <Icon name="arrow" /></Link></div><Suspense fallback={<LoadingState />}><Collection /></Suspense></section>
    <section className="table-note"><div className="container table-note-inner"><Icon name="wheat" width="48" height="70" /><div><p className="eyebrow">A PLACE AT YOUR TABLE</p><h2>Small moments.<br />Something to share.</h2></div><div><p>Whether you’re choosing a treat for yourself or something for everyone, take a look around. Your next favorite might be waiting.</p><Link href="/products" className="text-link">Find something you’ll love <Icon name="arrow" /></Link></div></div></section>
  </>;
}
