<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Let products and categories remember where a sync brought them from.
 *
 * A synced row is identified by (source, remote id) — never by name — so a
 * rename on either side survives, and a product missing from the next response
 * can be recognised as deleted upstream.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('product_api_source_id')->nullable()->after('admin_id');
            $table->unsignedBigInteger('external_id')->nullable()->after('product_api_source_id');
            $table->timestamp('synced_at')->nullable()->after('external_id');

            $table->foreign('product_api_source_id')
                ->references('id')->on('product_api_sources')
                ->nullOnDelete();
            $table->unique(['product_api_source_id', 'external_id'], 'products_source_external_unique');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedBigInteger('product_api_source_id')->nullable()->after('admin_id');
            $table->unsignedBigInteger('external_id')->nullable()->after('product_api_source_id');

            $table->foreign('product_api_source_id')
                ->references('id')->on('product_api_sources')
                ->nullOnDelete();
            $table->unique(['product_api_source_id', 'external_id'], 'categories_source_external_unique');
        });

        // SKUs are per-tenant everywhere in the app (see ProductRequest), but the
        // table still carried a global unique index. Two admins syncing the same
        // catalogue would collide on it, so scope the index the way the app reads it.
        try {
            Schema::table('products', function (Blueprint $table) {
                $table->dropUnique('products_sku_unique');
            });
        } catch (\Throwable $e) {
            // Index already absent — nothing to undo.
        }

        Schema::table('products', function (Blueprint $table) {
            $table->unique(['admin_id', 'sku'], 'products_admin_sku_unique');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_admin_sku_unique');
            $table->dropUnique('products_source_external_unique');
            $table->dropForeign(['product_api_source_id']);
            $table->dropColumn(['product_api_source_id', 'external_id', 'synced_at']);
            $table->unique('sku', 'products_sku_unique');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_source_external_unique');
            $table->dropForeign(['product_api_source_id']);
            $table->dropColumn(['product_api_source_id', 'external_id']);
        });
    }
};
