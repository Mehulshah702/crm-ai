<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\AiReplyResolver;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\SmsAutoReply;
use App\SetuSms\SmsInboundEvent;
use App\SetuSms\Sync\Status;
use Illuminate\Http\Request;

/**
 * "Setu-SMS" in SetuCRM: the link status, the AI replies by SMS switches and the company's Setu-SMS templates (read-only: they are made and changed
 * only through the MCP tools, see app/Services/Mcp/Tools/SetuSmsTools.php). Nothing here touches MSG91: its SMS Templates screen is a different page.
 * Opening it needs sms_chat.view; saving the AI switches needs sms_chat.manage_phones (PermissionGate).
 */
class SetuSmsSettingsController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }

    public function index()
    {
        abort_unless(SetuSms::enabled(), 404);
        $adminId = $this->adminId();
        $ai = [
            'settings'   => SmsAiSettings::forAdmin($adminId),
            'library'    => SmsAutoReply::library($adminId)->count(),
            'configured' => AiReplyResolver::isConfigured(),
            'recent'     => SmsInboundEvent::where('admin_id', $adminId)->whereNotNull('ai_outcome')->latest('id')->limit(10)->get(),
        ];
        $ai['titles'] = Lead::whereIn('id', $ai['recent']->pluck('lead_id')->filter()->all())->pluck('title', 'id');

        return view('setusms.settings', [
            'link'      => Status::forCompany($adminId),
            'ai'        => $ai,
            'templates' => SetuSmsTemplate::forCompany($adminId)->get(),
            'variables' => SetuSms::VARIABLES,
        ]);
    }

    /** Save "AI replies by SMS" (the Messenger tab's AI draft and auto-reply). */
    public function saveAi(Request $request)
    {
        abort_unless(SetuSms::enabled(), 404);
        $v = $request->validate([
            'auto_max_per_day'        => 'required|integer|min:0|max:10',
            'auto_delay_seconds'      => 'required|integer|min:10|max:900',
            'human_cooldown_minutes'  => 'required|integer|min:0|max:1440',
            'instructions'            => 'nullable|string|max:2000',
        ]);
        SmsAiSettings::updateOrCreate(['admin_id' => $this->adminId()], $v + [
            'draft_enabled' => $request->boolean('draft_enabled'),
            'auto_reply'    => $request->boolean('auto_reply'),
        ]);

        return redirect()->route('admin.setusms.settings')->with('success', 'AI replies by SMS saved.');
    }
}
