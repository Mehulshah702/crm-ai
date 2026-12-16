<?php

namespace App\CallFollowups;

use App\CallFollowups\Console\InstallRulesCommand;
use App\CallFollowups\Console\PlanCommand;
use App\CallFollowups\Console\SyncLeadsCommand;
use App\CallFollowups\Console\SyncTelecallerCommand;
use App\CallFollowups\Telecaller\FollowupPushObserver;
use App\CallFollowups\Telecaller\LeadPushObserver;
use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Followup;
use App\Models\Lead;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Auto call follow-ups: rules that book a call follow-up when something happens to a lead, an engine
 * that picks the right representative, and the push of those follow-ups to the Telecaller app.
 * docs/call-followups.md. config/app.php providers.
 */
class CallFollowupsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/callfollowups'), 'callfollowups');
        $this->commands([PlanCommand::class, SyncTelecallerCommand::class, SyncLeadsCommand::class, InstallRulesCommand::class]);

        Lead::observe(LeadObserver::class);
        Followup::observe(FollowupPushObserver::class);

        // Leads → Telecaller: a lead, or what its Telecaller copy shows (the contact, its phones, e-mails, companies), changed.
        foreach ([Lead::class, Contact::class, ContactCompanyPhone::class, ContactCompanyEmail::class, ContactCompany::class] as $model) {
            $model::observe(LeadPushObserver::class);
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        // The Call button: anyone who can see the lead (so not behind followup.rules.manage).
        Route::middleware(['web', 'auth'])->post('call-followup-dial/{followup}', [Http\DialController::class, 'dial'])
            ->whereNumber('followup')->name('callfollowup.dial');

        // Settings → Auto follow-ups is hidden for now (config/features.php); the built-in rules keep running.
        Route::middleware(['web', 'auth', 'call-followup-pages'])->prefix('call-followups')->name('callfollowups.')->group(function () {
            Route::get('/', [Http\SettingsController::class, 'index'])->name('index');
            Route::post('settings', [Http\SettingsController::class, 'saveSettings'])->name('settings');
            Route::post('rules', [Http\SettingsController::class, 'storeRule'])->name('rules.store');
            Route::put('rules/{rule}', [Http\SettingsController::class, 'updateRule'])->whereNumber('rule')->name('rules.update');
            Route::post('rules/{rule}/state', [Http\SettingsController::class, 'ruleState'])->whereNumber('rule')->name('rules.state');
            Route::get('rules/{rule}/preview', [Http\SettingsController::class, 'preview'])->whereNumber('rule')->name('rules.preview');
            Route::delete('rules/{rule}', [Http\SettingsController::class, 'destroyRule'])->whereNumber('rule')->name('rules.destroy');
            Route::post('pins', [Http\SettingsController::class, 'storePin'])->name('pins.store');
            Route::delete('pins/{pin}', [Http\SettingsController::class, 'destroyPin'])->whereNumber('pin')->name('pins.destroy');
            Route::post('followups/{followup}/reassign', [Http\SettingsController::class, 'reassign'])->whereNumber('followup')->name('reassign');
        });
    }
}
