<?php

namespace App\Jobs;

use App\Models\ContactCompanyEmail;
use App\Models\EmailMarketingTemplate;
use App\Models\Lead;
use App\Models\LeadHistory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendStageChangeEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = 10;

    protected $leadId;
    protected $templateId;

    public function __construct($leadId, $templateId)
    {
        $this->leadId = $leadId;
        $this->templateId = $templateId;
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (!$lead) {
            Log::warning("SendStageChangeEmailJob: Lead #{$this->leadId} not found.");
            return;
        }

        if (!$lead->contact_id) {
            Log::warning("SendStageChangeEmailJob: Lead #{$this->leadId} has no contact associated.");
            return;
        }

        $template = EmailMarketingTemplate::with('connectWebsite')->find($this->templateId);
        if (!$template) {
            Log::error("SendStageChangeEmailJob: Template ID {$this->templateId} not found.");
            return;
        }

        if (!$template->external_id) {
            Log::warning("SendStageChangeEmailJob: Template #{$template->id} has no external_id configured.");
            return;
        }

        $emails = ContactCompanyEmail::where('contact_id', $lead->contact_id)
            ->pluck('email')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($emails)) {
            Log::warning("SendStageChangeEmailJob: No email addresses found for Contact #{$lead->contact_id}.");
            return;
        }

        $baseUrl = '';
        if ($template->connectWebsite && $template->connectWebsite->url) {
            $fullUrl = $template->connectWebsite->url;
            if (str_contains($fullUrl, '/api')) {
                $baseUrl = explode('/api', $fullUrl)[0];
            } else {
                $baseUrl = rtrim($fullUrl, '/');
            }
        }

        $successCount = 0;

        foreach ($emails as $emailAddress) {
            Log::info("SendStageChangeEmailJob: Initiating Target: {$emailAddress}, Template External ID: {$template->external_id}");

            try {
                $payload = json_encode([
                    'template_id' => $template->external_id,
                    'email' => $emailAddress,
                ]);

                $parts = parse_url($baseUrl . '/api/send-template');
                $scheme = $parts['scheme'] ?? 'http';
                $host = $parts['host'];
                $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
                $path = $parts['path'] ?? '/';
                $remote = ($scheme === 'https' ? 'ssl://' : '') . $host . ':' . $port;

                $context = stream_context_create([
                    'ssl' => [
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                        'allow_self_signed' => true,
                    ],
                ]);

                $fp = @stream_socket_client($remote, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
                if ($fp) {
                    $req = "POST {$path} HTTP/1.1\r\n";
                    $req .= "Host: {$host}\r\n";
                    $req .= "Content-Type: application/json\r\n";
                    $req .= 'Content-Length: ' . strlen($payload) . "\r\n";
                    $req .= "Connection: Close\r\n\r\n";
                    $req .= $payload;

                    stream_set_blocking($fp, true);
                    stream_set_timeout($fp, 5);
                    fwrite($fp, $req);

                    $response = '';
                    while (! feof($fp)) {
                        $response .= fread($fp, 512);
                        $info = stream_get_meta_data($fp);
                        if ($info['timed_out']) {
                            break;
                        }
                    }
                    fclose($fp);

                    Log::info("SendStageChangeEmailJob: Request sent to {$baseUrl}{$path} for {$emailAddress}. Response (truncated): " . substr($response, 0, 300));
                    $successCount++;
                } else {
                    Log::error("SendStageChangeEmailJob: Socket connection failed to {$baseUrl}{$path} for {$emailAddress}: {$errstr} (Code: {$errno})");
                }
            } catch (\Exception $e) {
                Log::error("SendStageChangeEmailJob: Call failed for {$emailAddress} due to exception: " . $e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        if ($successCount > 0) {
            LeadHistory::create([
                'lead_id' => $lead->id,
                'user_id' => $lead->assigned_to,
                'action' => 'Email Sent (Stage Rule)',
                'description' => "Successfully dispatched email template \"{$template->name}\" to {$successCount} address(es).",
            ]);
        }
    }
}
