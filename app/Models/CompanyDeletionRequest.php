<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A request to delete a company (see the company_deletion_requests migration for the flow). */
class CompanyDeletionRequest extends Model
{
    public const BACKING_UP = 'backing_up';

    public const PENDING = 'pending_approval';

    public const APPROVED = 'approved';

    public const DELETED = 'deleted';

    public const CANCELLED = 'cancelled';

    public const FAILED = 'failed';

    /** A company has at most one of these open at a time. */
    public const OPEN = [self::BACKING_UP, self::PENDING, self::APPROVED];

    protected $fillable = [
        'company_id', 'company_name', 'company_email', 'status', 'token', 'reason', 'backup_path', 'backup_size',
        'summary', 'error', 'emailed_to', 'requested_by', 'approved_by', 'approved_at', 'deleted_by',
        'company_deleted_at', 'cancelled_by', 'cancelled_at',
    ];

    protected $casts = [
        'summary' => 'array',
        'emailed_to' => 'array',
        'approved_at' => 'datetime',
        'company_deleted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(User::class, 'company_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reviewUrl(): string
    {
        return route('superadmin.company-deletions.show', ['deletion' => $this->id, 'token' => $this->token]);
    }

    public function statusLabel(): string
    {
        return [
            self::BACKING_UP => 'Backing up data',
            self::PENDING => 'Awaiting super admin approval',
            self::APPROVED => 'Approved — ready for final delete',
            self::DELETED => 'Deleted',
            self::CANCELLED => 'Cancelled',
            self::FAILED => 'Backup failed',
        ][$this->status] ?? $this->status;
    }
}
