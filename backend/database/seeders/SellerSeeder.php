<?php

namespace Database\Seeders;

use App\Models\Seller;
use Illuminate\Database\Seeder;

class SellerSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Northstar Games', 'slug' => 'northstar-games'],
            ['name' => 'Pixel Harbor', 'slug' => 'pixel-harbor'],
            ['name' => 'Copper Owl Market', 'slug' => 'copper-owl-market'],
            ['name' => 'Blue Comet Shop', 'slug' => 'blue-comet-shop'],
        ] as $seller) {
            Seller::updateOrCreate(['slug' => $seller['slug']], $seller + ['status' => 'active']);
        }
    }
}
