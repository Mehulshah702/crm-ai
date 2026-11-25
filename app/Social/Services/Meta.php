<?php

namespace App\Social\Services;

use App\Social\Models\SocialAccount;
use App\Social\Models\SocialLeadEvent;
use App\Social\Models\SocialMessage;
use App\Social\Models\SocialThread;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Meta Graph API: Facebook Pages (Messenger + Lead Ads) and Instagram professional accounts (DMs).
 *
 * Connect: Facebook Login → long-lived user token → the person's Pages (each with its own
 * Page token) → the Instagram account linked to each Page. Each Page is subscribed to the
 * app's webhooks (messages, leadgen); Instagram messages arrive as object "instagram".
 */
class Meta
{
    public static function configured(): bool
    {
        return (string) config('social.meta.app_id') !== '' && (string) config('social.meta.app_secret') !== '';
    }

    public static function graph(string $path = ''): string
    {
        return 'https://graph.facebook.com/'.config('social.meta.graph_version', 'v21.0').'/'.ltrim($path, '/');
    }

    public static function loginUrl(string $redirect, string $state): string
    {
        return 'https://www.facebook.com/'.config('social.meta.graph_version', 'v21.0').'/dialog/oauth?'.http_build_query([
            'client_id' => config('social.meta.app_id'), 'redirect_uri' => $redirect, 'state' => $state,
            'scope' => implode(',', config('social.meta.scopes', [])), 'response_type' => 'code',
        ]);
    }

    /** Code → long-lived user token. */
    public static function userToken(string $code, string $redirect): string
    {
        $short = self::get('oauth/access_token', ['client_id' => config('social.meta.app_id'), 'client_secret' => config('social.meta.app_secret'),
            'redirect_uri' => $redirect, 'code' => $code])['access_token'] ?? null;
        if (! $short) {
            throw new RuntimeException('Facebook did not return an access token.');
        }
        $long = self::get('oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => config('social.meta.app_id'),
            'client_secret' => config('social.meta.app_secret'), 'fb_exchange_token' => $short]);

        return $long['access_token'] ?? $short;
    }

    /** The person's Pages with Page tokens and any linked Instagram account. */
    public static function pages(string $userToken): array
    {
        $out = [];
        $res = self::get('me/accounts', ['access_token' => $userToken, 'limit' => 100,
            'fields' => 'id,name,access_token,picture{url},instagram_business_account{id,username,name,profile_picture_url}']);
        foreach ((array) ($res['data'] ?? []) as $p) {
            $out[] = $p;
        }

        return $out;
    }

    /** Subscribe a Page to this app's webhooks (Messenger, Instagram and Lead Ads events). */
    public static function subscribePage(string $pageId, string $pageToken): void
    {
        self::post($pageId.'/subscribed_apps', ['access_token' => $pageToken,
            'subscribed_fields' => 'messages,messaging_postbacks,message_reads,leadgen']);
    }

    /* ------------------------------------------------------------- inbound */

    /** One webhook delivery (already signature-checked). */
    public static function handle(array $payload): void
    {
        $object = $payload['object'] ?? '';
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            try {
                foreach ((array) ($entry['messaging'] ?? []) as $ev) {
                    self::messageEvent($object === 'instagram' ? 'instagram' : 'facebook', (string) ($entry['id'] ?? ''), (array) $ev);
                }
                foreach ((array) ($entry['changes'] ?? []) as $ch) {
                    if (($ch['field'] ?? '') === 'leadgen') {
                        self::leadgenEvent((array) ($ch['value'] ?? []));
                    }
                }
            } catch (\Throwable $e) {
                Log::error('[Social/Meta] '.$e->getMessage());
            }
        }
    }

    private static function messageEvent(string $provider, string $entryId, array $ev): void
    {
        $msg = (array) ($ev['message'] ?? []);
        if (! $msg || ! empty($msg['is_deleted'])) {
            return;
        }
        $echo = ! empty($msg['is_echo']);
        $customer = (string) ($echo ? ($ev['recipient']['id'] ?? '') : ($ev['sender']['id'] ?? ''));
        $account = SocialAccount::where('provider', $provider)->where('external_id', $entryId)->first();
        if (! $account || $customer === '' || $customer === $entryId) {
            return;
        }
        $mid = (string) ($msg['mid'] ?? '');
        if ($mid !== '' && SocialMessage::where('account_id', $account->id)->where('external_id', $mid)->exists()) {
            return;   // Meta retries deliveries
        }
        $thread = SocialThread::firstOrCreate(['account_id' => $account->id, 'external_user_id' => $customer],
            ['admin_id' => $account->admin_id, 'provider' => $provider]);
        if (! $thread->name) {
            self::fillProfile($thread, $account);
        }
        $text = $msg['text'] ?? null;
        $attachments = array_map(fn ($a) => ['type' => $a['type'] ?? 'file', 'url' => $a['payload']['url'] ?? null], (array) ($msg['attachments'] ?? []));
        $at = isset($ev['timestamp']) ? \Illuminate\Support\Carbon::createFromTimestampMs((int) $ev['timestamp']) : now();

        SocialMessage::create(['thread_id' => $thread->id, 'account_id' => $account->id, 'external_id' => $mid ?: null, 'from_me' => $echo,
            'body' => $text, 'attachments' => $attachments ?: null, 'status' => $echo ? 'sent' : 'received', 'sent_at' => $at]);
        $preview = $text ?: ($attachments ? '['.$attachments[0]['type'].']' : '');
        $thread->fill(['last_message_at' => $at, 'last_preview' => mb_substr(($echo ? 'You: ' : '').$preview, 0, 250)]);
        if (! $echo) {
            $thread->last_inbound_at = $at;
            $thread->unread_count++;
        }
        $thread->save();
        $account->forceFill(['last_event_at' => now(), 'status' => $account->status === 'test' ? 'test' : 'connected', 'last_error' => null])->save();

        if (! $echo) {
            self::linkLead($thread, $account, $preview);
            if ($thread->lead_id) {
                LeadMaker::history((int) $thread->lead_id, (int) ($account->setting('user_id') ?: $account->admin_id), 'social_message',
                    $account->label().' — '.$thread->displayName().': '.mb_substr($preview, 0, 500));
            }
        }
    }

    /** First message from someone new → lead (when the channel has a pipeline). */
    private static function linkLead(SocialThread $thread, SocialAccount $account, string $firstText): void
    {
        // The thread's lead may have been deleted since (one lead, a bulk delete, a contact delete, raw SQL:
        // none of them touch social_threads). Drop the dead link so this person gets a lead again.
        if ($thread->lead_id && ! LeadMaker::exists((int) $thread->lead_id)) {
            $thread->update(['lead_id' => null, 'contact_id' => null]);
        }
        if ($thread->lead_id) {
            return;
        }
        $who = $thread->name ?: ($thread->username ? '@'.$thread->username : null);
        $channel = $account->provider === 'instagram' ? 'Instagram' : 'Messenger';
        [$leadId] = LeadMaker::make($account, [
            'name' => $who ?: 'New '.$channel.' contact',
            'title' => ($who ?: 'New '.$channel.' contact').' — '.$channel,
            'message' => $firstText,
        ], 'Lead created from a new '.$account->label().' conversation on "'.$account->name.'".', [config('social.tags.'.$account->provider)]);
        if ($leadId) {
            $thread->update(['lead_id' => $leadId, 'contact_id' => DB::table('leads')->where('id', $leadId)->value('contact_id')]);
        }
    }

    private static function fillProfile(SocialThread $thread, SocialAccount $account): void
    {
        try {
            $fields = $account->provider === 'instagram' ? 'name,username,profile_pic' : 'name,profile_pic';
            $p = self::get($thread->external_user_id, ['fields' => $fields, 'access_token' => $account->access_token]);
            $thread->fill(['name' => $p['name'] ?? null, 'username' => $p['username'] ?? null, 'avatar_url' => $p['profile_pic'] ?? null]);
        } catch (\Throwable $e) {
            // profile lookups can be refused (privacy settings); the thread still works
        }
    }

    /** Lead Ads: fetch the submitted answers and create / match the lead. */
    private static function leadgenEvent(array $v): void
    {
        $leadgenId = (string) ($v['leadgen_id'] ?? '');
        $pageId = (string) ($v['page_id'] ?? '');
        $account = SocialAccount::where('provider', 'facebook_leads')->where('external_id', $pageId)->first();
        if (! $account || $leadgenId === '' || SocialLeadEvent::where('provider', 'facebook_leads')->where('external_id', $leadgenId)->exists()) {
            return;
        }
        $forms = (array) $account->setting('form_ids', []);
        if ($forms && ! in_array((string) ($v['form_id'] ?? ''), array_map('strval', $forms), true)) {
            return;   // this channel only takes leads from chosen forms
        }
        try {
            $lead = self::get($leadgenId, ['access_token' => $account->access_token, 'fields' => 'created_time,field_data,form_id,ad_name,campaign_name']);
            $formName = null;
            try {
                $formName = self::get((string) ($lead['form_id'] ?? $v['form_id']), ['access_token' => $account->access_token, 'fields' => 'name'])['name'] ?? null;
            } catch (\Throwable $e) {
            }
            $answers = [];
            foreach ((array) ($lead['field_data'] ?? []) as $f) {
                $answers[(string) ($f['name'] ?? '')] = implode(', ', (array) ($f['values'] ?? []));
            }
            self::ingestFormLead($account, $leadgenId, (string) ($lead['form_id'] ?? $v['form_id'] ?? ''), $formName, $answers, false,
                array_filter(['Ad' => $lead['ad_name'] ?? null, 'Campaign' => $lead['campaign_name'] ?? null]));
        } catch (\Throwable $e) {
            SocialLeadEvent::create(['account_id' => $account->id, 'admin_id' => $account->admin_id, 'provider' => 'facebook_leads', 'external_id' => $leadgenId,
                'form_id' => $v['form_id'] ?? null, 'status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 500), 'received_at' => now()]);
            $account->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }

    /** Shared by Facebook Lead Ads, the "Send a test lead" button and the simulator. */
    public static function ingestFormLead(SocialAccount $account, string $externalId, string $formId, ?string $formName, array $answers, bool $test, array $extra = []): SocialLeadEvent
    {
        $p = FormFields::map($answers);
        $p['answers'] = $answers + $extra;
        $origin = 'Lead from '.$account->label().($formName ? ' form "'.$formName.'"' : '').' on "'.$account->name.'"'.($test ? ' (test)' : '').'.';
        [$leadId, $status, $note] = LeadMaker::make($account, $p, $origin, array_filter([config('social.tags.'.$account->provider), $formName]));
        $account->forceFill(['last_event_at' => now(), 'last_error' => $status === 'skipped' ? $note : null])->save();

        return SocialLeadEvent::create(['account_id' => $account->id, 'admin_id' => $account->admin_id, 'provider' => $account->provider,
            'external_id' => $externalId, 'form_id' => $formId, 'form_name' => $formName, 'fields' => $answers, 'lead_id' => $leadId,
            'status' => $status, 'error' => $status === 'skipped' ? $note : null, 'is_test' => $test, 'received_at' => now()]);
    }

    /* ------------------------------------------------------------- outbound */

    public static function reply(SocialThread $thread, string $text): string
    {
        $account = $thread->account;
        if (! $account || $account->trashed()) {
            throw new RuntimeException('This channel is disconnected.');
        }
        if (! $thread->canReply()) {
            throw new RuntimeException('Meta only allows replies within 24 hours of the customer\'s last message.');
        }
        $pageId = $account->provider === 'instagram' ? ($account->parent_external_id ?: $account->external_id) : $account->external_id;
        $res = self::post($pageId.'/messages', ['access_token' => $account->access_token,
            'recipient' => json_encode(['id' => $thread->external_user_id]), 'message' => json_encode(['text' => $text]), 'messaging_type' => 'RESPONSE']);

        return (string) ($res['message_id'] ?? '');
    }

    /* ------------------------------------------------------------- http */

    public static function get(string $path, array $query): array
    {
        $r = Http::timeout(20)->get(self::graph($path), $query);
        if (! $r->successful()) {
            throw new RuntimeException('Facebook: '.($r->json('error.message') ?: 'HTTP '.$r->status()));
        }

        return (array) $r->json();
    }

    public static function post(string $path, array $form): array
    {
        $r = Http::asForm()->timeout(20)->post(self::graph($path), $form);
        if (! $r->successful()) {
            throw new RuntimeException('Facebook: '.($r->json('error.message') ?: 'HTTP '.$r->status()));
        }

        return (array) $r->json();
    }
}
