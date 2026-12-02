<?php

namespace App\BulkGate\Console;

use App\BulkGate\Ops\DeliveryAlertMail;
use App\BulkGate\Ops\DeliveryHealth;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookLag;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the super admins when a company's webhooks are late (oldest waiting longer than
 * OPS_ALERT_DELAY_SECONDS), failing (more than OPS_ALERT_FAILURES_PER_HOUR failed in the
 * last hour), an endpoint was switched off automatically, or a whole webhook lane is late (webhooks:lag:
 * live over 2 minutes, low / bulk over 2 hours). At most one email per company and
 * problem per cooldown. Scheduled every 5 minutes when OPS_ALERTS_ENABLED.
 */
class CheckDeliveryHealth extends Command
{
    protected $signature = 'ops:delivery-health {--dry-run : Print the alerts instead of emailing}';

    protected $description = 'Alert the super admins about late or failing webhook delivery';

    public function handle(DeliveryHealth $health, WebhookLag $lag): int
    {
        $cfg = (array) config('bulkgate.ops_alerts', []);
        $alerts = [];
        $add = function (int $companyId, string $company, string $problem, string $detail) use (&$alerts, $cfg) {
            $key = 'bulkgate:ops_alert:'.$companyId.':'.$problem;
            if (Cache::add($key, 1, now()->addMinutes(max(1, (int) ($cfg['cooldown_minutes'] ?? 60))))) {
                $alerts[] = compact('company', 'problem', 'detail');
            }
        };

        foreach ($health->rows() as $r) {
            if ($r['oldest_pending_seconds'] > (int) ($cfg['delay_seconds'] ?? 300)) {
                $add($r['company_id'], $r['company_name'], 'Webhooks delayed',
                    'Oldest waiting '.round($r['oldest_pending_seconds'] / 60).' min, '.$r['pending'].' waiting.');
            }
            if ($r['failed_1h'] > (int) ($cfg['failures_per_hour'] ?? 50)) {
                $add($r['company_id'], $r['company_name'], 'Webhooks failing', $r['failed_1h'].' failed in the last hour.');
            }
        }

        // Whole lanes (webhooks:lag): a late live lane means every office's WhatsApp bot is waiting.
        foreach ($lag->latest() as $l) {
            if ($l['late']) {
                $add(0, 'All companies', 'Webhook '.$l['lane'].' lane late',
                    'Oldest '.$l['lane'].' delivery waiting '.WebhookLag::human($l['oldest_seconds']).' (limit '.WebhookLag::human($l['alert_after']).'), '
                    .number_format($l['waiting']).' waiting on queue '.$l['queue'].'.');
            }
        }

        $disabled = WebhookEndpoint::query()->where('is_active', false)->whereNotNull('disabled_reason')
            ->where('updated_at', '>=', now()->subMinutes(10))->get(['id', 'admin_id', 'name', 'url', 'disabled_reason']);
        $names = User::query()->whereIn('id', $disabled->pluck('admin_id'))->pluck('name', 'id');
        foreach ($disabled as $ep) {
            $add((int) $ep->admin_id, (string) ($names[$ep->admin_id] ?? '#'.$ep->admin_id), 'Webhook switched off #'.$ep->id,
                $ep->name.' ('.$ep->url.'): '.$ep->disabled_reason);
        }

        if ($alerts === []) {
            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            foreach ($alerts as $a) {
                $this->line("{$a['company']}: {$a['problem']} — {$a['detail']}");
            }

            return self::SUCCESS;
        }

        $to = $cfg['emails'] ?? [];
        if ($to === []) {
            $to = User::query()->where('is_super_admin', true)->whereNotNull('email')->pluck('email')->all();
        }
        if ($to !== []) {
            Mail::to($to)->send(new DeliveryAlertMail($alerts));
        }
        $this->info(count($alerts).' alert(s) sent to '.implode(', ', $to));

        return self::SUCCESS;
    }
}
