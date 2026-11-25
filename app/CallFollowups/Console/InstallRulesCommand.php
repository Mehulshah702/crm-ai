<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Services\BuiltInRules;
use Illuminate\Console\Command;

/**
 * Writes the built-in auto follow-up rules for every company right now. followups:plan does the same every minute,
 * so this is only for doing it at once (right after a deploy) or for one company. Safe to run again: it only adds what is missing.
 * docs/call-followups.md.
 */
class InstallRulesCommand extends Command
{
    protected $signature = 'followups:install-rules
        {--admin=* : Only these companies (company id or admin e-mail). Repeat the option for several}';

    protected $description = 'Write the built-in auto call/WhatsApp follow-up rules that companies do not have yet (also done every minute by followups:plan)';

    public function handle(): int
    {
        $companies = BuiltInRules::companies((array) $this->option('admin'));
        if ($companies->isEmpty()) {
            $this->error('No company found.');

            return self::FAILURE;
        }

        $created = BuiltInRules::ensureAll((array) $this->option('admin'));
        if ($created) {
            $this->table(['Company', 'Name', 'Rule written'], array_map(fn ($r) => [$r['company'], $r['name'], $r['rule']], $created));
        }
        $this->info($companies->count().' companies, '.count($created).' rule'.(count($created) === 1 ? '' : 's').' written'.($created ? '.' : ': every company already has them.'));

        return self::SUCCESS;
    }
}
