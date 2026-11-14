<?php

namespace App\Services\Webhooks;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadOrder;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Turns CRM records into the JSON a receiving system gets.
 *
 * This is the public contract of the webhooks: add fields freely, but do
 * not rename or remove one without telling the companies that use it.
 */
class WebhookPayload
{
    /** The outer envelope every request body has. */
    public static function envelope(int $adminId, string $event, array $data): array
    {
        $account = User::query()->select(['id', 'name', 'domain'])->find($adminId);

        return [
            'id' => (string) Str::uuid(),         // event id: use it to ignore duplicates
            'event' => $event,
            'created_at' => now()->toIso8601String(),
            'account' => [
                'id' => $adminId,
                'name' => $account?->name,
                'domain' => $account?->domain,
            ],
            'data' => $data,
        ];
    }

    /** ['lead' => [...]] / ['contact' => [...]] / ... for any supported record. */
    public static function forSubject(Model $subject): array
    {
        // Work on a copy: relations loaded here must not stick to the model
        // the controller is still using (a cached "stage" relation would go
        // stale if the same request then moved the lead again).
        $subject = (clone $subject)->setRelations([]);

        return match (true) {
            $subject instanceof Lead => ['lead' => self::lead($subject)],
            $subject instanceof Contact => ['contact' => self::contact($subject)],
            $subject instanceof Followup => ['followup' => self::followup($subject)],
            $subject instanceof Notes => ['note' => self::note($subject)],
            $subject instanceof LeadOrder => ['order' => self::order($subject)],
            $subject instanceof WhatsappMessage => ['message' => self::whatsappMessage($subject)],
            default => [],
        };
    }

    public static function lead(Lead $lead): array
    {
        $lead->loadMissing(['contact.phones', 'contact.emails', 'pipeline', 'stage', 'source', 'assignee', 'tags']);

        return [
            'id' => $lead->id,
            'title' => $lead->title,
            'status' => $lead->status,
            'value' => $lead->value !== null ? (float) $lead->value : null,
            'priority' => $lead->priority,
            'pipeline' => self::ref($lead->pipeline),
            'stage' => self::ref($lead->stage),
            'source' => self::ref($lead->source),
            'assigned_to' => self::user($lead->assignee),
            'tags' => $lead->tags->pluck('name')->values()->all(),
            'contact' => $lead->contact ? self::contact($lead->contact) : null,
            'url' => self::leadUrl($lead),
            'created_at' => optional($lead->created_at)->toIso8601String(),
            'updated_at' => optional($lead->updated_at)->toIso8601String(),
        ];
    }

    public static function contact(Contact $contact): array
    {
        $contact->loadMissing(['phones', 'emails', 'source']);

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'phones' => $contact->phones->pluck('phone')->filter()->values()->all(),
            'emails' => $contact->emails->pluck('email')->filter()->values()->all(),
            'address' => $contact->address,
            'city' => $contact->city,
            'taluka' => $contact->taluka,
            'district' => $contact->district,
            'state' => $contact->state,
            'country' => $contact->country,
            'zip_code' => $contact->zip_code,
            'source' => self::ref($contact->source),
            'meta_detail' => $contact->meta_detail,
            'created_at' => optional($contact->created_at)->toIso8601String(),
            'updated_at' => optional($contact->updated_at)->toIso8601String(),
        ];
    }

    public static function followup(Followup $followup): array
    {
        $followup->loadMissing(['lead.contact.phones', 'lead.contact.emails']);
        $lead = $followup->lead;

        return [
            'id' => $followup->id,
            'type' => $followup->type,
            'title' => $followup->title,
            'description' => $followup->description,
            'status' => $followup->status,
            'priority' => $followup->priority,
            'followup_date' => optional($followup->followup_date)->toIso8601String(),
            'completed_at' => $followup->completed_at ? (string) $followup->completed_at : null,
            'stage' => self::ref(PiplelineStages::find($followup->stage_id)),
            'lead' => $lead ? self::leadSummary($lead) : null,
            'created_at' => optional($followup->created_at)->toIso8601String(),
        ];
    }

    public static function note(Notes $note): array
    {
        $lead = $note->lead_id ? Lead::with('contact')->find($note->lead_id) : null;

        return [
            'id' => $note->id,
            'note' => $note->note,
            'lead' => $lead ? self::leadSummary($lead) : null,
            'contact' => $note->contact ? ['id' => $note->contact->id, 'name' => $note->contact->name] : null,
            'created_by' => self::user(User::find($note->created_by)),
            'created_at' => optional($note->created_at)->toIso8601String(),
        ];
    }

    public static function order(LeadOrder $order): array
    {
        $lead = $order->lead_id ? Lead::with('contact')->find($order->lead_id) : null;

        return [
            'id' => $order->id,
            'invoice_id' => $order->invoice_id,
            'order_value' => $order->order_value !== null ? (float) $order->order_value : null,
            'date' => optional($order->date)->toDateString(),
            'lead' => $lead ? self::leadSummary($lead) : null,
            'created_at' => optional($order->created_at)->toIso8601String(),
        ];
    }

    public static function whatsappMessage(WhatsappMessage $message): array
    {
        $lead = $message->lead_id ? Lead::withTrashed()->find($message->lead_id) : null;
        $contact = $message->contact_id ? Contact::withTrashed()->find($message->contact_id) : null;
        $meta = $message->meta ?? [];

        return [
            'id' => $message->id,
            'direction' => $message->direction,          // inbound | outbound
            'phone' => $message->phone,                  // the customer's number
            'body' => $message->body,
            'template_name' => $message->template_name,
            'source' => $message->source,                // reply, bulk, stage_rule, lead_chat ...
            'status' => $message->status,
            'error' => $message->error,
            'provider_message_id' => $message->provider_message_id,
            'customer_name' => $meta['customer_name'] ?? null,
            'sent_at' => optional($message->sent_at)->toIso8601String(),
            'lead' => $lead ? self::leadSummary($lead) : null,
            'contact' => $contact ? ['id' => $contact->id, 'name' => $contact->name] : null,
        ];
    }

    /** Short lead block used inside follow-up / note / order payloads. */
    public static function leadSummary(Lead $lead): array
    {
        $lead->loadMissing(['contact.phones', 'contact.emails', 'pipeline', 'stage']);

        return [
            'id' => $lead->id,
            'title' => $lead->title,
            'pipeline' => self::ref($lead->pipeline),
            'stage' => self::ref($lead->stage),
            'contact' => $lead->contact ? [
                'id' => $lead->contact->id,
                'name' => $lead->contact->name,
                'phones' => $lead->contact->phones->pluck('phone')->filter()->values()->all(),
                'emails' => $lead->contact->emails->pluck('email')->filter()->values()->all(),
            ] : null,
        ];
    }

    public static function stageRef(?int $stageId): ?array
    {
        return $stageId ? self::ref(PiplelineStages::find($stageId)) : null;
    }

    public static function pipelineRef(?int $pipelineId): ?array
    {
        return $pipelineId ? self::ref(Pipeline::find($pipelineId)) : null;
    }

    public static function userRef(?int $userId): ?array
    {
        return $userId ? self::user(User::find($userId)) : null;
    }

    private static function ref(?Model $model): ?array
    {
        return $model ? ['id' => $model->getKey(), 'name' => $model->name] : null;
    }

    private static function user(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null;
    }

    private static function leadUrl(Lead $lead): ?string
    {
        try {
            return route('admin.leads.show', $lead->id);
        } catch (\Throwable) {
            return null; // route name differs: leave the link out rather than fail
        }
    }
}
