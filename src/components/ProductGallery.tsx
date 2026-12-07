"use client";
import Image from "next/image";
import { useState } from "react";
import type { ProductImage } from "@/lib/contracts";
import { Icon } from "./Icon";

export function ProductPhoto({ image, name, priority = false, sizes = "(max-width: 639px) 100vw, (max-width: 1023px) 50vw, 25vw" }: { image: ProductImage | null; name: string; priority?: boolean; sizes?: string }) {
  const [failedUrl, setFailedUrl] = useState<string | null>(null);
  const url = image?.url;
  if (!url || failedUrl === url) return <div className="photo-placeholder"><Icon name="wheat" width="40" height="56" /><span>Photo not available</span></div>;
  return <Image src={url} alt={image?.alt_text || name} fill sizes={sizes} preload={priority} loading={priority ? undefined : "lazy"} className="product-image" onError={() => setFailedUrl(url)} />;
}

export function ProductGallery({ images, primary, name }: { images: ProductImage[]; primary: ProductImage | null; name: string }) {
  const [selected, setSelected] = useState<number | null>(null);
  const available = images.filter((image) => image.url);
  const current = available.find((image) => image.id === selected) ?? (primary?.url ? primary : available[0]) ?? null;
  return <div className="gallery">
    <div className="gallery-main"><ProductPhoto image={current} name={name} priority sizes="(max-width: 767px) 100vw, 55vw" /></div>
    {available.length > 1 && <div className="gallery-thumbs" role="group" aria-label="Product photographs">{available.map((image, index) => <button key={image.id} className="gallery-thumb" type="button" onClick={() => setSelected(image.id)} aria-pressed={current?.id === image.id} aria-label={`View photo ${index + 1} of ${name}`}><ProductPhoto image={image} name="" sizes="80px" /></button>)}</div>}
  </div>;
}
