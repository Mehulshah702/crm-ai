<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vacation mode for a pipeline.
 *
 * A paused pipeline stops producing follow-up work: the nightly maintenance
 * job leaves its follow-ups untouched (so nothing rolls into `missed` and
 * nothing gets re-cloned each night), and leads entering a stage do not get a
 * follow-up ladder built for them. The flag is read on the hot path of the
 * nightly sweep, hence the index — the sweep asks "which pipelines are paused"
 * once per run, and the answer is almost always an empty set.
 *
 * The flag lives here rather than being derived from an open pipeline_vacations
 * row so that every guard is a single boolean read with no join.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pipelines', function (Blueprint $table) {
            $table->boolean('is_paused')->default(false)->after('is_master')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pipelines', function (Blueprint $table) {
            $table->dropIndex(['is_paused']);
            $table->dropColumn('is_paused');
        });
    }
};
