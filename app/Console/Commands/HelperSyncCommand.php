<?php

namespace App\Console\Commands;

use App\Services\Helper\HelperSync;
use Illuminate\Console\Command;

class HelperSyncCommand extends Command
{
    protected $signature = 'helper:sync {--company= : Only this company id}';

    protected $description = 'Send companies and their employees to SetuCRM Helper (safe to repeat: updates, never duplicates)';

    public function handle(): int
    {
        if (! HelperSync::configured()) {
            $this->error('No Helper admin token: set it in Super admin → Helper sync or HELPER_ADMIN_TOKEN in .env.');

            return self::FAILURE;
        }

        if ($id = $this->option('company')) {
            $company = HelperSync::company((int) $id);
            if (! $company) {
                $this->error("Company {$id} not found.");

                return self::FAILURE;
            }
            $r = HelperSync::syncCompany($company);
            $r['ok'] ? $this->info("{$company->name}: sent with {$r['employees']} employee(s).") : $this->error("{$company->name}: {$r['error']}");

            return $r['ok'] ? self::SUCCESS : self::FAILURE;
        }

        $p = HelperSync::syncAll(function ($company, $r) {
            $r['ok'] ? $this->line("✓ {$company->name} ({$r['employees']} employees)") : $this->error("✗ {$company->name}: {$r['error']}");
        });
        $this->info("Done: {$p['ok']} of {$p['total']} companies sent, {$p['employees']} employees, {$p['failed']} failed.");

        return $p['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
