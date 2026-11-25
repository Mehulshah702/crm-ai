<?php

namespace App\WaLite;

use App\WaLite\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the WhatsApp Lite connector.
 * Laravel 11+: add App\WaLite\WaLiteServiceProvider::class to bootstrap/providers.php
 * Laravel 8-10: add it to the 'providers' array in config/app.php
 */
class WaLiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Templates / Salesbot / Broadcasts
        if ($this->app->runningInConsole()) {
            $this->commands([\App\WaLite\Automation\Console\TickCommand::class, \App\WaLite\Console\LeadsForNewChatsCommand::class]);
        }
        // Bot waits and broadcast sending. Needs the Laravel scheduler (cron "schedule:run" every minute, or "schedule:work").
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('walite:automation-tick')->everyFifteenSeconds()->withoutOverlapping(5);
        });
        // A lead moving into a stage can start a Salesbot.
        if (class_exists(\App\Models\Lead::class)) {
            \App\Models\Lead::updated(function ($lead) {
                if ($lead->wasChanged('stage_id') && $lead->stage_id) {
                    \App\WaLite\Automation\Engine::onStageChange((int) $lead->id, (int) $lead->stage_id, (int) $lead->admin_id);
                }
            });
        }

        // config/walite.php and the migration are picked up from their normal folders.
        if (! $this->app->routesAreCached()) {
            Route::middleware(config('walite.middleware', ['web', 'auth']))
                ->group(__DIR__.'/routes.php');

            // Gateway webhook: no session/CSRF middleware; requests are verified by HMAC signature instead.
            Route::post('walite/webhook', WebhookController::class)->name('walite.webhook');
        }
    }
}
