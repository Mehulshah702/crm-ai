<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Notification;
use App\Models\SmsTemplate;
use App\SetuSms\SetuSms;
use App\SetuSms\SmsAiDraft;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\SmsUnread;
use App\Services\AiReplyResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Messenger tab of a lead (pipelines → lead): the SMS conversation with the customer, a box to text them, the company's SMS templates and the AI draft.
 * The SMS themselves belong to Setu-SMS (the separate SMS website and app); this asks it, signed (app/SetuSms/SetuSms.php), and passes the answer on.
 * Who may open the lead is SetuCRM's own rule (Lead::visibleTo); the role permissions sms_chat.view / sms_chat.send are enforced by PermissionGate.
 * "Unread" is the lead's SMS notifications (channel sms, raised when Setu-SMS announces a customer's text): per person, like the bell. Opening the tab reads them.
 */
class LeadSmsController extends Controller
{
    private function lead(int $id): Lead
    {
        return Lead::visibleTo(auth()->user())->where('leads.id', $id)->firstOrFail();
    }

    private function answer(bool $ok, array $r, int $okStatus = 200): JsonResponse
    {
        if ($ok) {
            return response()->json($r, $okStatus);
        }

        return response()->json(['error' => $r['message'], 'message' => $r['message'], 'code' => $r['code'] ?? null], (int) ($r['status'] ?? 502));
    }

    /** This person's unread SMS bell items for the lead (visibleTo: an item addressed to someone else, such as a failed-SMS bell, is not theirs). */
    private function unreadFor(Lead $lead, $user)
    {
        return Notification::visibleTo($user)->where('channel', 'sms')->where('lead_id', $lead->id)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id));
    }

    /** GET setusms/lead/{lead}/messages?after_id=&mark_read=1 */
    public function messages(Request $request, int $lead): JsonResponse
    {
        $l = $this->lead($lead);
        [$ok, $r] = SetuSms::leadMessages($request->user(), $l, max(0, (int) $request->query('after_id')), $request->boolean('mark_read'));
        if ($ok && $request->boolean('mark_read')) {
            // the person is looking at the conversation: its bell notifications and the card highlight are done for them
            SmsUnread::markRead($l, (int) $request->user()->id);
        }

        return $this->answer($ok, $r);
    }

    /** GET setusms/lead/{lead}/badge → {unread: n}: the number on the Messenger tab, from this person's unread SMS notifications for the lead (no call to Setu-SMS). */
    public function badge(Request $request, int $lead): JsonResponse
    {
        return response()->json(['unread' => $this->unreadFor($this->lead($lead), $request->user())->count()]);
    }

    /**
     * POST setusms/lead/{lead}/send {text, ref, phone?, template_id?, confirm_opted_out?}
     * A customer who texted STOP: 409 code "opted_out_confirm" until the person has confirmed ("Send anyway?") and the tab sends again with confirm_opted_out.
     */
    public function send(Request $request, int $lead): JsonResponse
    {
        $v = $request->validate(['text' => 'required|string|max:1600', 'ref' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'template_id' => 'nullable|integer',
            'confirm_opted_out' => 'nullable|boolean']);
        $l = $this->lead($lead);
        $templateId = ! empty($v['template_id']) && SmsTemplate::where('admin_id', $l->admin_id)->whereKey((int) $v['template_id'])->exists() ? (int) $v['template_id'] : null;
        [$ok, $r] = SetuSms::leadSend($request->user(), $l, trim($v['text']), $v['ref'], $v['phone'] ?? null, $templateId, ! empty($v['confirm_opted_out']));

        return $this->answer($ok, $r, ! empty($r['duplicate']) ? 200 : 201);
    }

    /**
     * GET setusms/lead/{lead}/templates?phone= → the company's SMS templates already filled in for THIS lead (and the number being texted), for the picker.
     * Setu-SMS templates (the ones the AI may send too) come first. A template whose text comes out empty for this lead is left out.
     */
    public function templates(Request $request, int $lead): JsonResponse
    {
        $l = $this->lead($lead);
        $phone = trim((string) $request->query('phone')) ?: null;
        $templates = SmsTemplate::where('admin_id', $l->admin_id)->orderByRaw('provider = ? DESC', [SetuSms::PROVIDER])->orderBy('name')->limit(100)->get();
        $text = SetuSms::renderMany($l, $templates, $phone);

        return response()->json(['templates' => $templates->map(fn (SmsTemplate $t) => ['id' => $t->id, 'name' => $t->name, 'text' => $text[$t->id] ?? '',
            'setu_sms' => $t->provider === SetuSms::PROVIDER, 'hint' => $t->ai_hint])->filter(fn ($t) => $t['text'] !== '')->values()]);
    }

    /** GET setusms/lead/{lead}/ai → whether the AI draft button is available to this person for this lead, and why not. */
    public function ai(Request $request, int $lead): JsonResponse
    {
        $l = $this->lead($lead);
        $reason = null;
        if (! SmsAiSettings::forAdmin((int) $l->admin_id)->draft_enabled) {
            $reason = 'The AI draft is switched off for your company.';
        } elseif (! AiReplyResolver::isConfigured()) {
            $reason = 'AI is not set up on this server.';
        } elseif (! \App\Services\LeadAi::enabled((int) $l->id)) {
            $reason = 'AI is switched off for this lead.';
        }

        return response()->json(['available' => $reason === null, 'reason' => $reason]);
    }

    /** POST setusms/lead/{lead}/draft {phone?} → {text}: an SMS written by the AI for the person to review. Sends nothing. */
    public function draft(Request $request, int $lead): JsonResponse
    {
        $v = $request->validate(['phone' => 'nullable|string|max:30']);
        $r = SmsAiDraft::compose($this->lead($lead), $v['phone'] ?? null);
        if ($r['ok']) {
            return response()->json(['text' => $r['text']]);
        }

        return response()->json(['error' => $r['error'], 'message' => $r['error'], 'code' => $r['code']], 422);
    }
}
