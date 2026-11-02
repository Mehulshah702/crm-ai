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
        foreach (DB::table('setu_calls')->where('ai_status', 'pending')->orderBy('id')->limit((int) $this->option('limit'))->pluck('id') as $id) {
            Calls::analyse((int) $id);
            $this->line("call #$id: ".DB::table('setu_calls')->where('id', $id)->value('ai_status'));
        }

        return self::SUCCESS;
    }
}
