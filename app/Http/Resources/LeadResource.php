<?php

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin Lead */
class LeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status,
            'priority' => $this->priority,
            'value' => $this->value,
            'source' => $this->source ? ['id' => $this->source->id, 'name' => $this->source->name] : null,
            'pipeline' => $this->pipeline ? ['id' => $this->pipeline->id, 'name' => $this->pipeline->name] : null,
            'stage' => $this->stage ? ['id' => $this->stage->id, 'name' => $this->stage->name] : null,
            'assigned_to' => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
                'email' => $this->assignee->email,
                'phone' => $this->assignee->phone,
            ] : null,
            'tags' => $this->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values(),
            'orders' => $this->orders->map(fn ($o) => [
                'id' => $o->id,
                'invoice_id' => $o->invoice_id,
                'order_value' => $o->order_value,
                'date' => $o->date?->toDateString(),
                'created_at' => $o->created_at?->toIso8601String(),
            ])->values(),
            // Null when the lead's contact has been deleted.
            'contact' => $this->contact ? new ContactResource($this->contact) : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at
                ? Carbon::parse($this->last_activity_at)->toIso8601String()
                : null,
        ];
    }
}
