<?php

namespace App\Http\Controllers\Api;

use App\Domain\Catalog\Services\CatalogService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ProductIndexRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogController extends Controller
{
    public function categories(CatalogService $catalogService): AnonymousResourceCollection
    {
        return CategoryResource::collection($catalogService->categories());
    }

    public function index(ProductIndexRequest $request, CatalogService $catalogService): AnonymousResourceCollection
    {
        return ProductResource::collection($catalogService->products($request->validated()));
    }

    public function show(string $slug, CatalogService $catalogService): ProductResource
    {
        return new ProductResource($catalogService->productBySlug($slug));
    }
}
