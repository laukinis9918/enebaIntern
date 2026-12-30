<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCatalogService
{
    public function paginate(array $filters): LengthAwarePaginator
    {
        $minimumPrice = isset($filters['min_price'])
            ? (int) round((float) $filters['min_price'] * 100)
            : null;
        $maximumPrice = isset($filters['max_price'])
            ? (int) round((float) $filters['max_price'] * 100)
            : null;
        $region = isset($filters['region']) ? strtoupper($filters['region']) : null;

        $offerFilter = function (Builder $query) use ($minimumPrice, $maximumPrice, $region): void {
            $query->active()
                ->whereHas('seller', fn (Builder $seller) => $seller->active())
                ->when($region, fn (Builder $offers) => $offers->where('region', $region))
                ->when($minimumPrice !== null, fn (Builder $offers) => $offers->where('price_minor', '>=', $minimumPrice))
                ->when($maximumPrice !== null, fn (Builder $offers) => $offers->where('price_minor', '<=', $maximumPrice));
        };

        $products = Product::query()
            ->active()
            ->whereHas('offers', $offerFilter)
            ->withMin(['offers as minimum_price_minor' => $offerFilter], 'price_minor')
            ->addSelect([
                'minimum_price_currency' => Offer::query()
                    ->select('currency')
                    ->active()
                    ->whereColumn('offers.product_id', 'products.id')
                    ->whereHas('seller', fn (Builder $seller) => $seller->active())
                    ->when($region, fn (Builder $offers) => $offers->where('region', $region))
                    ->when($minimumPrice !== null, fn (Builder $offers) => $offers->where('price_minor', '>=', $minimumPrice))
                    ->when($maximumPrice !== null, fn (Builder $offers) => $offers->where('price_minor', '<=', $maximumPrice))
                    ->orderBy('price_minor')
                    ->orderBy('id')
                    ->limit(1),
            ])
            ->when(isset($filters['platform']), fn (Builder $query) => $query->where('platform', strtolower($filters['platform'])));

        $term = trim($filters['q'] ?? '');

        if ($term !== '') {
            $products->where(function (Builder $query) use ($term): void {
                if (mb_strlen($term) < 4) {
                    $length = mb_strlen($term);
                    $query->whereRaw('left(lower(products.name), ?) = lower(?)', [$length, $term])
                        ->orWhereRaw('left(lower(products.slug), ?) = lower(?)', [$length, $term]);

                    return;
                }

                $query->whereRaw('lower(products.name) % lower(?)', [$term])
                    ->orWhereRaw('lower(products.slug) % lower(?)', [$term])
                    ->orWhereRaw('lower(products.name) LIKE lower(?)', [$term.'%'])
                    ->orWhereRaw('lower(products.slug) LIKE lower(?)', [$term.'%']);
            });
        }

        $sort = $filters['sort'] ?? ($term !== '' ? 'relevance' : 'newest');

        if ($sort === 'relevance') {
            $products->orderByRaw(
                'CASE WHEN lower(products.name) = lower(?) OR lower(products.slug) = lower(?) THEN 2 '.
                'WHEN lower(products.name) LIKE lower(?) OR lower(products.slug) LIKE lower(?) THEN 1 ELSE 0 END DESC',
                [$term, $term, $term.'%', $term.'%'],
            )->orderByRaw(
                'GREATEST(similarity(lower(products.name), lower(?)), similarity(lower(products.slug), lower(?))) DESC',
                [$term, $term],
            );
        } elseif ($sort === 'price_asc') {
            $products->orderBy('minimum_price_minor')->orderBy('id');
        } elseif ($sort === 'price_desc') {
            $products->orderByDesc('minimum_price_minor')->orderBy('id');
        } elseif ($sort === 'name') {
            $products->orderByRaw('lower(products.name) ASC')->orderBy('id');
        } else {
            $products->orderByDesc('products.created_at')->orderByDesc('products.id');
        }

        return $products
            ->paginate($filters['per_page'] ?? 12)
            ->withQueryString();
    }

    public function findActiveBySlug(string $slug): Product
    {
        return Product::query()
            ->active()
            ->where('slug', $slug)
            ->whereHas('offers', function (Builder $query): void {
                $query->active()->whereHas('seller', fn (Builder $seller) => $seller->active());
            })
            ->with([
                'offers' => function (HasMany $query): void {
                    $query->active()
                        ->whereHas('seller', fn (Builder $seller) => $seller->active())
                        ->with('seller')
                        ->orderBy('price_minor')
                        ->orderBy('id');
                },
            ])
            ->firstOrFail();
    }
}
