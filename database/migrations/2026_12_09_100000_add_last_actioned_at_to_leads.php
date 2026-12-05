<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a team member last did something on the lead (actioned_at is the
 * first time). The board shows a lead orange only while this is within the
 * last 12 hours. See App\Services\LeadActioned.
 *
 * Backfilled from the latest timeline entry a user wrote (other than creating
 * the lead), note or call report.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'last_actioned_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->timestamp('last_actioned_at')->nullable();
            });
        }

        $sources = [
            DB::table('lead_histories')->whereNotNull('user_id')->where('action', '!=', 'created')
                ->selectRaw('lead_id, MAX(created_at) AS at')->groupBy('lead_id'),
            DB::table('notes')->whereNotNull('lead_id')->whereNotNull('created_by')
                ->selectRaw('lead_id, MAX(created_at) AS at')->groupBy('lead_id'),
            DB::table('call_reports')
                ->selectRaw('lead_id, MAX(created_at) AS at')->groupBy('lead_id'),
        ];

        foreach ($sources as $source) {
            foreach ($source->cursor() as $row) {
                if (! $row->lead_id || ! $row->at) {
                    continue;
                }
                DB::table('leads')->where('id', $row->lead_id)
                    ->where(fn ($q) => $q->whereNull('last_actioned_at')->orWhere('last_actioned_at', '<', $row->at))
                    ->update(['last_actioned_at' => $row->at]);
            }
        }

        // Anything already marked as worked has at least that time.
        DB::table('leads')->whereNull('last_actioned_at')->whereNotNull('actioned_at')
            ->update(['last_actioned_at' => DB::raw('actioned_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'last_actioned_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('last_actioned_at');
            });
        }
    }
};
