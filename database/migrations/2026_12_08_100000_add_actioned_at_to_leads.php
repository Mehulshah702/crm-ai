<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a team member first did something on the lead (note, call, follow-up,
 * reminder, stage move, message …). Null = fresh lead nobody has worked yet:
 * the board shows it yellow; once set, orange. See App\Services\LeadActioned.
 *
 * Existing leads are backfilled from what people already did on them: the
 * first timeline entry a user wrote (other than creating the lead), note or
 * call report.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'actioned_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->timestamp('actioned_at')->nullable();
            });
        }

        $sources = [
            DB::table('lead_histories')->whereNotNull('user_id')->where('action', '!=', 'created')
                ->selectRaw('lead_id, MIN(created_at) AS at')->groupBy('lead_id'),
            DB::table('notes')->whereNotNull('lead_id')->whereNotNull('created_by')
                ->selectRaw('lead_id, MIN(created_at) AS at')->groupBy('lead_id'),
            DB::table('call_reports')
                ->selectRaw('lead_id, MIN(created_at) AS at')->groupBy('lead_id'),
        ];

        foreach ($sources as $source) {
            foreach ($source->cursor() as $row) {
                if (! $row->lead_id || ! $row->at) {
                    continue;
                }
                DB::table('leads')->where('id', $row->lead_id)
                    ->where(fn ($q) => $q->whereNull('actioned_at')->orWhere('actioned_at', '>', $row->at))
                    ->update(['actioned_at' => $row->at]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'actioned_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('actioned_at');
            });
        }
    }
};
