<?php

namespace App\Services;

use App\Mail\CompanyDeleteRequestedMail;
use App\Models\CompanyDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The company delete flow: request (typed DELETE) → backup → warning email to the
 * super admin(s) → approval on the review page → final delete from the company list.
 */
class CompanyDeletion
{
    public function request(User $company, User $by, ?string $reason = null): CompanyDeletionRequest
    {
        $open = CompanyDeletionRequest::where('company_id', $company->id)->whereIn('status', CompanyDeletionRequest::OPEN)->first();
        if ($open) {
            return $open;
        }

        $deletion = CompanyDeletionRequest::create([
            'company_id' => $company->id,
            'company_name' => $company->name,
            'company_email' => $company->email,
            'status' => CompanyDeletionRequest::BACKING_UP,
            'token' => Str::random(64),
            'reason' => $reason,
            'requested_by' => $by->id,
        ]);

        $this->backup($deletion, $company);
        if ($deletion->status === CompanyDeletionRequest::PENDING) {
            $this->email($deletion, $by);
        }

        return $deletion->fresh();
    }

    public function backup(CompanyDeletionRequest $deletion, User $company): void
    {
        @set_time_limit(0);
        try {
            $result = app(CompanyBackup::class)->run($company);
            $deletion->update([
                'status' => CompanyDeletionRequest::PENDING,
                'backup_path' => $result['path'],
                'backup_size' => $result['size'],
                'summary' => ['rows' => $result['rows'], 'tables' => $result['counts'], 'overview' => CompanyBackup::quickCounts((int) $company->id)],
                'error' => null,
            ]);
        } catch (\Throwable $e) {
            Log::error('Company backup failed for #'.$company->id.': '.$e->getMessage());
            $deletion->update(['status' => CompanyDeletionRequest::FAILED, 'error' => mb_substr($e->getMessage(), 0, 2000)]);
        }
    }

    /** @return string[] who it was sent to */
    public function email(CompanyDeletionRequest $deletion, ?User $by = null): array
    {
        $to = config('company_deletion.alert_emails') ?: User::where('is_super_admin', true)->whereNotNull('email')->pluck('email')->all();
        $to = array_values(array_unique(array_filter($to)));
        if (! $to) {
            return [];
        }
        try {
            Mail::to($to)->send(new CompanyDeleteRequestedMail($deletion, $by?->name));
            $deletion->update(['emailed_to' => $to]);

            return $to;
        } catch (\Throwable $e) {
            Log::error('Company delete warning email failed: '.$e->getMessage());
            $deletion->update(['error' => 'The warning email could not be sent: '.mb_substr($e->getMessage(), 0, 500)]);

            return [];
        }
    }

    public function approve(CompanyDeletionRequest $deletion, User $by): void
    {
        abort_unless($deletion->status === CompanyDeletionRequest::PENDING, 422, 'This request is not waiting for approval.');
        $deletion->update(['status' => CompanyDeletionRequest::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
    }

    public function cancel(CompanyDeletionRequest $deletion, User $by): void
    {
        abort_unless(in_array($deletion->status, [...CompanyDeletionRequest::OPEN, CompanyDeletionRequest::FAILED], true), 422, 'This request can no longer be cancelled.');
        $deletion->update(['status' => CompanyDeletionRequest::CANCELLED, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);
    }

    /** The last step: only for an approved request whose backup file exists. */
    public function finalDelete(CompanyDeletionRequest $deletion, User $by): void
    {
        abort_unless($deletion->status === CompanyDeletionRequest::APPROVED, 422, 'The delete request has not been approved yet.');
        abort_unless($deletion->backup_path && Storage::disk('local')->exists($deletion->backup_path), 422,
            'The backup file is missing, so the company was not deleted. Cancel this request and make a new one.');

        // Bulk gate: deleting a company deletes its leads and contacts one by one (lead.deleted / contact.deleted
        // each): one bulk batch, so those events take the bulk lane.
        \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::BULK_ACTION, fn () => DB::transaction(function () use ($deletion, $by) {
            $company = User::role('Admin')->find($deletion->company_id);
            if ($company) {
                $company->delete();   // same deletion as before this flow existed
            }
            $deletion->update(['status' => CompanyDeletionRequest::DELETED, 'deleted_by' => $by->id, 'company_deleted_at' => now()]);
        }));
    }
}
