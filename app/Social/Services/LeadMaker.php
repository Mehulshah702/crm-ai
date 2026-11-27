<?php

namespace App\Social\Services;

use App\Social\Models\SocialAccount;
use Illuminate\Support\Facades\DB;

/**
 * Turns a person from a social channel into a SetuCRM lead.
 *
 * Matching: an existing lead of the same company whose contact has the same phone
 * (last 10 digits) or email is reused — its timeline gets the new activity —
 * otherwise contact (+ phone, email, company) and lead are created in the
 * channel's pipeline / stage / owner.
 */
class LeadMaker
{
    /**
     * @param  array  $p  name, phone, email, company, position, city, state, country, zip, message, answers[label => value]
     * @return array [lead id|null, 'created'|'matched'|'skipped', note]
     */
    public static function make(SocialAccount $account, array $p, string $origin, array $tags = []): array
    {
        $adminId = (int) $account->admin_id;
        $phone = self::normalisePhone($p['phone'] ?? null);
        $email = strtolower(trim((string) ($p['email'] ?? '')));
        $name = trim((string) ($p['name'] ?? '')) ?: ($email ?: ($phone ?: 'New lead'));

        $existing = self::findLead($adminId, $phone, $email, (int) $account->setting('pipeline_id'));
        // One lead per mobile number / email in a project (any pipeline, Data Source included).
        if (! $existing && ($dup = \App\Services\LeadDuplicateGuard::find($adminId, array_filter([$phone]), array_filter([$email]))[0])) {
            $existing = DB::table('leads')->where('id', $dup->id)->first();
        }
        if ($existing) {
            self::history((int) $existing->id, self::owner($account), 'social_lead', $origin.' — matched this existing lead.'.self::answersText($p));
            self::tag((int) $existing->id, $adminId, $tags, self::owner($account));
            if (! empty($p['answers']) || ! empty($p['message'])) {
                self::note((int) $existing->id, (int) $existing->contact_id, (int) $existing->pipeline_id, self::owner($account), $origin, $p);
            }

            return [(int) $existing->id, 'matched', 'Matched lead #'.$existing->id];
        }

        $pipelineId = (int) $account->setting('pipeline_id');
        if (! $pipelineId || $account->setting('create_leads', true) === false) {
            return [null, 'skipped', $pipelineId ? 'Lead creation is off for this channel' : 'Choose a pipeline for this channel first'];
        }
        $stageId = (int) $account->setting('stage_id') ?: (int) DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->orderBy('position')->orderBy('id')->value('id');
        if (! $stageId) {
            return [null, 'skipped', 'The pipeline has no stages'];
        }
        $userId = (int) $account->setting('user_id') ?: null;
        $owner = $userId ?: $adminId;
        $now = now();
        $sourceId = self::sourceId($adminId, $account->provider);

        $leadId = DB::transaction(function () use ($p, $name, $phone, $email, $adminId, $userId, $owner, $now, $pipelineId, $stageId, $sourceId, $origin) {
            $contactId = DB::table('contacts')->insertGetId(array_filter([
                'name' => mb_substr($name, 0, 250),
                'created_by' => $owner, 'responsible_to' => $userId, 'admin_id' => $adminId, 'source_id' => $sourceId,
                'city' => $p['city'] ?? null, 'state' => $p['state'] ?? null, 'country' => $p['country'] ?? null, 'zip_code' => $p['zip'] ?? null,
                'created_at' => $now, 'updated_at' => $now,
            ], fn ($v) => $v !== null && $v !== ''));
            if ($phone) {
                DB::table('contact_company_phones')->insert(['contact_id' => $contactId, 'phone' => $phone, 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
            }
            if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                DB::table('contact_company_emails')->insert(['contact_id' => $contactId, 'email' => $email, 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
            }
            if (! empty($p['company'])) {
                DB::table('contact_companies')->insert(['contact_id' => $contactId, 'name' => mb_substr($p['company'], 0, 250), 'position' => $p['position'] ?? null,
                    'city' => $p['city'] ?? null, 'state' => $p['state'] ?? null, 'created_at' => $now, 'updated_at' => $now]);
            }
            $leadId = DB::table('leads')->insertGetId(array_filter([
                'title' => mb_substr(($p['title'] ?? null) ?: $name, 0, 250),
                'contact_id' => $contactId, 'source_id' => $sourceId, 'pipeline_id' => $pipelineId, 'stage_id' => $stageId,
                'assigned_to' => $userId, 'admin_id' => $adminId, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
            ], fn ($v) => $v !== null));
            \App\BulkGate\Changes\Raw::created(\App\Models\Contact::class, $contactId);
            \App\BulkGate\Changes\Raw::created(\App\Models\Lead::class, $leadId);
            DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $owner, 'action' => 'Lead Created',
                'description' => mb_substr($origin, 0, 1900), 'meta' => json_encode(['source' => 'social']), 'created_at' => $now, 'updated_at' => $now]);
            self::note($leadId, $contactId, $pipelineId, $owner, $origin, $p);

            return $leadId;
        });
        self::tag($leadId, $adminId, $tags, $owner);

        return [$leadId, 'created', 'Lead #'.$leadId.' created'];
    }

    /** Whether the lead still exists (not deleted, soft or hard). A database error is let through, never read as "deleted". */
    public static function exists(int $leadId): bool
    {
        return DB::table('leads')->where('id', $leadId)->whereNull('deleted_at')->exists();
    }

    public static function normalisePhone(?string $v): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $v);
        if (strlen($d) < 7) {
            return null;
        }
        if (strlen($d) === 10) {
            $d = '91'.$d;     // Indian numbers come without the country code from IndiaMART and many forms
        }

        return '+'.ltrim($d, '0');
    }

    private static function findLead(int $adminId, ?string $phone, string $email, int $pipelineId): ?object
    {
        $contactIds = [];
        if ($phone) {
            $tail = substr(preg_replace('/\D+/', '', $phone), -10);
            $contactIds = DB::table('contact_company_phones')->join('contacts', 'contacts.id', '=', 'contact_company_phones.contact_id')
                ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
                ->whereRaw("RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(contact_company_phones.phone,' ',''),'-',''),'+',''),'(',''), 10) = ?", [$tail])
                ->limit(20)->pluck('contacts.id')->all();
        }
        if (! $contactIds && $email !== '') {
            $contactIds = DB::table('contact_company_emails')->join('contacts', 'contacts.id', '=', 'contact_company_emails.contact_id')
                ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
                ->whereRaw('LOWER(contact_company_emails.email) = ?', [$email])->limit(20)->pluck('contacts.id')->all();
        }
        if (! $contactIds) {
            return null;
        }
        $q = DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')->whereIn('contact_id', $contactIds);
        if ($pipelineId) {
            $q->orderByRaw('pipeline_id = ? DESC', [$pipelineId]);
        }

        return $q->orderByRaw("status = 'open' DESC")->orderByDesc('updated_at')->first();
    }

    private static function sourceId(int $adminId, string $provider): ?int
    {
        $name = ['facebook' => 'Facebook', 'facebook_leads' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'indiamart' => 'IndiaMART'][$provider] ?? null;
        if (! $name) {
            return null;
        }
        $id = DB::table('sources')->where('admin_id', $adminId)->whereRaw('LOWER(name) = ?', [strtolower($name)])->value('id');
        if (! $id) {
            $id = DB::table('sources')->insertGetId(['name' => $name, 'admin_id' => $adminId, 'created_by' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return (int) $id;
    }

    public static function tag(int $leadId, int $adminId, array $names, int $userId): void
    {
        foreach (array_filter(array_map('trim', $names)) as $name) {
            $name = mb_substr($name, 0, 50);
            $tagId = DB::table('tags')->where('admin_id', $adminId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id')
                ?: DB::table('tags')->insertGetId(['name' => $name, 'color' => '#3D8AF7', 'admin_id' => $adminId, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('taggables')->updateOrInsert(['tag_id' => $tagId, 'taggable_type' => \App\Models\Lead::class, 'taggable_id' => $leadId], ['updated_at' => now(), 'created_at' => now()]);
        }
    }

    public static function history(int $leadId, int $userId, string $action, string $text): void
    {
        DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $userId, 'action' => $action,
            'description' => mb_substr($text, 0, 1900), 'meta' => json_encode(['source' => 'social']), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function note(int $leadId, int $contactId, int $pipelineId, int $userId, string $origin, array $p): void
    {
        $text = self::answersText($p);
        if ($text === '') {
            return;
        }
        $noteId = DB::table('notes')->insertGetId(['lead_id' => $leadId, 'contact_id' => $contactId ?: null, 'pipeline_id' => $pipelineId ?: null,
            'created_by' => $userId, 'note' => mb_substr($origin."\n".$text, 0, 60000), 'created_at' => now(), 'updated_at' => now()]);
        \App\BulkGate\Changes\Raw::created(\App\Models\Notes::class, (int) $noteId);
    }

    private static function answersText(array $p): string
    {
        $lines = [];
        foreach ((array) ($p['answers'] ?? []) as $k => $v) {
            $v = is_array($v) ? implode(', ', $v) : (string) $v;
            if (trim($v) !== '') {
                $lines[] = $k.': '.$v;
            }
        }
        if (! empty($p['message'])) {
            $lines[] = 'Message: '.$p['message'];
        }

        return $lines ? "\n".implode("\n", $lines) : '';
    }

    private static function owner(SocialAccount $a): int
    {
        return (int) ($a->setting('user_id') ?: $a->admin_id);
    }
}
