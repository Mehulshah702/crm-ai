<?php

namespace App\Console\Commands;

use App\Models\Followup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up: delete every open follow-up (pending / in progress) that is
 * due after now, for every company, so the list starts empty and only the AI
 * adds follow-ups from here on. Without --force it only shows what it would
 * delete. Completed, missed and cancelled follow-ups (the history) are kept.
 */
class DeleteFutureFollowups extends Command
{
    protected $signature = 'followups:delete-future
        {--type=all : call, whatsapp or all}
        {--admin= : Only this company (admin id)}
        {--force : Really delete (without it, only a preview)}';

    protected $description = 'Delete open follow-ups due after now (preview unless --force)';

    public function handle(): int
    {
        $type = strtolower((string) $this->option('type'));
        if (! in_array($type, ['call', 'whatsapp', 'all'], true)) {
            $this->error('--type must be call, whatsapp or all.');

            return self::FAILURE;
        }

        $query = Followup::query()
            ->whereIn('followups.status', Followup::OPEN)
            ->where('followups.followup_date', '>', now())
            ->when($type !== 'all', fn ($q) => $q->where('followups.type', $type))
            ->when($this->option('admin'), fn ($q, $admin) => $q->whereIn(
                'followups.lead_id',
                DB::table('leads')->select('id')->where('admin_id', (int) $admin)
            ));

        $rows = (clone $query)
            ->leftJoin('leads', 'leads.id', '=', 'followups.lead_id')
            ->selectRaw('leads.admin_id as admin_id, followups.type as type, COUNT(*) as total')
            ->groupBy('leads.admin_id', 'followups.type')
            ->orderBy('leads.admin_id')
            ->get();

        $total = (int) $rows->sum('total');
        if ($total === 0) {
            $this->info('No open follow-ups due after now. Nothing to delete.');

            return self::SUCCESS;
        }

        $this->table(['Admin id', 'Type', 'Follow-ups'], $rows->map(fn ($r) => [$r->admin_id ?? '(no lead)', $r->type, $r->total])->all());
        $this->info("Total: {$total} open follow-up(s) due after ".now()->format('d M Y H:i').'.');

        if (! $this->option('force')) {
            $this->warn('Preview only. Run again with --force to delete them.');

            return self::SUCCESS;
        }

        $deleted = 0;
        // Reports filed on these follow-ups go with them (followup_reports cascades).
        $query->select('followups.id')->chunkById(500, function ($chunk) use (&$deleted) {
            $deleted += Followup::whereIn('id', $chunk->pluck('id'))->delete();
        }, 'followups.id', 'id');

        $this->info("Deleted {$deleted} follow-up(s).");

        return self::SUCCESS;
    }
}
