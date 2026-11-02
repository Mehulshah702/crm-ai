<?php

namespace App\Jobs;

use App\Models\BulkEmailBatch;
use App\Models\BulkEmailRecipient;
use App\Models\EmailMarketingTemplate;
use App\Models\LeadHistory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendBulkEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $backoff = 10;

    public int $recipientId;
    public string $baseUrl;

    public function __construct(int $recipientId, string $baseUrl = '')
    {
        $this->recipientId = $recipientId;
        $this->baseUrl     = $baseUrl;
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $recipient = BulkEmailRecipient::with('batch')->find($this->recipientId);
        if (!$recipient) {
            Log::warning("SendBulkEmailJob: Recipient #{$this->recipientId} not found.");
            return;
        }

        // Guard against double-sends: only process rows that are queued.
        if ($recipient->status !== 'pending') {
            return;
        }

        $batch = $recipient->batch;
        if (!$batch) {
            return;
        }

        $recipient->update(['status' => 'sending', 'attempts' => $recipient->attempts + 1]);

        $template = $batch->email_marketing_template_id
            ? EmailMarketingTemplate::with('connectWebsite')->find($batch->email_marketing_template_id)
            : null;

        if (!$template) {
            $this->markFailed($recipient, 'Email template not found.');
            return;
        }
        if (empty($template->external_id)) {
            $this->markFailed($recipient, 'Template has no external ID configured.');
            return;
        }
        if (empty($recipient->email)) {
            $this->markFailed($recipient, 'No email address.');
            return;
        }

        // The send API is derived from the template's connected website. Prefer
        // the base URL resolved by the controller, but fall back to the
        // template's own connect website so the job is self-sufficient on retry.
        $baseUrl = $this->baseUrl ?: $this->baseUrlFromTemplate($template);
        if ($baseUrl === '') {
            $this->markFailed($recipient, 'Connected website URL is not configured.');
            return;
        }

        $result = $this->sendViaConnectWebsite($baseUrl, $template->external_id, $recipient->email);

        if ($result['ok']) {
            $recipient->update([
                'status'  => 'sent',
                'error'   => null,
                'sent_at' => now(),
            ]);
            $this->logToLeadTimeline($recipient, $batch, $template);
        } else {
            $this->markFailed($recipient, $result['error']);
        }

        $batch->refreshCounts();
    }

    /**
     * Record a timeline entry on the lead so bulk sends show up in the lead
     * history feed. Only applies to pipeline-sourced recipients tied to a lead;
     * data-source recipients have no lead timeline to appear in.
     */
    private function logToLeadTimeline(BulkEmailRecipient $recipient, BulkEmailBatch $batch, EmailMarketingTemplate $template): void
    {
        if (!$recipient->lead_id) {
            return;
        }

        $batchLabel = $batch->name ? " \"{$batch->name}\"" : '';

        LeadHistory::create([
            'lead_id'     => $recipient->lead_id,
            'user_id'     => $batch->created_by,
            'action'      => 'Email Sent (Bulk)',
            'description' => "Sent Bulk Email{$batchLabel} using template \"{$template->name}\" to {$recipient->email}.",
        ]);
    }

    /**
     * If the job blows up unexpectedly (exhausted retries), record the failure
     * so the recipient doesn't get stuck in "sending".
     */
    public function failed(\Throwable $e): void
    {
        $recipient = BulkEmailRecipient::with('batch')->find($this->recipientId);
        if ($recipient && in_array($recipient->status, ['pending', 'sending'], true)) {
            $recipient->update([
                'status' => 'failed',
                'error'  => 'Job failed: ' . $e->getMessage(),
            ]);
            $recipient->batch?->refreshCounts();
        }
    }

    private function markFailed(BulkEmailRecipient $recipient, string $error): void
    {
        $recipient->update(['status' => 'failed', 'error' => $error]);
        $recipient->batch?->refreshCounts();
    }

    /**
     * Derive the API base URL from a template's connect website, mirroring
     * SendStageChangeEmailJob (strip everything from "/api" onward).
     */
    private function baseUrlFromTemplate(EmailMarketingTemplate $template): string
    {
        $url = $template->connectWebsite->url ?? '';
        if ($url === '') {
            return '';
        }
        if (str_contains($url, '/api')) {
            return explode('/api', $url)[0];
        }
        return rtrim($url, '/');
    }

    /**
     * POST {template_id, email} to {baseUrl}/api/send-template over a raw socket
     * (same transport as the stage-change email jobs), then treat a 2xx HTTP
     * status line as success. Returns ['ok' => bool, 'error' => string].
     */
    private function sendViaConnectWebsite(string $baseUrl, $externalId, string $email): array
    {
        try {
            $payload = json_encode([
                'template_id' => $externalId,
                'email'       => $email,
            ]);

            $parts  = parse_url($baseUrl . '/api/send-template');
            $scheme = $parts['scheme'] ?? 'http';
            $host   = $parts['host'] ?? '';
            $port   = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            $path   = $parts['path'] ?? '/';
            $remote = ($scheme === 'https' ? 'ssl://' : '') . $host . ':' . $port;

            if ($host === '') {
                return ['ok' => false, 'error' => 'Invalid connected website URL.'];
            }

            $context = stream_context_create([
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ]);

            $fp = @stream_socket_client($remote, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
            if (!$fp) {
                return ['ok' => false, 'error' => "Connection failed: {$errstr} ({$errno})"];
            }

            $req  = "POST {$path} HTTP/1.1\r\n";
            $req .= "Host: {$host}\r\n";
            $req .= "Content-Type: application/json\r\n";
            $req .= 'Content-Length: ' . strlen($payload) . "\r\n";
            $req .= "Connection: Close\r\n\r\n";
            $req .= $payload;

            stream_set_blocking($fp, true);
            stream_set_timeout($fp, 5);
            fwrite($fp, $req);

            $response = '';
            while (!feof($fp)) {
                $response .= fread($fp, 512);
                $info = stream_get_meta_data($fp);
                if ($info['timed_out']) {
                    break;
                }
            }
            fclose($fp);

            Log::info("SendBulkEmailJob: Sent to {$email} via {$baseUrl}{$path}. Response (truncated): " . substr($response, 0, 300));

            // Parse the HTTP status line: "HTTP/1.1 200 OK".
            $statusLine = strtok($response, "\r\n") ?: '';
            if (preg_match('#HTTP/\d\.\d\s+(\d{3})#', $statusLine, $m)) {
                $code = (int) $m[1];
                if ($code >= 200 && $code < 300) {
                    return ['ok' => true, 'error' => ''];
                }
                return ['ok' => false, 'error' => "Website responded {$code}."];
            }

            // No parseable status line but the socket exchange completed — treat
            // an empty/opaque response as a failure worth retrying rather than a
            // silent success.
            return ['ok' => false, 'error' => 'No valid response from website.'];
        } catch (\Exception $e) {
            return ['ok' => false, 'error' => 'Send error: ' . $e->getMessage()];
        }
    }
}
