<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_only_returns_active_products_with_active_seller_offers(): void
    {
        $visible = $this->createProduct('Astral Echoes', 'astral-echoes');
        $archived = $this->createProduct('Archived Game', 'archived-game', status: 'archived');
        $withoutOffers = $this->createProduct('No Offers', 'no-offers');
        $inactiveOfferProduct = $this->createProduct('Inactive Offer', 'inactive-offer');

        $this->createOffer($visible);
        $this->createOffer($inactiveOfferProduct, status: 'inactive');

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'astral-echoes')
            ->assertJsonPath('data.0.minimum_price_minor', 2500)
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.offers')
            ->assertJsonMissingPath('data.0.keys');

        $this->assertDatabaseHas('products', ['id' => $archived->id]);
        $this->assertDatabaseHas('products', ['id' => $withoutOffers->id]);
    }

    public function test_search_finds_a_misspelled_query_and_ranks_the_closest_title_first(): void
    {
        $closest = $this->createProduct('Cyberpunk 2077', 'cyberpunk-2077');
        $lessSimilar = $this->createProduct('Cyberpunk 2077 Deluxe', 'cyberpunk-2077-deluxe');
        $this->createOffer($closest);
        $this->createOffer($lessSimilar, priceMinor: 3000);

        $this->getJson('/api/products?q=cyberpnuk%202077')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'cyberpunk-2077')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_platform_region_and_price_filters_apply_to_matching_offers(): void
    {
        $pcProduct = $this->createProduct('Pixel Frontier', 'pixel-frontier', platform: 'pc');
        $xboxProduct = $this->createProduct('Iron Harbor', 'iron-harbor', platform: 'xbox');
        $seller = $this->createSeller('northstar-games');

        $this->createOffer($pcProduct, $seller, 'EU', 1200);
        $this->createOffer($pcProduct, $this->createSeller('pixel-harbor'), 'GLOBAL', 900);
        $this->createOffer($xboxProduct, $seller, 'EU', 1100);

        $this->getJson('/api/products?platform=pc&region=eu&min_price=10.00&max_price=15.00&sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'pixel-frontier')
            ->assertJsonPath('data.0.minimum_price_minor', 1200)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_price_sorting_and_pagination_are_reflected_in_the_resource_response(): void
    {
        $this->createListedProduct('Middle Price', 'middle-price', 2000);
        $this->createListedProduct('Lowest Price', 'lowest-price', 1000);
        $this->createListedProduct('Highest Price', 'highest-price', 3000);

        $this->getJson('/api/products?sort=price_asc&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'middle-price')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('links.next', fn ($link) => str_contains($link, 'page=3'));
    }

    public function test_product_detail_includes_active_offers_from_multiple_sellers_and_regions(): void
    {
        $product = $this->createProduct('Moonlit Circuit', 'moonlit-circuit', platform: 'playstation');
        $this->createOffer($product, $this->createSeller('northstar-games'), 'US', 4999);
        $this->createOffer($product, $this->createSeller('pixel-harbor'), 'EU', 4599);
        $this->createOffer($product, $this->createSeller('inactive-seller', status: 'inactive'), 'GLOBAL', 3000);

        $this->getJson('/api/products/moonlit-circuit')
            ->assertOk()
            ->assertJsonPath('data.slug', 'moonlit-circuit')
            ->assertJsonPath('data.platform', 'playstation')
            ->assertJsonCount(2, 'data.offers')
            ->assertJsonPath('data.offers.0.seller.slug', 'pixel-harbor')
            ->assertJsonPath('data.offers.0.region', 'EU')
            ->assertJsonMissingPath('data.offers.0.key_id');
    }

    public function test_invalid_price_range_is_rejected(): void
    {
        $this->getJson('/api/products?min_price=20.00&max_price=10.00')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('min_price');
    }

    private function createListedProduct(string $name, string $slug, int $priceMinor): Product
    {
        $product = $this->createProduct($name, $slug);
        $this->createOffer($product, priceMinor: $priceMinor);

        return $product;
    }

    private function createProduct(
        string $name,
        string $slug,
        string $platform = 'pc',
        string $status = 'active',
    ): Product {
        return Product::create([
            'name' => $name,
            'slug' => $slug,
            'platform' => $platform,
            'description' => $name.' description.',
            'status' => $status,
        ]);
    }

    private function createSeller(string $slug = 'seller', string $status = 'active'): Seller
    {
        return Seller::create([
            'name' => str($slug)->replace('-', ' ')->title()->toString(),
            'slug' => $slug,
            'status' => $status,
        ]);
    }

    private function createOffer(
        Product $product,
        ?Seller $seller = null,
        string $region = 'GLOBAL',
        int $priceMinor = 2500,
        string $status = 'active',
    ): Offer {
        $seller ??= $this->createSeller('seller-'.Str::uuid());

        return Offer::create([
            'product_id' => $product->id,
            'seller_id' => $seller->id,
            'price_minor' => $priceMinor,
            'currency' => 'USD',
            'region' => $region,
            'status' => $status,
        ]);
    }
}
