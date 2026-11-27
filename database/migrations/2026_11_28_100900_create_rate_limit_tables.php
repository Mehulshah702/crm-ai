<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API / MCP rate limiting (bulk gate, part 6): token buckets (used when RATE_LIMIT_STORE is
 * "database") and a daily count of calls that hit the limit per company.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rate_limit_buckets')) {
            Schema::create('rate_limit_buckets', function (Blueprint $table) {
                $table->string('key', 120)->primary();             // "live:12", "bulk:12"
                $table->decimal('tokens', 12, 4);
                $table->dateTime('updated_at', 6);
            });
        }
        if (! Schema::hasTable('rate_limit_hits')) {
            Schema::create('rate_limit_hits', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('company_id');
                $table->date('day');
                $table->string('bucket', 10);                       // live | bulk
                $table->unsignedInteger('refused')->default(0);     // 429s sent (enforce mode)
                $table->unsignedInteger('observed')->default(0);    // would have been 429 (observe mode)
                $table->timestamps();

                $table->unique(['company_id', 'day', 'bucket']);
                $table->index('day');                               // health screen, clean-up
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_limit_hits');
        Schema::dropIfExists('rate_limit_buckets');
    }
};
