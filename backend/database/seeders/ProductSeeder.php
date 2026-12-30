<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Astral Echoes', 'slug' => 'astral-echoes', 'platform' => 'steam', 'description' => 'Chart a path through a living constellation in this story-driven space adventure.'],
            ['name' => 'Iron Harbor', 'slug' => 'iron-harbor', 'platform' => 'xbox', 'description' => 'Build a coastal settlement and defend its people through a changing frontier.'],
            ['name' => 'Pixel Frontier', 'slug' => 'pixel-frontier', 'platform' => 'pc', 'description' => 'Explore a hand-crafted world, gather resources, and shape a home beyond the map.'],
            ['name' => 'Moonlit Circuit', 'slug' => 'moonlit-circuit', 'platform' => 'playstation', 'description' => 'Race a collection of precision-built machines beneath a neon night sky.'],
            ['name' => 'Wildwood Tactics', 'slug' => 'wildwood-tactics', 'platform' => 'steam', 'description' => 'Lead a small woodland crew through turn-based tactical encounters.'],
            ['name' => 'Neon Drift', 'slug' => 'neon-drift', 'platform' => 'xbox', 'description' => 'Master high-speed city tracks in a focused arcade driving challenge.'],
            ['name' => 'Frostbound Saga', 'slug' => 'frostbound-saga', 'platform' => 'playstation', 'description' => 'Follow an expedition across a frozen continent and uncover its old mysteries.'],
            ['name' => 'Starfall Protocol', 'slug' => 'starfall-protocol', 'platform' => 'pc', 'description' => 'Coordinate a rescue mission across a remote station after a systems failure.'],
            ['name' => 'Pocket Orchard', 'slug' => 'pocket-orchard', 'platform' => 'steam', 'description' => 'Grow an orchard, meet its neighbors, and make each season your own.'],
            ['name' => 'Emberfall', 'slug' => 'emberfall', 'platform' => 'xbox', 'description' => 'Traverse volcanic islands and restore the beacons that connect them.'],
            ['name' => 'Glasswing Valley', 'slug' => 'glasswing-valley', 'platform' => 'pc', 'description' => 'Search a quiet valley for rare creatures and forgotten paths.'],
            ['name' => 'Deep Signal', 'slug' => 'deep-signal', 'platform' => 'playstation', 'description' => 'Investigate an ocean research outpost through a compact narrative mystery.'],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(['slug' => $product['slug']], $product + ['status' => 'active']);
        }
    }
}
