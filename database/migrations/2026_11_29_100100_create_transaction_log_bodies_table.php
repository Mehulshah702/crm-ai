<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The headers and bodies of a transaction_logs row (already masked). Purged sooner than the row itself. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_log_bodies')) {
            return;
        }

        Schema::create('transaction_log_bodies', function (Blueprint $table) {
            $table->unsignedBigInteger('log_id')->primary();
            $table->text('request_query')->nullable();
            $table->text('request_headers')->nullable();
            $table->mediumText('request_body')->nullable();
            $table->boolean('request_truncated')->default(false);
            $table->text('response_headers')->nullable();
            $table->mediumText('response_body')->nullable();
            $table->boolean('response_truncated')->default(false);
            $table->mediumText('affected')->nullable();       // json: records this transaction created / changed / deleted
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_log_bodies');
    }
};
