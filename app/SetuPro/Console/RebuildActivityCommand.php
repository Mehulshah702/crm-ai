<?php

namespace App\SetuPro\Console;

use App\SetuPro\Services\Activity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sets every lead's last_activity_at (the board's order) to the latest thing a customer or a person really did
 * on it: its timeline, notes, reminders, follow-ups people made, follow-up and call reports, orders, emails,
 * WhatsApp / social / group messages and calls. What the follow-up engine booked by itself does not count
 * (see Activity::isAutomatic), and neither does anything dated in the future.
 *
 * Run it once after deploying the change that stopped automatic follow-ups from counting, to put right the leads
 * the engine had already pushed up. Safe to run again; --dry shows what would change and writes nothing.
 */
class RebuildActivityCommand extends Command
{
    protected $signature = 'pro:rebuild-activity {--admin= : only this company (its admin user id)} {--chunk=2000 : leads per step} {--dry : count and show examples, change nothing}';

    protected $description = "Recompute every lead's latest activity from what customers and people really did";

    public function handle(): int
    {
        if (! Schema::hasColumn('leads', 'last_activity_at')) {
            $this->error('leads.last_activity_at does not exist yet: run the migrations first.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry');
        $admin = $this->option('admin') !== null && $this->option('admin') !== '' ? (int) $this->option('admin') : null;
        $chunk = max(100, (int) $this->option('chunk'));
        $now = now()->toDateTimeString();
        $expr = $this->latestSql();

        $scope = $admin ? ' AND l.admin_id = ?' : '';
        $bounds = DB::selectOne('SELECT MIN(l.id) lo, MAX(l.id) hi FROM leads l WHERE 1=1'.$scope, $admin ? [$admin] : []);
        if (! $bounds || $bounds->lo === null) {
            $this->info('No leads.');

            return self::SUCCESS;
        }

        $changed = 0;
        $steps = (int) ceil(($bounds->hi - $bounds->lo + 1) / $chunk);
        $bar = $this->output->createProgressBar($steps);
        $bar->start();

        for ($from = (int) $bounds->lo; $from <= (int) $bounds->hi; $from += $chunk) {
            $range = [$from, $from + $chunk - 1];
            $where = 'l.id BETWEEN ? AND ?'.$scope;
            $bind = array_merge($range, $admin ? [$admin] : []);
            $differs = "NOT (l.last_activity_at <=> ({$expr}))";

            if ($dry) {
                $changed += (int) DB::selectOne("SELECT COUNT(*) c FROM leads l WHERE {$where} AND {$differs}", array_merge($bind, [$now]))->c;
            } else {
                $changed += DB::update("UPDATE leads l SET l.last_activity_at = ({$expr}) WHERE {$where} AND {$differs}", array_merge([$now], $bind, [$now]));
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);

        $this->info(($dry ? 'Would change ' : 'Changed ').$changed.' lead'.($changed === 1 ? '' : 's').'.');

        if ($dry && $changed) {
            $rows = DB::select("SELECT l.id, LEFT(l.title, 40) title, l.last_activity_at now_shows, ({$expr}) will_show FROM leads l WHERE NOT (l.last_activity_at <=> ({$expr}))".$scope.' ORDER BY ABS(TIMESTAMPDIFF(MINUTE, l.last_activity_at, ('.$expr.'))) DESC LIMIT 8',
                // placeholders in text order: SELECT list, WHERE, the company scope, ORDER BY
                array_merge([$now, $now], $admin ? [$admin] : [], [$now]));
            $this->table(['Lead', 'Title', 'Shows now', 'Will show'], array_map(fn ($r) => [$r->id, $r->title, $r->now_shows, $r->will_show], $rows));
        }

        return self::SUCCESS;
    }

    /**
     * SQL for "the latest real activity of lead l", capped at the clock. One `?` in it: now().
     * Tables a company may not have (WhatsApp Lite, social inbox, e-mail, Setu Pro calls) are left out when missing.
     */
    private function latestSql(): string
    {
        $auto = Activity::AUTO_SOURCE;
        $autoFollowups = "'".implode("','", Activity::AUTO_FOLLOWUP_SOURCES)."'";

        // [tables it needs => the sub-select giving the lead's latest time there]
        $sources = [
            [['lead_histories'], "SELECT MAX(created_at) FROM lead_histories WHERE lead_id = l.id AND (meta IS NULL OR meta NOT LIKE '%{$auto}%')"],
            [['followups'], "SELECT MAX(created_at) FROM followups WHERE lead_id = l.id AND (source IS NULL OR source NOT IN ({$autoFollowups}))"],
            [['walite_messages', 'walite_chats'], 'SELECT MAX(COALESCE(m.sent_at, m.created_at)) FROM walite_messages m JOIN walite_chats c ON c.id = m.chat_id WHERE c.lead_id = l.id AND m.is_history = 0'],
            [['social_messages', 'social_threads'], 'SELECT MAX(COALESCE(m.sent_at, m.created_at)) FROM social_messages m JOIN social_threads t ON t.id = m.thread_id WHERE t.lead_id = l.id'],
            [['walite_group_messages', 'walite_groups'], 'SELECT MAX(COALESCE(m.sent_at, m.created_at)) FROM walite_group_messages m JOIN walite_groups g ON g.id = m.group_id WHERE g.lead_id = l.id AND m.is_history = 0'],
            [['setu_calls'], 'SELECT MAX(started_at) FROM setu_calls WHERE lead_id = l.id'],
        ];
        foreach (['notes', 'lead_reminders', 'followup_reports', 'call_reports', 'lead_orders', 'whatsapp_messages', 'lead_emails'] as $table) {
            $sources[] = [[$table], "SELECT MAX(created_at) FROM {$table} WHERE lead_id = l.id"];
        }

        // The lead's own creation is the floor. COALESCE keeps one empty source from blanking the whole GREATEST.
        $floor = 'COALESCE(l.created_at, l.updated_at)';
        $parts = [$floor];
        foreach ($sources as [$tables, $sql]) {
            if (collect($tables)->every(fn ($t) => Schema::hasTable($t))) {
                $parts[] = "COALESCE(({$sql}), {$floor})";
            }
        }

        return 'LEAST(CAST(? AS DATETIME), GREATEST('.implode(', ', $parts).'))';
    }
}
