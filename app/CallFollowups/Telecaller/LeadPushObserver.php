<?php

namespace App\CallFollowups\Telecaller;

use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * A lead, or something its Telecaller copy shows (the contact's name and city, its phones, e-mails and companies),
 * changed: tell the pusher. Registered for Lead, Contact, ContactCompanyPhone, ContactCompanyEmail and ContactCompany.
 * Never breaks saving the record.
 */
class LeadPushObserver
{
    public function created(Model $model): void
    {
        $this->touch($model);
    }

    public function updated(Model $model): void
    {
        $this->touch($model);
    }

    public function deleted(Model $model): void
    {
        $this->touch($model);
    }

    public function restored(Model $model): void
    {
        $this->touch($model);
    }

    private function touch(Model $model): void
    {
        try {
            $pusher = app(LeadPusher::class);
            if ($model instanceof Lead) {
                $pusher->touchLead($model);
            } elseif ($model instanceof Contact) {
                // A brand-new contact has no leads yet.
                if (! $model->wasRecentlyCreated) {
                    $pusher->touchContact((int) $model->id);
                }
            } elseif ($model->contact_id) {
                $pusher->touchContact((int) $model->contact_id);
            }
        } catch (\Throwable $e) {
            Log::warning('Telecaller lead push could not queue '.class_basename($model).' #'.$model->getKey().': '.$e->getMessage());
        }
    }
}
