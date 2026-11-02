<?php

namespace App\LeadMail\Http\Controllers;

use App\LeadMail\Models\EmailTemplate;
use App\LeadMail\Models\LeadEmail;
use App\LeadMail\Models\MailAccount;
use App\LeadMail\Services\HtmlSanitizer;
use App\LeadMail\Services\MailSender;
use App\LeadMail\Services\Placeholders;
use App\LeadMail\Support;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The email window on a lead: data to fill it, sending, and the lead's email history. */
class ComposeController extends Controller
{
    public function data($leadId)
    {
        $lead = Support::lead($leadId);
        abort_unless($lead, 404, 'Lead not found');
        $adminId = Support::adminId();
        $accounts = MailAccount::where('admin_id', $adminId)->orderByDesc('is_default')->orderBy('name')->get();

        return response()->json([
            'lead' => ['id' => $lead->id, 'title' => $lead->title],
            'to' => Support::contactEmails($lead->contact_id),
            'accounts' => $accounts->map(fn ($a) => ['id' => $a->id, 'label' => $a->label(), 'test' => $a->isTest()])->values(),
            'default_account_id' => optional($accounts->first())->id,
            'templates' => EmailTemplate::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'subject', 'body', 'created_by']),
            'placeholders' => Placeholders::forLead($lead, auth()->user()),
            'placeholder_labels' => Placeholders::KEYS,
            'can_manage' => Support::allows('lead_mail.manage_accounts'),
            'settings_url' => route('leadmail.accounts.index'),
        ]);
    }

    public function send(Request $request, $leadId)
    {
        $lead = Support::lead($leadId);
        abort_unless($lead, 404, 'Lead not found');
        $data = $request->validate([
            'account_id' => 'required|integer',
            'to' => 'required|string|max:2000',
            'cc' => 'nullable|string|max:2000',
            'subject' => 'required|string|max:250',
            'body' => 'required|string|max:500000',
            'template_id' => 'nullable|integer',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|max:15360',
        ]);
        $account = MailAccount::where('admin_id', Support::adminId())->findOrFail($data['account_id']);
        $to = self::emails($data['to']);
        $cc = self::emails($data['cc'] ?? '');
        if (! $to) {
            return response()->json(['error' => 'Add at least one valid recipient.'], 422);
        }

        $values = Placeholders::forLead($lead, $request->user());
        $subject = Placeholders::apply($data['subject'], $values);
        $body = HtmlSanitizer::clean(Placeholders::apply($data['body'], $values, true));
        if ($account->signature) {
            // kept on the lead exactly as delivered
            $body .= '<br><div class="signature">'.HtmlSanitizer::clean(Placeholders::apply($account->signature, $values, true)).'</div>';
        }

        $attachments = [];
        foreach ($request->file('files', []) as $file) {
            $name = $file->getClientOriginalName() ?: 'file';
            $path = $file->storeAs('leadmail/'.Support::adminId().'/'.date('Y/m'), Str::random(10).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $name), 'local');
            $attachments[] = ['name' => mb_substr($name, 0, 200), 'path' => $path, 'size' => $file->getSize(), 'mime' => $file->getMimeType()];
        }

        $email = LeadEmail::create([
            'admin_id' => Support::adminId(), 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
            'user_id' => $request->user()->id, 'account_id' => $account->id, 'template_id' => $data['template_id'] ?? null,
            'from_email' => $account->from_email, 'to' => implode(', ', $to), 'cc' => $cc ? implode(', ', $cc) : null,
            'subject' => $subject, 'body' => $body, 'attachments' => $attachments, 'status' => 'sending', 'sent_at' => now(),
        ]);
        try {
            MailSender::send($account, $to, $cc, $subject, $body, $attachments);
            $email->update(['status' => $account->isTest() ? 'test' : 'sent']);
        } catch (\Throwable $e) {
            $email->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return response()->json(['error' => 'Email not sent: '.$e->getMessage(), 'email' => self::present($email)], 422);
        }

        return response()->json(['email' => self::present($email->fresh())]);
    }

    /** Emails of a lead, for the Timeline. */
    public function index($leadId)
    {
        abort_unless(Support::lead($leadId), 404);
        $emails = LeadEmail::where('admin_id', Support::adminId())->where('lead_id', $leadId)
            ->orderByDesc('sent_at')->limit(200)->get()->reverse()->values();

        return response()->json([
            'emails' => $emails->map(fn ($e) => self::present($e))->values(),
            'sig' => $emails->count().'|'.optional($emails->max('updated_at'))->timestamp,
        ]);
    }

    public function attachment(LeadEmail $email, int $index)
    {
        abort_unless((int) $email->admin_id === Support::adminId(), 403);
        $a = ($email->attachments ?? [])[$index] ?? null;
        abort_unless($a && Storage::disk('local')->exists($a['path']), 404);

        return Storage::disk('local')->download($a['path'], $a['name']);
    }

    public static function present(LeadEmail $e): array
    {
        static $users = [];
        $uid = $e->user_id;
        $users[$uid] ??= $uid ? (string) \DB::table('users')->where('id', $uid)->value('name') : '';

        return [
            'id' => $e->id,
            'subject' => $e->subject,
            'to' => $e->to,
            'cc' => $e->cc,
            'from' => $e->from_email,
            'sender' => $users[$uid],
            'body' => $e->body,
            'preview' => HtmlSanitizer::text($e->body, 220),
            'status' => $e->status,
            'error' => $e->error,
            'time' => optional($e->sent_at)->toIso8601String(),
            'attachments' => collect($e->attachments ?? [])->map(fn ($a, $i) => [
                'name' => $a['name'], 'size' => $a['size'] ?? null,
                'url' => route('leadmail.attachment', [$e->id, $i]),
            ])->values(),
        ];
    }

    protected static function emails(string $list): array
    {
        return collect(preg_split('/[,;\s]+/', $list))->map(fn ($x) => strtolower(trim($x)))
            ->filter(fn ($x) => filter_var($x, FILTER_VALIDATE_EMAIL))->unique()->take(20)->values()->all();
    }
}
