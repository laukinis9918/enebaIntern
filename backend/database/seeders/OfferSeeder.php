<?php

namespace Database\Seeders;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Database\Seeder;

class OfferSeeder extends Seeder
{
    public function run(): void
    {
        $offers = [
            ['astral-echoes', 'northstar-games', 'GLOBAL', 2499],
            ['astral-echoes', 'pixel-harbor', 'EU', 2199],
            ['astral-echoes', 'copper-owl-market', 'US', 2699],
            ['iron-harbor', 'pixel-harbor', 'GLOBAL', 3999],
            ['iron-harbor', 'blue-comet-shop', 'UK', 3499],
            ['iron-harbor', 'northstar-games', 'EU', 3799],
            ['pixel-frontier', 'copper-owl-market', 'GLOBAL', 1599],
            ['pixel-frontier', 'northstar-games', 'US', 1499],
            ['pixel-frontier', 'blue-comet-shop', 'EU', 1799],
            ['moonlit-circuit', 'blue-comet-shop', 'GLOBAL', 4999],
            ['moonlit-circuit', 'pixel-harbor', 'EU', 4599],
            ['wildwood-tactics', 'northstar-games', 'GLOBAL', 1999],
            ['wildwood-tactics', 'copper-owl-market', 'UK', 1699],
            ['neon-drift', 'pixel-harbor', 'GLOBAL', 2999],
            ['neon-drift', 'blue-comet-shop', 'US', 2799],
            ['frostbound-saga', 'copper-owl-market', 'GLOBAL', 5499],
            ['frostbound-saga', 'northstar-games', 'EU', 5199],
            ['starfall-protocol', 'blue-comet-shop', 'GLOBAL', 1299],
            ['starfall-protocol', 'pixel-harbor', 'EU', 1199],
            ['pocket-orchard', 'northstar-games', 'GLOBAL', 999],
            ['pocket-orchard', 'copper-owl-market', 'US', 899],
            ['emberfall', 'pixel-harbor', 'GLOBAL', 3499],
            ['emberfall', 'blue-comet-shop', 'UK', 3199],
            ['glasswing-valley', 'copper-owl-market', 'GLOBAL', 1899],
            ['glasswing-valley', 'northstar-games', 'EU', 1749],
            ['deep-signal', 'blue-comet-shop', 'GLOBAL', 2299],
            ['deep-signal', 'pixel-harbor', 'US', 2099],
        ];

        foreach ($offers as [$productSlug, $sellerSlug, $region, $priceMinor]) {
            $product = Product::where('slug', $productSlug)->firstOrFail();
            $seller = Seller::where('slug', $sellerSlug)->firstOrFail();

            Offer::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'seller_id' => $seller->id,
                    'region' => $region,
                    'currency' => 'USD',
                ],
                [
                    'price_minor' => $priceMinor,
                    'status' => 'active',
                ],
            );
        }
    }
}
