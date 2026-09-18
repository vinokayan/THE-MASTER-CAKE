"use client";
import { useState } from "react";
import type { Product } from "@/lib/contracts";
import { price } from "@/lib/api";
import { Button } from "@/components/Button";
import { Icon } from "@/components/Icon";

// Selection is local display state. A future cart mutation must submit IDs and quantities only.
export function ProductOptions({ product }: { product: Product }) {
  const variants = product.variants.filter((variant) => variant.is_active);
  const addons = product.addons.filter((addon) => addon.is_active && addon.max_quantity > 0);
  const [variantId, setVariantId] = useState((variants.find((variant) => variant.is_default) ?? variants[0])?.id);
  const [quantities, setQuantities] = useState<Record<number, number>>({});
  const variant = variants.find((entry) => entry.id === variantId);
  const total = variant ? variant.price_amount + addons.reduce((sum, addon) => sum + addon.price_amount * (quantities[addon.id] ?? 0), 0) : null;
  const inStock = variant?.stock && variant.stock.available_quantity > 0;

  return <div className="product-options">
    {variants.length ? <fieldset><legend>Choose your option</legend><div className="variant-options">{variants.map((entry) => <label className="variant-option" key={entry.id}><input type="radio" name="variant" value={entry.id} checked={entry.id === variantId} onChange={() => setVariantId(entry.id)} /><span>{entry.name}</span><strong>{price(entry.price_amount)}</strong></label>)}</div></fieldset> : <p className="inline-notice">Product options are not available yet.</p>}
    {addons.length > 0 && <fieldset className="addon-options"><legend>Make it your own <span>Optional</span></legend>{addons.map((addon) => <div className="addon-option" key={addon.id}><label htmlFor={`addon-${addon.id}`}>{addon.name}<span>+ {price(addon.price_amount)} each</span></label><input id={`addon-${addon.id}`} type="number" inputMode="numeric" min={0} max={addon.max_quantity} step={1} value={quantities[addon.id] ?? 0} aria-label={`${addon.name} quantity`} onChange={(event) => { const value = Number(event.target.value); setQuantities((previous) => ({ ...previous, [addon.id]: Math.min(addon.max_quantity, Math.max(0, Math.floor(Number.isFinite(value) ? value : 0))) })); }} /></div>)}</fieldset>}
    <div className="selection-total"><div><p>Selected total</p><strong aria-live="polite">{total === null ? "—" : price(total)}</strong></div><span className={`availability ${inStock ? "available" : ""}`}>{!variant ? "No option selected" : !variant.stock ? "Availability unconfirmed" : inStock ? "Currently available" : "Currently out of stock"}</span></div>
    <Button disabled className="w-full" aria-describedby="ordering-note"><Icon name="bag" /> Online ordering coming soon</Button>
    <p id="ordering-note" className="field-hint">Browse and choose your options for now. Cart and checkout will be available in a future release. Final pricing and availability will be confirmed by the server.</p>
  </div>;
}
