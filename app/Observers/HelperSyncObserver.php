<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Helper\HelperSync;

/**
 * New companies and employees in SetuCRM are sent to SetuCRM Helper (see HelperSync). Only queued here: the
 * call is made after the response, once roles are assigned, and a Helper problem never stops the save.
 */
class HelperSyncObserver
{
    public function created(User $user): void
    {
        if ($user->is_super_admin) {
            return;
        }

        try {
            if ($user->admin_id) {
                HelperSync::queueEmployee((int) $user->admin_id, (int) $user->id);
            } else {
                // A company login (admin_id empty). flush() checks it really has the Admin role before sending.
                HelperSync::queueCompany((int) $user->id);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** An employee's password was changed in SetuCRM: send the new one so the Helper login changes too. */
    public function updated(User $user): void
    {
        if ($user->is_super_admin || ! $user->admin_id || ! $user->wasChanged('password') || ! HelperSync::hasPassword($user->email)) {
            return;
        }

        try {
            HelperSync::queueEmployee((int) $user->admin_id, (int) $user->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
