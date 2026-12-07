<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status,
            'is_featured' => $this->is_featured,
            'published_at' => $this->published_at?->toISOString(),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'primary_image' => $this->whenLoaded('images', function (): ?ProductImageResource {
                $primaryImage = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

                return $primaryImage === null ? null : new ProductImageResource($primaryImage);
            }),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'addons' => ProductAddonResource::collection($this->whenLoaded('addons')),
        ];
    }
}
