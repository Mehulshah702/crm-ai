<?php

namespace App\Telecaller;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Telecaller full sync: Telecaller (the calling app and dashboard) posts every call, lead, note
 * and scheduled call here, and they show up on the leads of the right pipeline. docs/telecaller-sync.md.
 * config/app.php providers.
 */
class TelecallerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('telecaller.php'), 'telecaller');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/telecaller'), 'telecaller');
        $this->commands([Console\MorningAlertCommand::class]);
        $this->app->bind(Services\NightTextSender::class, Services\LiveNightTextSender::class);

        if ($this->app->routesAreCached()) {
            return;
        }

        // Signed by Telecaller; no session, no CSRF. Telecaller sends up to 100 events a minute when catching up.
        Route::prefix('api/v1/telecaller')->middleware(['throttle:600,1'])->group(function () {
            Route::post('webhook', [Http\WebhookController::class, 'receive'])->name('telecaller.webhook');
        });

        Route::middleware(['web', 'auth'])->prefix('telecaller')->name('telecaller.')->group(function () {
            Route::get('settings', [Http\SettingsController::class, 'show'])->name('settings');
            Route::post('settings', [Http\SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/check', [Http\SettingsController::class, 'check'])->name('settings.check');
            Route::get('calls/{call}/transcript', [Http\SettingsController::class, 'transcript'])->whereNumber('call')->name('calls.transcript');

            // Night AI: settings (saved here, pushed to Telecaller) and the calls a phone answered by itself.
            Route::get('night', [Http\NightController::class, 'show'])->name('night');
            Route::post('night', [Http\NightController::class, 'update'])->name('night.update');
            Route::post('night/push', [Http\NightController::class, 'push'])->name('night.push');
            Route::get('night-calls', [Http\NightController::class, 'calls'])->name('night.calls');
        });
    }
}
