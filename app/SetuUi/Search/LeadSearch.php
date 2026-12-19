<?php

namespace App\SetuUi\Search;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kommo-style advanced search for the pipeline (board, list, select-all, export).
 *
 * Hooked into PipelineController::leadQuery(), so every view of the pipeline
 * reads the same result set. All parameters are prefixed "x_" so they never
 * collide with SetuCRM's own "Refine Audience" keys. Every condition is
 * AND-combined; multi-value fields match any of their values.
 */
class LeadSearch
{
    /** Task = pending reminder or open follow-up on the lead. */
    private const OPEN_FOLLOWUP = ['pending', 'in_progress', 'rescheduled'];

    public static function apply($query, Request $request): void
    {
        $in = fn (string $k) => self::list($request->input($k));
        $str = fn (string $k) => trim((string) $request->input($k, ''));
        $user = auth()->user();

        // Quick presets (left column of the panel). Several can be combined.
        foreach ($in('x_preset') as $preset) {
            match ($preset) {
                'mine' => $query->where('leads.assigned_to', $user->id),
                'open', 'won', 'lost' => $query->where('leads.status', $preset),
                'no_tasks' => self::withoutTasks($query),
                'overdue' => self::withTasks($query, null, now()),
                'today' => self::withTasks($query, now()->startOfDay(), now()->endOfDay()),
                'whatsapp' => $query->whereIn('leads.id', DB::table('walite_lead_origins')->select('lead_id')),
                'unassigned' => $query->whereNull('leads.assigned_to'),
                default => null,
            };
        }

        self::dateRange($query, 'leads.created_at', $str('x_created'), $str('x_created_from'), $str('x_created_to'));
        self::dateRange($query, 'leads.updated_at', $str('x_updated'), $str('x_updated_from'), $str('x_updated_to'));

        if ($ids = self::ints($in('x_users'))) {
            $query->whereIn('leads.assigned_to', $ids);
        }
        if ($ids = self::ints($in('x_stages'))) {
            $query->whereIn('leads.stage_id', $ids);
        }
        if ($v = array_values(array_intersect($in('x_status'), ['open', 'won', 'lost']))) {
            $query->whereIn('leads.status', $v);
        }
        if ($v = array_values(array_intersect($in('x_priority'), \App\Models\Lead::PRIORITIES))) {
            $query->whereIn('leads.priority', $v);
        }
        if ($ids = self::ints($in('x_sources'))) {
            $query->where(fn ($q) => $q->whereIn('leads.source_id', $ids)
                ->orWhereHas('contact', fn ($c) => $c->whereIn('source_id', $ids)));
        }

        // Tags: any (default) or all of the chosen tags; "none" = untagged.
        $tagIds = self::ints($in('x_tags'));
        if ($tagIds) {
            if ($str('x_tag_mode') === 'all') {
                foreach ($tagIds as $id) {
                    $query->whereHas('tags', fn ($t) => $t->where('tags.id', $id));
                }
            } else {
                $query->whereHas('tags', fn ($t) => $t->whereIn('tags.id', $tagIds));
            }
        }
        if ($ids = self::ints($in('x_exclude_tags'))) {        // leave out leads with any of these tags
            $query->whereDoesntHave('tags', fn ($t) => $t->whereIn('tags.id', $ids));
        }
        if ($str('x_no_tags') === '1') {
            $query->whereDoesntHave('tags');
        }

        // Tasks dropdown.
        match ($str('x_tasks')) {
            'none' => self::withoutTasks($query),
            'any' => self::withTasks($query, null, null),
            'overdue' => self::withTasks($query, null, now()),
            'today' => self::withTasks($query, now()->startOfDay(), now()->endOfDay()),
            'tomorrow' => self::withTasks($query, now()->addDay()->startOfDay(), now()->addDay()->endOfDay()),
            'week' => self::withTasks($query, now()->startOfWeek(), now()->endOfWeek()),
            default => null,
        };

        // Sale value range.
        if (is_numeric($v = $str('x_value_min'))) {
            $query->where('leads.value', '>=', (float) $v);
        }
        if (is_numeric($v = $str('x_value_max'))) {
            $query->where('leads.value', '<=', (float) $v);
        }

        // Contact & company fields.
        $phone = preg_replace('/\D+/', '', $str('x_phone'));
        $email = $str('x_email');
        $company = $str('x_company');
        $contact = $str('x_contact');
        $loc = array_filter([
            'city' => $str('x_city'), 'state' => $str('x_state'), 'district' => $str('x_district'),
            'taluka' => $str('x_taluka'), 'zip_code' => $str('x_zip'), 'country' => $str('x_country'),
        ], fn ($v) => $v !== '');
        $contactTypes = self::ints($in('x_contact_types'));

        if ($phone !== '' || $email !== '' || $company !== '' || $contact !== '' || $loc || $contactTypes) {
            $query->whereHas('contact', function ($c) use ($phone, $email, $company, $contact, $loc, $contactTypes) {
                if ($contact !== '') {
                    $c->where('name', 'like', '%'.$contact.'%');
                }
                if ($phone !== '') {
                    // Stored numbers are mixed (+91 98…, 98…); compare digits only, last 10 at most.
                    $tail = strlen($phone) > 10 ? substr($phone, -10) : $phone;
                    $c->whereHas('phones', fn ($p) => $p->whereRaw(
                        "REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''),'(','') LIKE ?", ['%'.$tail.'%']));
                }
                if ($email !== '') {
                    $c->whereHas('emails', fn ($e) => $e->where('email', 'like', '%'.$email.'%'));
                }
                if ($company !== '') {
                    $c->whereHas('companies', fn ($co) => $co->where('name', 'like', '%'.$company.'%'));
                }
                foreach ($loc as $col => $val) {
                    $c->where($col, 'like', '%'.$val.'%');
                }
                if ($contactTypes) {
                    $c->whereIn('contact_type_id', $contactTypes);
                }
            });
        }
    }

    /** Leads that have at least one open task, optionally due inside [from, to]. */
    private static function withTasks($query, ?Carbon $from, ?Carbon $to): void
    {
        $query->where(function ($q) use ($from, $to) {
            $q->whereExists(function ($s) use ($from, $to) {
                $s->from('lead_reminders')->whereColumn('lead_reminders.lead_id', 'leads.id')
                    ->where('lead_reminders.status', 'pending');
                if ($from) {
                    $s->where('lead_reminders.remind_at', '>=', $from);
                }
                if ($to) {
                    $s->where('lead_reminders.remind_at', '<=', $to);
                }
            })->orWhereExists(function ($s) use ($from, $to) {
                $s->from('followups')->whereColumn('followups.lead_id', 'leads.id')
                    ->whereIn('followups.status', self::OPEN_FOLLOWUP);
                if ($from) {
                    $s->where('followups.followup_date', '>=', $from);
                }
                if ($to) {
                    $s->where('followups.followup_date', '<=', $to);
                }
            });
        });
    }

    private static function withoutTasks($query): void
    {
        $query->whereNotExists(fn ($s) => $s->from('lead_reminders')->whereColumn('lead_reminders.lead_id', 'leads.id')
            ->where('lead_reminders.status', 'pending'))
            ->whereNotExists(fn ($s) => $s->from('followups')->whereColumn('followups.lead_id', 'leads.id')
                ->whereIn('followups.status', self::OPEN_FOLLOWUP));
    }

    /** Preset (today / yesterday / week / last_week / month / last_month / 7d / 30d / custom) or explicit dates. */
    private static function dateRange($query, string $column, string $preset, string $from, string $to): void
    {
        [$a, $b] = match ($preset) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'week' => [now()->startOfWeek(), now()->endOfWeek()],
            'last_week' => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            '30d' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            default => [self::date($from, false), self::date($to, true)],
        };
        if ($a) {
            $query->where($column, '>=', $a);
        }
        if ($b) {
            $query->where($column, '<=', $b);
        }
    }

    private static function date(string $v, bool $end): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $d = Carbon::createFromFormat('Y-m-d', $v);

        return $end ? $d->endOfDay() : $d->startOfDay();
    }

    /** Accepts arrays or comma-separated strings (GET from jQuery or a saved search). */
    private static function list($v): array
    {
        if ($v === null || $v === '') {
            return [];
        }
        $v = is_array($v) ? $v : explode(',', (string) $v);

        return array_values(array_filter(array_map(fn ($x) => trim((string) $x), $v), fn ($x) => $x !== ''));
    }

    private static function ints(array $v): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $v))));
    }
}
