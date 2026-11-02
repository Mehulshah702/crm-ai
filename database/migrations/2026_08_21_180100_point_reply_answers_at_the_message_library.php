<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Move rule answers and no-match fallbacks onto the shared message library.
 *
 * Text that was typed inline into each rule is lifted into whatsapp_reply_messages
 * and referenced by id, so the same wording is written once. Identical text is
 * de-duplicated per tenant on the way — six rules that all said "Thanks!" end up
 * sharing one library entry rather than creating six.
 *
 * reply_text and fallback_text are deliberately left in place and still read as a
 * fallback by the sender. Dropping them would make this migration the single
 * point of failure for every automated reply in the system; keeping them costs
 * two unused columns and means a bad backfill degrades instead of going silent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_rules', function (Blueprint $table) {
            $table->unsignedBigInteger('reply_message_id')->nullable()->after('reply_template_id');
        });

        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->unsignedBigInteger('fallback_message_id')->nullable()->after('fallback_template_id');
        });

        // admin_id lives on the automation, so rules have to be resolved through it.
        $rules = DB::table('whatsapp_reply_rules as r')
            ->join('whatsapp_reply_automations as a', 'a.id', '=', 'r.whatsapp_reply_automation_id')
            ->whereNotNull('r.reply_text')
            ->where('r.reply_text', '!=', '')
            ->select('r.id', 'r.label', 'r.reply_text', 'a.admin_id')
            ->get();

        foreach ($rules as $rule) {
            DB::table('whatsapp_reply_rules')
                ->where('id', $rule->id)
                ->update(['reply_message_id' => $this->libraryId($rule->admin_id, $rule->reply_text, $rule->label)]);
        }

        $automations = DB::table('whatsapp_reply_automations')
            ->whereNotNull('fallback_text')
            ->where('fallback_text', '!=', '')
            ->select('id', 'name', 'fallback_text', 'admin_id')
            ->get();

        foreach ($automations as $automation) {
            DB::table('whatsapp_reply_automations')
                ->where('id', $automation->id)
                ->update(['fallback_message_id' => $this->libraryId(
                    $automation->admin_id,
                    $automation->fallback_text,
                    $automation->name . ' fallback'
                )]);
        }
    }

    /** An existing library entry with this exact body, or a new one. */
    private function libraryId(int $adminId, string $body, ?string $preferredName): int
    {
        $existing = DB::table('whatsapp_reply_messages')
            ->where('admin_id', $adminId)
            ->where('body', $body)
            ->value('id');

        if ($existing) {
            return $existing;
        }

        // A branch label makes the best name; failing that, the message itself
        // trimmed down, which is at least recognisable in a dropdown.
        $name = trim((string) $preferredName) !== ''
            ? Str::limit(trim($preferredName), 60, '')
            : Str::limit(trim(preg_replace('/\s+/u', ' ', $body) ?? $body), 60, '');

        return DB::table('whatsapp_reply_messages')->insertGetId([
            'admin_id'   => $adminId,
            'name'       => $name !== '' ? $name : 'Untitled message',
            'body'       => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // The inline text was never removed, so nothing needs restoring.
        Schema::table('whatsapp_reply_rules', function (Blueprint $table) {
            $table->dropColumn('reply_message_id');
        });

        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->dropColumn('fallback_message_id');
        });
    }
};
