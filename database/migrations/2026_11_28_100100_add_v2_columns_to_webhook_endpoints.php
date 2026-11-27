<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks v2 settings per endpoint (bulk gate). The defaults are exactly today's
 * behaviour: api_version 1 = the legacy format and delivery, untouched.
 */
return new class extends Migration
{
    private const COLUMNS = ['api_version', 'delivery_mode', 'batch_interval_seconds', 'batch_max', 'bulk_events', 'signature_scheme'];

    public function up(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $table) {
            if (! Schema::hasColumn('webhook_endpoints', 'api_version')) {
                $table->unsignedTinyInteger('api_version')->default(1);          // 1 = legacy, 2 = v2
                $table->string('delivery_mode', 10)->default('single');           // single | batch
                $table->unsignedSmallInteger('batch_interval_seconds')->default(10); // 5..30
                $table->unsignedSmallInteger('batch_max')->default(50);           // 1..50
                $table->string('bulk_events', 12)->default('per_record');         // per_record | summary
                $table->string('signature_scheme', 10)->default('legacy');        // legacy | v2
                $table->index(['admin_id', 'api_version', 'is_active']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $table) {
            if (Schema::hasColumn('webhook_endpoints', 'api_version')) {
                $table->dropIndex(['admin_id', 'api_version', 'is_active']);
                $table->dropColumn(self::COLUMNS);
            }
        });
    }
};
