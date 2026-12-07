export interface Category {
  id: number; name: string; slug: string; description: string | null;
  sort_order: number; is_active: boolean;
}
export interface ProductImage {
  id: number; disk: string; path: string; url: string | null;
  alt_text: string | null; sort_order: number; is_primary: boolean;
}
export interface Variant {
  id: number; name: string; sku: string; price_amount: number;
  weight_grams: number | null; is_default: boolean; is_active: boolean;
  stock?: { on_hand_quantity: number; reserved_quantity: number; available_quantity: number } | null;
}
export interface Addon {
  id: number; name: string; price_amount: number; max_quantity: number; is_active: boolean;
}
export interface Product {
  id: number; name: string; slug: string; description: string | null;
  status: string; is_featured: boolean; published_at: string | null;
  category: Category | null; images: ProductImage[]; primary_image: ProductImage | null;
  variants: Variant[]; addons: Addon[];
}
export interface User {
  id: number; name: string; email: string; phone: string | null;
  is_active: boolean; roles?: string[];
}
export interface Envelope<T> { data: T }
export interface AuthEnvelope<T> extends Envelope<T> { success: boolean; message: string }
export interface Page<T> extends Envelope<T[]> {
  links: { first: string; last: string; prev: string | null; next: string | null };
  meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };
}
export interface ProductFilters { search?: string; category_id?: string; page?: number; per_page?: number; featured?: boolean }
export type FieldErrors = Record<string, string[]>;
