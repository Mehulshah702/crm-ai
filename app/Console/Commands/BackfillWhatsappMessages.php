<?php

namespace App\Console\Commands;

use App\Models\BulkWhatsappRecipient;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappMessage;
use App\Services\WhatsappApiService;
use Illuminate\Console\Command;

/**
 * Backfills the whatsapp_messages log from already-processed bulk WhatsApp
 * recipients. Needed for sends that happened before per-message logging existed
 * (or that a stale queue worker processed with old code). Idempotent: each
 * recipient is tagged in meta->bulk_recipient_id and skipped on re-run.
 *
 * Only bulk sends can be backfilled — stage-change automation kept no
 * per-recipient record, so those historical sends cannot be reconstructed.
 */
class BackfillWhatsappMessages extends Command
{
    protected $signature = 'whatsapp:backfill-messages {--lead= : Only backfill this lead id}';

    protected $description = 'Backfill whatsapp_messages from processed bulk WhatsApp recipients';

    public function handle(): int
    {
        // Bulk gate: a backfill is one bulk batch.
        return (int) \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::SYSTEM, fn () => $this->work());
    }

    protected function work(): int
    {
        $svc = new WhatsappApiService('x', 'y'); // creds unused for rendering

        $query = BulkWhatsappRecipient::with('batch')
            ->whereIn('status', ['sent', 'failed']);

        if ($this->option('lead')) {
            $query->where('lead_id', (int) $this->option('lead'));
        }

        $created = 0;
        $skipped = 0;

        $query->orderBy('id')->chunk(200, function ($recipients) use ($svc, &$created, &$skipped) {
            foreach ($recipients as $r) {
                // Idempotency: skip if this recipient was already backfilled/logged.
                $exists = WhatsappMessage::where('meta->bulk_recipient_id', $r->id)->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $batch    = $r->batch;
                $template  = $batch && $batch->whatsapp_api_template_id
                    ? WhatsappApiTemplate::find($batch->whatsapp_api_template_id)
                    : null;

                $crmData = $this->buildCrmData($r);
                $body    = $template
                    ? $svc->renderBody($template->template_components ?? [], $batch->variable_mappings ?? [], $crmData)
                    : '';

                $when = $r->sent_at ?? $r->updated_at ?? $r->created_at;

                $msg = new WhatsappMessage([
                    'admin_id'                 => $batch?->admin_id,
                    'lead_id'                  => $r->lead_id,
                    'contact_id'               => $r->contact_id,
                    'phone'                    => $svc->normalizePhone($r->phone ?? ''),
                    'direction'                => 'outbound',
                    'source'                   => 'bulk',
                    'whatsapp_api_template_id' => $template?->id,
                    'template_name'            => $template?->template_name,
                    'body'                     => $body,
                    'status'                   => $r->status,
                    'error'                    => $r->error,
                    'meta'                     => ['bulk_recipient_id' => $r->id, 'backfilled' => true],
                    'sent_at'                  => $when,
                ]);
                // Preserve the original send time for chronological ordering.
                $msg->timestamps = false;
                $msg->created_at = $when;
                $msg->updated_at = $when;
                $msg->save();

                $created++;
            }
        });

        $this->info("Backfill complete: {$created} logged, {$skipped} already present.");
        return self::SUCCESS;
    }

    /**
     * Mirror of SendBulkWhatsappJob::buildCrmData so the rendered body matches
     * exactly what was sent.
     */
    private function buildCrmData(BulkWhatsappRecipient $recipient): array
    {
        $lead    = $recipient->lead_id ? Lead::with(['contact', 'stage', 'pipeline'])->find($recipient->lead_id) : null;
        $contact = $lead?->contact ?: ($recipient->contact_id ? Contact::find($recipient->contact_id) : null);

        $email = $contact?->emails()->whereNull('company_id')->value('email') ?? '';
        $phone = $recipient->phone ?: ($contact?->phones()->whereNull('company_id')->value('phone') ?? '');

        return [
            'contact.name'  => $contact?->name ?? $recipient->name ?? '',
            'contact.phone' => $phone,
            'contact.email' => $email,
            'lead.title'    => $lead?->title ?? '',
            'lead.value'    => $lead?->value ?? '',
            'lead.status'   => $lead?->status ?? '',
            'pipeline.name' => $lead?->pipeline?->name ?? $recipient->pipeline_name ?? '',
            'stage.name'    => $lead?->stage?->name ?? $recipient->stage_name ?? '',
            'date.today'    => now()->format('d M Y'),
        ];
    }
}
