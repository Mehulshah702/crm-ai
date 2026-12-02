<?php

namespace App\WaLite\Console;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\LeadSettings;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Console\Command;

/**
 * One-off catch-up: chats where an unknown number wrote to one of our WhatsApp Lite numbers
 * but no lead was made (before missed-while-offline messages counted as live). Each gets its
 * lead in that number's pipeline, exactly like a new chat today. Run with --dry-run first.
 */
class LeadsForNewChatsCommand extends Command
{
    protected $signature = 'walite:leads-for-new-chats
        {--admin= : Only this company (its admin user id)}
        {--account= : Only this WhatsApp Lite number (account id)}
        {--days=30 : Only chats where the customer wrote within this many days}
        {--dry-run : List what would be created, create nothing}';

    protected $description = 'WhatsApp Lite: create the missing leads for chats where an unknown number messaged us';

    public function handle(MessageIngestor $ingestor): int
    {
        // Bulk gate: leads made for old chats in one run are one bulk batch.
        return (int) \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::SYSTEM, fn () => $this->work($ingestor));
    }

    protected function work(MessageIngestor $ingestor): int
    {
        $since = now()->subDays(max(1, (int) $this->option('days')));
        $accounts = WaLiteAccount::query()
            ->where('is_active', true)
            ->when($this->option('admin'), fn ($q, $a) => $q->where('admin_id', (int) $a))
            ->when($this->option('account'), fn ($q, $a) => $q->whereKey((int) $a))
            ->get();

        $made = $skipped = 0;
        foreach ($accounts as $account) {
            $chats = WaLiteChat::where('account_id', $account->id)
                ->whereNull('lead_id')->whereNotNull('phone_key')->whereNotNull('phone')
                ->whereExists(fn ($q) => $q->from('walite_messages as m')->whereColumn('m.chat_id', 'walite_chats.id')
                    ->where('m.from_me', false)->where('m.sent_at', '>=', $since))
                ->orderBy('id')->get();

            foreach ($chats as $chat) {
                // Same rules as a live message: switched on, not one of our own / office numbers.
                if (! LeadSettings::shouldCreate($account, false, $chat->phone_key)) {
                    $skipped++;

                    continue;
                }
                $label = "#{$chat->id} +{$chat->phone} ".($chat->name ?: '')." on {$account->name}";
                if ($this->option('dry-run')) {
                    $this->line('would create: '.$label);
                    $made++;

                    continue;
                }
                $ingestor->linkLead($chat, $account, true, 'in');
                $chat->refresh();
                if ($chat->lead_id) {
                    $this->line("lead #{$chat->lead_id}: {$label}");
                    $made++;
                } else {
                    $this->warn('no lead (office number, or no pipeline with a stage): '.$label);
                    $skipped++;
                }
            }
        }

        $this->info(($this->option('dry-run') ? 'Would create ' : 'Created ').$made.' lead(s); skipped '.$skipped.'.');

        return self::SUCCESS;
    }
}
