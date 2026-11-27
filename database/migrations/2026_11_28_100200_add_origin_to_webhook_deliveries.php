<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a legacy webhook delivery came from (bulk gate). Used only to pick its queue
 * (WEBHOOKS_BULK_QUEUE); never part of the payload, which stays exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            if (! Schema::hasColumn('webhook_deliveries', 'origin')) {
                $table->string('origin', 20)->nullable();
            }
            if (! Schema::hasColumn('webhook_deliveries', 'bulk_batch_id')) {
                $table->string('bulk_batch_id', 36)->nullable();
                $table->index('bulk_batch_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('webhook_deliveries', 'bulk_batch_id')) {
                $table->dropIndex(['bulk_batch_id']);
                $table->dropColumn('bulk_batch_id');
            }
            if (Schema::hasColumn('webhook_deliveries', 'origin')) {
                $table->dropColumn('origin');
            }
        });
    }
};
