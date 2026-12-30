<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('The catalog schema requires PostgreSQL with the pg_trgm extension.');
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status')->default('active')->index();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('platform', 32)->index();
            $table->text('description')->nullable();
            $table->text('image_url')->nullable();
            $table->string('status')->default('active')->index();
            $table->timestamps();
        });

        DB::statement(
            "CREATE INDEX products_active_name_trgm_idx ON products USING gin (lower(name) gin_trgm_ops) WHERE status = 'active'",
        );
        DB::statement(
            "CREATE INDEX products_active_slug_trgm_idx ON products USING gin (lower(slug) gin_trgm_ops) WHERE status = 'active'",
        );

        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3)->default('USD');
            $table->string('region', 16)->default('GLOBAL');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->index(['product_id', 'status', 'region', 'price_minor']);
            $table->index(['seller_id', 'status']);
        });

        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_price_nonnegative CHECK (price_minor >= 0)');
        DB::statement(
            "CREATE UNIQUE INDEX offers_active_product_seller_region_currency_idx ON offers (product_id, seller_id, region, currency) WHERE status = 'active'",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('sellers');
    }
};
