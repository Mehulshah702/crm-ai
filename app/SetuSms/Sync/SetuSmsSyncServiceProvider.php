<?php

namespace App\SetuSms\Sync;

use App\Models\Contact;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\Role;
use App\SetuSms\SetuSmsTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Events\PermissionAttached;
use Spatie\Permission\Events\PermissionDetached;
use Spatie\Permission\Events\RoleAttached;
use Spatie\Permission\Events\RoleDetached;

/**
 * Wires the Setu-SMS sync into SetuCRM (docs/setu-sms-sync.md): the model observers that feed the change log and nudge Setu-SMS, the Spatie role and permission events,
 * and the prune command. Every observer returns at once while the Setu-SMS link is off (SETU_SMS_URL / SETU_SMS_SECRET empty).
 */
class SetuSmsSyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->commands([PruneCommand::class]);
    }

    public function boot(): void
    {
        // the big tables: logged (the change feed) and announced
        $this->watch(Lead::class, new ChangeObserver('leads'), ['created', 'updated', 'deleted']);
        $this->watch(Contact::class, new ChangeObserver('contacts'), ['created', 'updated', 'deleted']);
        $this->watch(ContactCompanyPhone::class, new ChangeObserver('contact_company_phones'), ['created', 'updated', 'deleted']);
        $this->watch(ContactCompanyEmail::class, new ChangeObserver('contact_company_emails'), ['created', 'updated', 'deleted']);

        // the directory: announced (the per-minute hash comparison is the guarantee)
        $this->watch(User::class, new DirectoryObserver('user'), ['created', 'updated', 'deleted']);
        $this->watch(Role::class, new DirectoryObserver('role'), ['created', 'updated', 'deleted']);
        $this->watch(Pipeline::class, new DirectoryObserver('pipeline'), ['created', 'updated', 'deleted']);
        $this->watch(PiplelineStages::class, new DirectoryObserver('stage'), ['created', 'updated', 'deleted']);
        $this->watch(PipelineResponsible::class, new DirectoryObserver('responsible'), ['created', 'updated', 'deleted']);
        $this->watch(SetuSmsTemplate::class, new DirectoryObserver('template'), ['created', 'updated', 'deleted']);   // MSG91's SmsTemplate is NOT watched: it never leaves SetuCRM
        foreach ([RoleAttached::class, RoleDetached::class, PermissionAttached::class, PermissionDetached::class] as $event) {
            Event::listen($event, fn ($e) => DirectoryObserver::spatie($e));
        }
    }

    /**
     * Model::observe() builds its observer from the class name, and these observers carry a table or a kind: so each event gets a closure over one instance.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    private function watch(string $model, object $observer, array $events): void
    {
        foreach ($events as $event) {
            $model::$event(fn ($m) => $observer->$event($m));
        }
    }
}
