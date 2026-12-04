<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Setu-SMS templates get a table of their own, so MSG91's templates (`sms_templates`) and Setu-SMS's never share a row, a screen or a sync again.
 *
 *  - setusms_templates: id, admin_id, name, message, ai_hint ("use this when…": what the AI auto-reply reads to pick it).
 *  - The rows of `sms_templates` whose provider was the old marker "Setu-SMS (employee phones)" are COPIED here with the SAME id (so the template ids
 *    kept on sent SMS, campaigns and AI events still mean the same template), then removed from `sms_templates`. A stage-rule step that pointed at one of
 *    them loses its template (the foreign key nulls it: that step no longer sends anything, see the log line written below).
 *  - sms_templates.ai_hint, added for the AI, is dropped: nothing of MSG91's uses it.
 * Nothing else of MSG91 is touched. down() puts the rows back.
 */
return new class extends Migration
{
    /** The provider name the old design used to mark a Setu-SMS template. Only this migration still knows it. */
    private const LEGACY_PROVIDER = 'Setu-SMS (employee phones)';

    public function up(): void
    {
        if (! Schema::hasTable('setusms_templates')) {
            Schema::create('setusms_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id');
                $t->foreign('admin_id', 'setusms_templates_admin_fk')->references('id')->on('users')->cascadeOnDelete();   // a deleted company takes its templates with it, like MSG91's
                $t->string('name', 255);
                $t->text('message');
                $t->string('ai_hint', 300)->nullable();
                $t->timestamps();
                $t->index(['admin_id', 'name'], 'setusms_templates_company_idx');
            });
        }

        $hasHint = Schema::hasColumn('sms_templates', 'ai_hint');
        $old = DB::table('sms_templates')->where('provider', self::LEGACY_PROVIDER)->get();
        foreach ($old as $r) {
            DB::table('setusms_templates')->updateOrInsert(['id' => $r->id], [
                'admin_id' => $r->admin_id, 'name' => $r->name, 'message' => (string) $r->message,
                'ai_hint' => $hasHint ? ($r->ai_hint ?? null) : null, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ]);
        }
        if ($old->isNotEmpty()) {
            $ids = $old->pluck('id')->all();
            $steps = DB::table('stage_change_rule_steps')->whereIn('sms_template_id', $ids)->get(['id', 'stage_change_rule_id', 'sms_template_id']);
            if ($steps->isNotEmpty()) {
                Log::warning('Setu-SMS templates moved to their own table: these stage-rule SMS steps lose their template and no longer send (rule step id => template id): '
                    .$steps->map(fn ($s) => "{$s->id}=>{$s->sms_template_id}")->implode(', '));
            }
            DB::table('sms_templates')->whereIn('id', $ids)->delete();
        }

        if ($hasHint) {
            Schema::table('sms_templates', function (Blueprint $t) {
                $t->dropColumn('ai_hint');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sms_templates', 'ai_hint')) {
            Schema::table('sms_templates', function (Blueprint $t) {
                $t->string('ai_hint', 300)->nullable()->after('message');
            });
        }
        if (Schema::hasTable('setusms_templates')) {
            foreach (DB::table('setusms_templates')->get() as $r) {
                // keep the id when it is free; a template made on the MSG91 side since then keeps its own
                $row = ['admin_id' => $r->admin_id, 'name' => $r->name, 'provider' => self::LEGACY_PROVIDER, 'template_id' => null, 'message' => $r->message,
                    'ai_hint' => $r->ai_hint, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at];
                if (! DB::table('sms_templates')->where('id', $r->id)->exists()) {
                    $row['id'] = $r->id;
                }
                DB::table('sms_templates')->insert($row);
            }
            Schema::drop('setusms_templates');
        }
    }
};
