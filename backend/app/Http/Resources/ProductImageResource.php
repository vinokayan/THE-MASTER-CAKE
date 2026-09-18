<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ProductImageResource extends JsonResource
{
    /** @var list<string> */
    private const PUBLIC_MEDIA_DISKS = ['public'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'disk' => $this->disk,
            'path' => $this->path,
            'url' => $this->publicUrl(),
            'alt_text' => $this->alt_text,
            'sort_order' => $this->sort_order,
            'is_primary' => $this->is_primary,
        ];
    }

    private function publicUrl(): ?string
    {
        $disk = trim((string) $this->disk);
        $path = ltrim(trim((string) $this->path), '/');

        if ($path === '' || ! in_array($disk, self::PUBLIC_MEDIA_DISKS, true)) {
            return null;
        }

        return Storage::disk($disk)->url($path);
    }
}
