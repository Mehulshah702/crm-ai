<?php

namespace App\SetuPro\Console;

use App\SetuPro\Services\Ai;
use App\SetuPro\Services\Insights;
use App\SetuPro\Services\LeadContext;
use App\SetuPro\Services\Pro;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Every morning: each person gets one notification listing their quiet leads, with AI advice when AI is set up. */
class NudgesCommand extends Command
{
    protected $signature = 'pro:nudges {--user=} {--dry}';
    protected $description = 'Tell each salesperson which leads have not been contacted for some days';

    public function handle(): int
    {
        $users = DB::table('users')->whereNotNull('admin_id')->when($this->option('user'), fn ($q, $u) => $q->where('id', $u))->get(['id', 'admin_id', 'name']);
        foreach ($users as $u) {
            if (! Ai::feature('nudges', (int) $u->admin_id)) {
                continue;
            }
            $stale = Insights::staleLeads((int) $u->admin_id, (int) $u->id, (int) config('setupro.nudge_max', 8));
            // No AI advice about leads whose AI switch is off.
            $off = \App\Services\LeadAi::disabledAmong(array_column($stale, 'id'));
            $stale = array_values(array_filter($stale, fn ($l) => ! in_array((int) $l['id'], $off, true)));
            if (! $stale) {
                continue;
            }
            $advice = null;
            if (Ai::ready((int) $u->admin_id)) {
                try {
                    $ctx = collect($stale)->take(5)->map(fn ($l) => LeadContext::text($l['id'], 12))->implode("\n\n---\n\n");
                    $advice = Ai::chat([
                        ['role' => 'system', 'content' => 'You coach an Indian salesperson. For each lead below (max 5), write ONE line: "#id Name — why to call now + what to say" (max 22 words). Plain text lines, no intro.'],
                        ['role' => 'user', 'content' => $ctx],
                    ], false, 500, (int) $u->admin_id);
                } catch (\Throwable $e) {
                    $advice = null;
                }
            }
            $body = $advice ?: collect($stale)->map(fn ($l) => "#{$l['id']} {$l['title']} — {$l['days']} days quiet ({$l['stage']})")->implode("\n");
            $title = count($stale).' lead'.(count($stale) > 1 ? 's' : '').' waiting for your call';
            $this->line("{$u->name}: $title");
            if (! $this->option('dry')) {
                Pro::notify((int) $u->admin_id, (int) $stale[0]['id'], 'stale_leads', $title, $body, [$u->id], url('pro/insights'), ['lead_ids' => array_column($stale, 'id')]);
            }
        }

        return self::SUCCESS;
    }
}
