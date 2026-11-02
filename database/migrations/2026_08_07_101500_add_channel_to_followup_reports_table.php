<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widens followup_reports into the single place every lead report lives.
 *
 * Until now a report could only exist as the outcome of a completed followup,
 * so the channel (call / whatsapp) and the moment it happened were only
 * knowable by joining back to the followup. A report can now also be logged
 * straight against the lead with no followup behind it, so those two facts
 * move onto the report itself and the followup link becomes optional. That
 * keeps one query — "reports for this lead" — able to answer for all of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('followup_reports', function (Blueprint $table) {
            $table->dropForeign(['followup_id']);
        });

        // ->change() needs doctrine/dbal, which this project does not carry.
        DB::statement('ALTER TABLE `followup_reports` MODIFY `followup_id` BIGINT UNSIGNED NULL');

        Schema::table('followup_reports', function (Blueprint $table) {
            $table->foreign('followup_id')->references('id')->on('followups')->cascadeOnDelete();

            // call | whatsapp — how the conversation actually happened.
            $table->string('channel', 20)->nullable()->after('outcome_type')->index();
            // followup | manual — whether a followup produced it or a user logged it directly.
            $table->string('source', 20)->default('followup')->after('channel')->index();
            // When the interaction happened, which for a manual report is a date
            // the user picks and may sit before created_at.
            $table->dateTime('reported_at')->nullable()->after('report_note')->index();
        });

        // Backfill so historical rows answer the same questions as new ones.
        DB::statement('
            UPDATE `followup_reports` r
            INNER JOIN `followups` f ON f.id = r.followup_id
            SET r.channel = f.type
            WHERE r.channel IS NULL
        ');
        DB::statement('UPDATE `followup_reports` SET `reported_at` = `created_at` WHERE `reported_at` IS NULL');
    }

    public function down(): void
    {
        // Standalone reports only exist because of this migration, so they go
        // with it — otherwise followup_id could not be made required again.
        DB::table('followup_reports')->whereNull('followup_id')->delete();

        Schema::table('followup_reports', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropIndex(['source']);
            $table->dropIndex(['reported_at']);
            $table->dropColumn(['channel', 'source', 'reported_at']);
            $table->dropForeign(['followup_id']);
        });

        DB::statement('ALTER TABLE `followup_reports` MODIFY `followup_id` BIGINT UNSIGNED NOT NULL');

        Schema::table('followup_reports', function (Blueprint $table) {
            $table->foreign('followup_id')->references('id')->on('followups')->cascadeOnDelete();
        });
    }
};
