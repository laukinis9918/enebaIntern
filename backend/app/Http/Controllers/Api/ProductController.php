<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Resources\ProductResource;
use App\Services\ProductCatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    public function index(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->catalog->paginate($request->validated()));
    }

    public function show(string $slug): ProductResource
    {
        return new ProductResource($this->catalog->findActiveBySlug($slug));
    }
}
