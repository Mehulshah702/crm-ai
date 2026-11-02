<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappMessage;
use App\Services\WhatsappApiService;
use App\Services\WhatsappSession;

class WhatsappTools
{
    public function sendSessionReply(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        $body        = trim((string) ($args['body'] ?? ''));
        $imageUrl    = trim((string) ($args['image_url'] ?? ''));
        $documentUrl = trim((string) ($args['document_url'] ?? ''));

        if ($body === '' && $imageUrl === '' && $documentUrl === '') {
            throw new McpToolException('Provide body, image_url, or document_url.');
        }

        $lead = null;
        if (!empty($args['lead_id'])) {
            $lead = Lead::where('admin_id', $adminId)->find((int) $args['lead_id']);
            if (!$lead) {
                throw new McpToolException("Lead {$args['lead_id']} was not found for this tenant.");
            }
        }

        $phone = trim((string) ($args['phone'] ?? ''));
        if ($phone === '' && $lead) {
            $phone = $this->leadWhatsappPhone($lead);
        }
        if ($phone === '') {
            throw new McpToolException('Provide a phone number, or a lead_id that has a known WhatsApp number.');
        }

        $account = WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->first();
        if (!$account || empty($account->auth_key) || empty($account->integrated_number)) {
            throw new McpToolException('No active WhatsApp account with credentials is configured for this tenant.');
        }

        $whatsapp   = new WhatsappApiService($account->auth_key, $account->integrated_number);
        $normalized = $whatsapp->normalizePhone($phone);

        $session = WhatsappSession::forPhone($adminId, $normalized);
        if (!$session['open']) {
            throw new McpToolException('The 24-hour reply window is closed for this number. Send an approved template to reopen it.');
        }

        if ($imageUrl !== '' && ($reason = $whatsapp->verifyMediaUrl($imageUrl, 'image'))) {
            throw new McpToolException($reason);
        }
        if ($documentUrl !== '' && ($reason = $whatsapp->verifyMediaUrl($documentUrl, 'document'))) {
            throw new McpToolException($reason);
        }

        if ($imageUrl !== '') {
            $result = $whatsapp->sendMedia($normalized, 'image', $imageUrl, $body ?: null);
        } elseif ($documentUrl !== '') {
            $filename = basename((string) parse_url($documentUrl, PHP_URL_PATH)) ?: 'Document.pdf';
            $result   = $whatsapp->sendMedia($normalized, 'document', $documentUrl, $body ?: null, $filename);
        } else {
            $result = $whatsapp->sendText($normalized, $body);
        }

        $ok = (bool) ($result['ok'] ?? false);

        WhatsappMessage::logOutbound([
            'admin_id'            => $adminId,
            'lead_id'             => $lead?->id,
            'contact_id'          => $lead?->contact_id,
            'phone'               => $normalized,
            'source'              => 'mcp',
            'body'                => $body ?: ($imageUrl ?: $documentUrl),
            'status'              => $ok ? 'sent' : 'failed',
            'error'               => $ok ? null : $whatsapp->errorFromResponse($result),
            'provider_message_id' => $whatsapp->messageIdFromResponse($result),
        ]);

        if ($lead) {
            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $admin->id,
                'action'      => 'whatsapp_sent',
                'description' => 'WhatsApp sent via MCP',
            ]);
        }

        if (!$ok) {
            throw new McpToolException('Send failed: ' . $whatsapp->errorFromResponse($result));
        }

        return ['sent' => true, 'phone' => $normalized];
    }

    private function leadWhatsappPhone(Lead $lead): string
    {
        $replied = WhatsappMessage::where('lead_id', $lead->id)
            ->where('direction', 'inbound')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->value('phone');

        if ($replied) {
            return $replied;
        }

        return (string) ($lead->contact?->phones()->whereNull('company_id')->value('phone') ?: '');
    }
}
