<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        \App\Events\LeadStageChanged::class => [
            \App\Listeners\HandleLeadStageChange::class,
            \App\Listeners\EvaluateStageChangeRules::class,
        ],
        \App\Events\ContactDatasourceStageChanged::class => [
            \App\Listeners\EvaluateDatasourceStageChangeRules::class,
        ],
        \App\Events\TemplateCreated::class => [
            \App\Listeners\HandleTemplateCreation::class,
        ],
        \App\Events\FollowupCompleted::class => [
            \App\Listeners\EvaluateFormulaRules::class,
        ],
        \App\Events\ReportSubmitted::class => [
            \App\Listeners\EvaluateFormulaRules::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
