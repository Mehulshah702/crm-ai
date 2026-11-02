<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only class that reads/writes SetuCRM's own tables (leads, contacts,
 * phones, timeline). Table/column names come from config/walite.php.
 * Every lookup is scoped to one company (admin_id).
 */
class CrmBridge
{
    public static function digits(?string $v): string
    {
        return preg_replace('/\D+/', '', (string) $v);
    }

    /** Last N digits used for matching numbers saved in different formats. */
    public static function phoneKey(?string $v): ?string
    {
        $d = self::digits($v);
        $n = (int) config('walite.match_digits', 10);

        return strlen($d) >= 7 ? substr($d, -$n) : null;
    }

    /** Number in international format for sending (adds the default country code to local numbers). */
    public static function international(?string $v): ?string
    {
        $d = ltrim(self::digits($v), '0');
        if ($d === '') {
            return null;
        }
        if (strlen($d) <= (int) config('walite.match_digits', 10)) {
            $d = config('walite.default_country_code', '91').$d;
        }

        return $d;
    }

    protected static function cfg(string $key, $default = null)
    {
        return config('walite.crm.'.$key, $default);
    }

    protected static function tenant(): string
    {
        return self::cfg('tenant_column', 'admin_id');
    }

    /** SQL giving the last N digits of a phone column (strips spaces, dashes, +, brackets, dots). */
    protected static function keyExpr(string $column): string
    {
        $expr = DB::getQueryGrammar()->wrap($column);
        foreach ([' ', '-', '+', '(', ')', '.'] as $ch) {
            $expr = "REPLACE($expr, '$ch', '')";
        }
        $n = (int) config('walite.match_digits', 10);

        return "RIGHT($expr, $n)";
    }

    protected static function leadsQuery(int $adminId)
    {
        $t = self::cfg('leads_table');

        return DB::table($t)->where($t.'.'.self::tenant(), $adminId)->whereNull($t.'.deleted_at');
    }

    /** Contact ids in this company whose saved numbers match. */
    public static function contactIdsForPhone(string $phoneKey, int $adminId): array
    {
        $ct = self::cfg('contacts_table');
        $pt = self::cfg('phones_table');
        $fk = self::cfg('phones_contact_column');

        return DB::table($pt)
            ->join($ct, "$ct.id", '=', "$pt.$fk")
            ->where("$ct.".self::tenant(), $adminId)
            ->whereNull("$ct.deleted_at")
            ->whereRaw(self::keyExpr("$pt.".self::cfg('phones_number_column')).' = ?', [$phoneKey])
            ->limit(50)
            ->pluck("$ct.id")->unique()->values()->all();
    }

    /**
     * Best lead for a number: the lead in the account's pipeline first, then one
     * assigned to the account's employee, then the most recently updated.
     */
    public static function findLeadForPhone(string $phoneKey, WaLiteAccount $account): ?object
    {
        try {
            $contactIds = self::contactIdsForPhone($phoneKey, (int) $account->admin_id);
            if (! $contactIds) {
                return null;
            }
            $q = self::leadsQuery((int) $account->admin_id)->whereIn(self::cfg('lead_contact_column'), $contactIds);
            $g = DB::getQueryGrammar();
            if ($account->pipeline_id) {
                $q->orderByRaw($g->wrap(self::cfg('lead_pipeline_column')).' = ? DESC', [$account->pipeline_id]);
            }
            if ($account->user_id) {
                $q->orderByRaw($g->wrap(self::cfg('lead_assigned_column')).' = ? DESC', [$account->user_id]);
            }

            return $q->orderByDesc('updated_at')->orderByDesc('id')->first();
        } catch (\Throwable $e) {
            Log::warning('[WaLite] lead lookup failed: '.$e->getMessage());

            return null;
        }
    }

    public static function lead($leadId, ?int $adminId = null): ?object
    {
        try {
            $q = DB::table(self::cfg('leads_table'))->where('id', $leadId)->whereNull('deleted_at');
            if ($adminId) {
                $q->where(self::tenant(), $adminId);
            }

            return $q->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** All saved numbers of the lead's contact, raw. */
    protected static function phonesForLead(object $lead): array
    {
        $contactId = $lead->{self::cfg('lead_contact_column')} ?? null;
        if (! $contactId) {
            return [];
        }

        return DB::table(self::cfg('phones_table'))
            ->where(self::cfg('phones_contact_column'), $contactId)
            ->orderByRaw('company_id IS NOT NULL')   // the contact's own numbers before company numbers
            ->orderBy('id')
            ->pluck(self::cfg('phones_number_column'))->all();
    }

    public static function phoneKeysForLead($leadId): array
    {
        $lead = self::lead($leadId);

        return $lead ? array_values(array_unique(array_filter(array_map([self::class, 'phoneKey'], self::phonesForLead($lead))))) : [];
    }

    /** First usable international number for a lead, for starting a new chat. */
    public static function primaryPhoneForLead($leadId): ?string
    {
        $lead = self::lead($leadId);
        foreach ($lead ? self::phonesForLead($lead) : [] as $p) {
            if (self::phoneKey($p)) {
                return self::international($p);
            }
        }

        return null;
    }

    public static function leadTitle(?object $lead): string
    {
        return $lead ? (string) ($lead->{self::cfg('lead_name_column')} ?? ('Lead #'.$lead->id)) : '';
    }

    public static function leadUrl(?object $lead): ?string
    {
        if (! $lead) {
            return null;
        }

        return url(strtr(self::cfg('lead_url'), [
            '{id}' => $lead->id,
            '{pipeline_id}' => $lead->{self::cfg('lead_pipeline_column')} ?? '',
        ]));
    }

    /** Lead search for "Link to lead": lead title, contact name, phone or lead id. */
    public static function searchLeads(string $term, int $adminId, int $limit = 15): array
    {
        $t = self::cfg('leads_table');
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        try {
            $q = self::leadsQuery($adminId)->select("$t.*")->where(function ($w) use ($t, $term, $adminId) {
                if (ctype_digit($term) && strlen($term) < 7) {
                    $w->orWhere("$t.id", (int) $term);
                }
                $w->orWhere("$t.".self::cfg('lead_name_column'), 'like', '%'.$term.'%');
                $key = self::phoneKey($term);
                $contactIds = $key
                    ? self::contactIdsForPhone($key, $adminId)
                    : DB::table(self::cfg('contacts_table'))->where(self::tenant(), $adminId)
                        ->where(self::cfg('contact_name_column'), 'like', '%'.$term.'%')->limit(50)->pluck('id')->all();
                if ($contactIds) {
                    $w->orWhereIn("$t.".self::cfg('lead_contact_column'), $contactIds);
                }
            });
            $rows = $q->orderByDesc("$t.id")->limit($limit)->get();
        } catch (\Throwable $e) {
            Log::warning('[WaLite] lead search failed: '.$e->getMessage());

            return [];
        }

        return $rows->map(fn ($l) => ['id' => $l->id, 'title' => self::leadTitle($l), 'url' => self::leadUrl($l)])->all();
    }

    /** First stage of a pipeline (lowest position). */
    protected static function firstStageId($pipelineId): ?int
    {
        $id = DB::table(self::cfg('stages_table'))->where(self::cfg('stage_pipeline_column'), $pipelineId)
            ->orderBy('position')->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }

    /** Create contact + phone + lead for an unknown number (when auto_create_leads is on). */
    public static function createLead(WaLiteAccount $account, string $phone, ?string $name): ?object
    {
        if (! config('walite.auto_create_leads') || ! $account->pipeline_id) {
            return null;
        }
        $stageId = $account->new_lead_stage_id ?: self::firstStageId($account->pipeline_id);
        if (! $stageId) {
            Log::warning("[WaLite] pipeline {$account->pipeline_id} has no stages; lead not created");

            return null;
        }
        $now = now();
        $name = trim((string) $name) !== '' ? trim($name) : '+'.$phone;
        $owner = $account->user_id ?: $account->admin_id;

        try {
            return DB::transaction(function () use ($account, $phone, $name, $now, $owner, $stageId) {
                $contactId = DB::table(self::cfg('contacts_table'))->insertGetId([
                    self::cfg('contact_name_column') => $name,
                    'created_by' => $owner,
                    'responsible_to' => $account->user_id,
                    self::tenant() => $account->admin_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table(self::cfg('phones_table'))->insert([
                    self::cfg('phones_contact_column') => $contactId,
                    self::cfg('phones_number_column') => '+'.$phone,
                    'type' => 'Personal',   // enum('Personal','Work','Other')
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $leadId = DB::table(self::cfg('leads_table'))->insertGetId([
                    self::cfg('lead_name_column') => $name.config('walite.lead_title_suffix', ' Lead'),
                    self::cfg('lead_contact_column') => $contactId,
                    self::cfg('lead_pipeline_column') => $account->pipeline_id,
                    self::cfg('lead_stage_column') => $stageId,
                    self::cfg('lead_assigned_column') => $account->user_id,
                    self::tenant() => $account->admin_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('walite_lead_origins')->insert([
                    'lead_id' => $leadId,
                    'admin_id' => $account->admin_id,
                    'account_id' => $account->id,
                    'pipeline_id' => $account->pipeline_id,
                    'stage_id' => $stageId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('lead_histories')->insert([
                    'lead_id' => $leadId,
                    'user_id' => $owner,
                    'action' => 'Lead Created',
                    'description' => 'Lead created from a new WhatsApp chat on "'.$account->name.'".',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return DB::table(self::cfg('leads_table'))->where('id', $leadId)->first();
            });
        } catch (\Throwable $e) {
            Log::error('[WaLite] auto-create lead failed: '.$e->getMessage());

            return null;
        }
    }

    /** Add one row per message to the lead's Timeline (lead_histories). */
    public static function writeTimeline(int $leadId, WaLiteMessage $message, WaLiteAccount $account, ?string $contactName): void
    {
        $cfg = config('walite.timeline');
        if (empty($cfg['enabled']) || ($message->is_history && empty($cfg['include_history']))) {
            return;
        }
        $text = $message->preview();
        if ($message->from_me) {
            $who = $message->automation && str_starts_with((string) $message->automation, 'bot:') ? 'Salesbot'
                : ($message->sent_by_user_id ? self::userName($message->sent_by_user_id) : 'phone');
            $action = $cfg['action_sent'];
            $desc = "Sent from \"{$account->name}\" (by {$who}): {$text}";
        } else {
            $action = $cfg['action_received'];
            $desc = 'From '.($contactName ?: 'customer')." on \"{$account->name}\": {$text}";
        }
        try {
            DB::table('lead_histories')->insert([
                'lead_id' => $leadId,
                'user_id' => $message->sent_by_user_id ?: ($account->user_id ?: $account->admin_id),
                'action' => $action,
                'description' => mb_substr($desc, 0, 2000),
                'meta' => json_encode(['walite_message_id' => $message->id, 'account_id' => $account->id]),
                'created_at' => $message->sent_at ?: now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[WaLite] timeline write failed: '.$e->getMessage());
        }
    }

    public static function userName($userId): string
    {
        static $cache = [];
        if (! $userId) {
            return '';
        }

        return $cache[$userId] ??= (string) (DB::table(self::cfg('users_table'))->where('id', $userId)->value(self::cfg('user_name_column')) ?? ('User #'.$userId));
    }

    /** The company's users (owner + employees). */
    public static function users(int $adminId): array
    {
        return DB::table(self::cfg('users_table'))
            ->where(fn ($w) => $w->where('id', $adminId)->orWhere('admin_id', $adminId))
            ->orderBy(self::cfg('user_name_column'))
            ->pluck(self::cfg('user_name_column'), 'id')->all();
    }

    public static function pipelines(int $adminId): array
    {
        return DB::table(self::cfg('pipelines_table'))->where(self::tenant(), $adminId)
            ->orderBy('id')->pluck(self::cfg('pipeline_name_column'), 'id')->all();
    }

    /** [pipeline_id => [stage_id => name]] for the "stage for new leads" dropdown. */
    public static function stagesByPipeline(int $adminId): array
    {
        $pipelineIds = array_keys(self::pipelines($adminId));
        $out = [];
        $p = self::cfg('stage_pipeline_column');
        foreach (DB::table(self::cfg('stages_table'))->whereIn($p, $pipelineIds)->orderBy('position')->orderBy('id')->get() as $s) {
            $out[$s->{$p}][$s->id] = $s->{self::cfg('stage_name_column')} ?? ('Stage #'.$s->id);
        }

        return $out;
    }
}
