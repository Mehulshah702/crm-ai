<?php

namespace App\LeadMail\Http\Controllers;

use App\LeadMail\Models\MailAccount;
use App\LeadMail\Services\HtmlSanitizer;
use App\LeadMail\Services\MailSender;
use App\LeadMail\Support;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Settings → Email Accounts (owner/admins). Everyone in the company can send from these. */
class AccountController extends Controller
{
    public function index()
    {
        return view('leadmail.settings.accounts', [
            'accounts' => MailAccount::where('admin_id', Support::adminId())->orderByDesc('is_default')->orderBy('name')->get(),
            'isAdmin' => Support::allows('lead_mail.manage_accounts'),
            'googleReady' => \App\LeadMail\Services\GmailApi::configured(),
            'googleRedirect' => route('leadmail.google.callback'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Support::allows('lead_mail.manage_accounts'), 403);
        $a = MailAccount::create($this->validated($request) + ['admin_id' => Support::adminId(), 'created_by' => auth()->id()]);
        $this->singleDefault($a);

        return response()->json(['account' => $a]);
    }

    public function update(Request $request, MailAccount $account)
    {
        $this->authorizeAccount($account);
        if ($account->isGoogle()) {
            // Google accounts: the address and sign-in come from Google; only these are editable here.
            $data = $request->validate(['name' => 'required|string|max:120', 'from_name' => 'nullable|string|max:120',
                'signature' => 'nullable|string|max:20000', 'is_default' => 'nullable|boolean']);
            $data['signature'] = HtmlSanitizer::clean($data['signature'] ?? '');
            $data['is_default'] = (bool) ($data['is_default'] ?? false);
            $account->update($data);
            $this->singleDefault($account);

            return response()->json(['account' => $account]);
        }
        $data = $this->validated($request);
        if (($data['password'] ?? '') === '') {
            unset($data['password']);   // blank = keep the saved password
        }
        $account->update($data);
        $this->singleDefault($account);

        return response()->json(['account' => $account]);
    }

    public function destroy(MailAccount $account)
    {
        $this->authorizeAccount($account);
        if ($account->isGoogle()) {
            \App\LeadMail\Services\GmailApi::revoke($account);
        }
        $account->delete();

        return response()->json(['ok' => true]);
    }

    public function test(MailAccount $account)
    {
        $this->authorizeAccount($account);
        try {
            MailSender::send($account, [$account->from_email], [], 'SetuCRM test email',
                '<p>This is a test email from SetuCRM. If you can read this, the "'.e($account->name).'" account works.</p>');
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => $account->isTest()
            ? 'Test mode: nothing was delivered (written to the log).'
            : 'Test email sent to '.$account->from_email.' — check that inbox.']);
    }

    protected function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'from_email' => 'required|email|max:190',
            'from_name' => 'nullable|string|max:120',
            'driver' => 'required|in:smtp,test',
            'host' => 'nullable|required_if:driver,smtp|string|max:190',
            'port' => 'nullable|integer|min:1|max:65535',
            'encryption' => 'nullable|in:tls,ssl',
            'username' => 'nullable|string|max:190',
            'password' => 'nullable|string|max:500',
            'signature' => 'nullable|string|max:20000',
            'is_default' => 'nullable|boolean',
        ]);
        $d['signature'] = HtmlSanitizer::clean($d['signature'] ?? '');
        $d['is_default'] = (bool) ($d['is_default'] ?? false);

        return $d;
    }

    protected function singleDefault(MailAccount $a): void
    {
        if ($a->is_default) {
            MailAccount::where('admin_id', $a->admin_id)->where('id', '!=', $a->id)->update(['is_default' => false]);
        } elseif (! MailAccount::where('admin_id', $a->admin_id)->where('is_default', true)->exists()) {
            $a->update(['is_default' => true]);
        }
    }

    protected function authorizeAccount(MailAccount $a): void
    {
        abort_unless(Support::allows('lead_mail.manage_accounts') && (int) $a->admin_id === Support::adminId(), 403);
    }
}
