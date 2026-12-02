<?php

namespace App\SetuPro\Console;

use App\SetuPro\Services\Calls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CallsCommand extends Command
{
    protected $signature = 'pro:calls {--limit=5}';
    protected $description = 'Transcribe and summarise new call recordings';

    public function handle(): int
    {
        // Bulk gate: a run that creates more than 20 records (a backlog) turns into one bulk batch from then on.
        return (int) \App\BulkGate\Burst::within((int) config('bulkgate.run_bulk_after', 20), \App\BulkGate\Origin::SYSTEM, fn () => $this->work());
    }

    protected function work(): int
    {
        foreach (DB::table('setu_calls')->where('ai_status', 'pending')->orderBy('id')->limit((int) $this->option('limit'))->pluck('id') as $id) {
            Calls::analyse((int) $id);
            $this->line("call #$id: ".DB::table('setu_calls')->where('id', $id)->value('ai_status'));
        }

        return self::SUCCESS;
    }
}
