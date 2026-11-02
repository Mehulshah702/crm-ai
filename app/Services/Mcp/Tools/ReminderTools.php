<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\LeadReminder;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lead reminders: the bell entries added from a lead's composer (Reminder)
 * and by Stage Change Rules. A reminder made here also gets the same
 * "reminder_added" timeline entry the composer writes, and edits/deletes keep
 * that entry in step, so it reads the same on the lead as one made in the UI.
 */
class ReminderTools
{
    use ActsAsAdmin;

    public function list(User $admin, array $args): array
    {
        $status = $args['status'] ?? 'pending';
        if (!in_array($status, ['pending', 'done', 'all'], true)) {
            throw new McpToolException('status must be pending, done or all.');
        }

        $from  = $this->parseDate($args['from'] ?? null, 'from');
        $to    = $this->parseDate($args['to'] ?? null, 'to');
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));

        $query = $this->scoped($admin)
            ->with(['lead.contact', 'lead.pipeline', 'creator:id,name'])
            ->when(!empty($args['lead_id']), fn ($q) => $q->where('lead_id', (int) $args['lead_id']))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($from, fn ($q) => $q->where('remind_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('remind_at', '<=', $to->copy()->endOfDay()))
            ->orderBy('remind_at')->orderBy('id');

        $total = (clone $query)->count();

        return [
            'total'     => $total,
            'truncated' => $total > $limit,
            'reminders' => $query->limit($limit)->get()->map(fn (LeadReminder $r) => $this->row($r))->values(),
        ];
    }

    public function create(User $admin, array $args): array
    {
        $leadId = (int) ($args['lead_id'] ?? 0);
        $lead   = Lead::where('admin_id', $this->adminIdOf($admin))->find($leadId)
            ?? throw new McpToolException("Lead {$leadId} was not found for this tenant.");

        $remindAt = $this->futureDate($args['remind_at'] ?? null);
        $details  = $this->details($args) ?? ('Reminder set for ' . $this->stamp($remindAt));

        $reminder = DB::transaction(function () use ($lead, $admin, $remindAt, $details) {
            $reminder = LeadReminder::create([
                'lead_id'     => $lead->id,
                'pipeline_id' => $lead->pipeline_id,
                'created_by'  => $admin->id,
                'remind_at'   => $remindAt,
                'details'     => $details,
                'status'      => 'pending',
            ]);

            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $admin->id,
                'action'      => 'reminder_added',
                'description' => $details,
                'meta'        => ['remind_at' => $this->stamp($remindAt), 'reminder_id' => $reminder->id],
            ]);

            return $reminder;
        });

        return $this->row($reminder->load(['lead.contact', 'lead.pipeline', 'creator:id,name']));
    }

    public function update(User $admin, array $args): array
    {
        $reminder = $this->owned($admin, $args);

        $data = [];
        if (array_key_exists('remind_at', $args)) {
            $data['remind_at'] = $this->futureDate($args['remind_at']);
        }
        if (array_key_exists('details', $args)) {
            $data['details'] = $this->details($args)
                ?? throw new McpToolException('details cannot be empty.');
        }
        if (array_key_exists('status', $args)) {
            if (!in_array($args['status'], ['pending', 'done'], true)) {
                throw new McpToolException('status must be pending or done.');
            }
            $data['status'] = $args['status'];
        }

        if (!$data) {
            throw new McpToolException('Nothing to update — pass at least one of remind_at, details, status.');
        }

        DB::transaction(function () use ($reminder, $data) {
            $reminder->update($data);

            foreach ($this->timelineEntries($reminder) as $entry) {
                $meta = (array) $entry->meta;
                if (isset($data['remind_at'])) {
                    $meta['remind_at'] = $this->stamp($reminder->remind_at);
                }
                $entry->update([
                    'description' => $data['details'] ?? $entry->description,
                    'meta'        => $meta,
                ]);
            }
        });

        return $this->row($reminder->fresh(['lead.contact', 'lead.pipeline', 'creator:id,name']));
    }

    public function delete(User $admin, array $args): array
    {
        $reminder = $this->owned($admin, $args);

        DB::transaction(function () use ($reminder) {
            $this->timelineEntries($reminder)->each->delete();
            $reminder->delete();
        });

        return ['deleted_reminder_id' => $reminder->id, 'lead_id' => $reminder->lead_id];
    }

    private function scoped(User $admin)
    {
        $adminId = $this->adminIdOf($admin);

        return LeadReminder::whereHas('lead', fn ($q) => $q->where('admin_id', $adminId));
    }

    private function owned(User $admin, array $args): LeadReminder
    {
        $id = (int) ($args['reminder_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('reminder_id is required. Use list_reminders.');
        }

        return $this->scoped($admin)->find($id)
            ?? throw new McpToolException("Reminder {$id} was not found for this tenant.");
    }

    private function timelineEntries(LeadReminder $reminder)
    {
        return LeadHistory::where('lead_id', $reminder->lead_id)
            ->where('action', 'reminder_added')
            ->whereJsonContains('meta->reminder_id', $reminder->id)
            ->get();
    }

    private function details(array $args): ?string
    {
        $details = trim((string) ($args['details'] ?? ''));
        if (mb_strlen($details) > 5000) {
            throw new McpToolException('details must be 5000 characters or fewer.');
        }

        return $details === '' ? null : $details;
    }

    private function futureDate(mixed $value): Carbon
    {
        $at = $this->parseDate($value, 'remind_at')
            ?? throw new McpToolException('remind_at is required, e.g. 2026-10-30 15:00.');

        if ($at->lt(today())) {
            throw new McpToolException('remind_at cannot be in the past.');
        }

        return $at;
    }

    private function parseDate(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            throw new McpToolException("{$field} must be a date or date-time, e.g. 2026-10-30 or 2026-10-30 15:00.");
        }
    }

    /** The datetime-local format the composer posts, which the timeline renders from. */
    private function stamp(Carbon $at): string
    {
        return $at->format('Y-m-d\TH:i');
    }

    private function row(LeadReminder $r): array
    {
        $lead = $r->lead;

        return [
            'id'         => $r->id,
            'remind_at'  => $r->remind_at->format('Y-m-d H:i'),
            'details'    => $r->details,
            'status'     => $r->status,
            'overdue'    => $r->status === 'pending' && $r->remind_at->isPast(),
            'lead'       => $lead ? ['id' => $lead->id, 'title' => $lead->title] : null,
            'contact'    => $lead?->contact?->name,
            'pipeline'   => ['id' => $lead?->pipeline_id, 'name' => $lead?->pipeline?->name],
            'created_by' => $r->creator?->name,
        ];
    }
}
