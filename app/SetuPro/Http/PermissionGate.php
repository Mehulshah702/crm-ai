<?php

namespace App\SetuPro\Http;

use App\SetuPro\Services\Perm;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One place that maps the new modules' routes to their permissions (pushed into the "web" group).
 * Controllers still check finer rules (own number, own mailbox, lead visibility).
 */
class PermissionGate
{
    /** route-name pattern => permission; first match wins */
    public const MAP = [
        // The SMS tab of a lead (Setu-SMS): reading needs "Setu-SMS: open", texting needs "Setu-SMS: send"
        'admin.setusms.lead.send' => 'sms_chat.send', 'admin.setusms.lead.draft' => 'sms_chat.send', 'admin.setusms.lead.*' => 'sms_chat.view',
        // The Setu-SMS page (link status, AI replies by SMS, templates read-only): open needs "Setu-SMS: open", changing the AI switches needs "company SMS settings"
        'admin.setusms.settings.ai' => 'sms_chat.manage_phones', 'admin.setusms.settings' => 'sms_chat.view',
        // WhatsApp Lite numbers: everyone with the inbox can link their own number by QR
        'walite.accounts.create' => 'whatsapp_lite.manage_numbers', 'walite.accounts.store' => 'whatsapp_lite.manage_numbers',
        'walite.accounts.edit' => 'whatsapp_lite.manage_numbers', 'walite.accounts.update' => 'whatsapp_lite.manage_numbers',
        'walite.accounts.destroy' => 'whatsapp_lite.manage_numbers', 'walite.accounts.lead-settings' => 'whatsapp_lite.manage_numbers',
        'walite.accounts.lead-route' => 'whatsapp_lite.manage_numbers',
        'walite.accounts.*' => 'inbox.view',
        'walite.templates.store' => 'whatsapp_lite.templates', 'walite.templates.update' => 'whatsapp_lite.templates',
        'walite.templates.destroy' => 'whatsapp_lite.templates', 'walite.templates.ai' => 'whatsapp_lite.templates',
        'walite.templates.*' => 'inbox.view',
        'walite.bots.*' => 'whatsapp_lite.salesbot',
        'walite.broadcasts.*' => 'whatsapp_lite.broadcasts',
        'walite.inbox' => 'inbox.view', 'walite.chats*' => 'inbox.view', 'walite.leads.search' => 'inbox.view',
        'social.chats*' => 'inbox.view', 'pro.chat-info' => 'inbox.view',
        // Lead Mail
        'leadmail.accounts.store' => 'lead_mail.manage_accounts', 'leadmail.accounts.update' => 'lead_mail.manage_accounts',
        'leadmail.accounts.destroy' => 'lead_mail.manage_accounts', 'leadmail.accounts.test' => 'lead_mail.manage_accounts',
        'leadmail.google.connect' => 'lead_mail.manage_accounts',
        'leadmail.send' => 'lead_mail.send', 'leadmail.compose' => 'lead_mail.send',
        // Integrations (the controller also checks integrations.manage for every change)
        'social.integrations' => 'integrations.view',
        'social.meta.*' => 'integrations.manage', 'social.linkedin.*' => 'integrations.manage', 'social.indiamart.*' => 'integrations.manage',
        'social.sandbox' => 'integrations.manage', 'social.connector.*' => 'integrations.manage', 'social.account.*' => 'integrations.manage',
        // Setu Pro
        'pro.ai-connector*' => 'ai.manage',
        'pro.ai.*' => 'ai.use',
        'pro.coach' => 'insights.view', 'pro.insights' => 'insights.view',
        'pro.lookup' => 'lead_duplicates.find', 'pro.request' => 'lead_duplicates.find',
        'groups.settings*' => 'whatsapp_lite.groups_manage', 'groups.posting' => 'whatsapp_lite.groups_manage',
        'groups.avatar.chat' => 'inbox.view', 'groups.office.*' => 'inbox.view', 'groups.*' => 'whatsapp_lite.groups',
        'shares.store' => 'lead_shares.manage', 'shares.destroy' => 'lead_shares.manage',
        'pro.telecaller' => 'telecaller.use', 'pro.tokens.*' => 'telecaller.use', 'pro.routes.save' => 'telecaller.use', 'pro.simulate' => 'telecaller.use',
        // Telecaller sync settings (app/Telecaller); the transcript route checks the workspace itself
        'telecaller.settings*' => 'integrations.manage',
        // Night AI: anyone who uses the Telecaller app sees the night calls they may see; the settings need integrations.manage
        'telecaller.night.calls' => 'telecaller.use', 'telecaller.night*' => 'integrations.manage',
        // Auto call follow-ups (app/CallFollowups)
        'callfollowups.*' => 'followup.rules.manage',
    ];

    public function handle(Request $request, Closure $next)
    {
        $name = optional($request->route())->getName();
        if (! $name || ! auth()->check()) {
            return $next($request);
        }
        foreach (self::MAP as $pattern => $perm) {
            if (Str::is($pattern, $name)) {
                if (! Perm::allows($perm)) {
                    $msg = 'Your role does not allow this ('.str_replace(['.', '_'], [': ', ' '], $perm).'). Ask your admin to tick it in Users → Roles.';
                    if ($request->expectsJson() || $request->ajax()) {
                        return response()->json(['message' => $msg, 'error' => $msg], 403);
                    }
                    abort(403, $msg);
                }
                break;
            }
        }

        return $next($request);
    }
}
