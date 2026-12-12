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
            // After the two above: they cancel the old stage's follow-ups, this books the new stage's.
            \App\CallFollowups\PlanOnStageChange::class,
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
     * Outgoing webhooks: each observer turns a model change into a webhook
     * event for the company (admin_id) that owns the record.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $observers = [
        \App\Models\Lead::class            => [\App\Observers\LeadWebhookObserver::class],
        \App\Models\Contact::class         => [\App\Observers\ContactWebhookObserver::class],
        \App\Models\Followup::class        => [\App\Observers\FollowupWebhookObserver::class],
        \App\Models\Notes::class           => [\App\Observers\NoteWebhookObserver::class],
        \App\Models\LeadOrder::class       => [\App\Observers\LeadOrderWebhookObserver::class],
        \App\Models\WhatsappMessage::class => [\App\Observers\WhatsappMessageWebhookObserver::class],
        \App\WaLite\Models\WaLiteMessage::class => [\App\Observers\WaLiteMessageWebhookObserver::class],
        \App\WaLite\Models\WaLiteAccount::class => [\App\Observers\WaLiteAccountWebhookObserver::class],
        // Not a webhook: new companies and employees are pushed to SetuCRM Helper (HelperSync).
        \App\Models\User::class          => [\App\Observers\HelperSyncObserver::class],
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
