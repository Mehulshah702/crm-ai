<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoogleSheetImport extends Model
{
    use HasFactory;

    /**
     * Mirrors the migration's column defaults on the in-memory instance too —
     * without this, a model returned from create() (as GoogleDriveController
     * ::store() uses immediately, to run the first sync) reads these as null
     * until re-fetched from the database, even though the row itself is fine.
     */
    protected $attributes = [
        'status' => 'active',
        'last_synced_row' => 1,
    ];

    protected $fillable = [
        'admin_id',
        'google_drive_connection_id',
        'created_by',
        'spreadsheet_id',
        'spreadsheet_name',
        'sheet_tab',
        'column_mapping',
        'on_duplicate',
        'tags',
        'create_lead',
        'lead_pipeline_id',
        'lead_stage_id',
        'last_synced_row',
        'status',
        'last_synced_at',
        'last_sync_result',
    ];

    protected $casts = [
        'column_mapping' => 'array',
        'tags' => 'array',
        'create_lead' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_sync_result' => 'array',
    ];

    public function connection()
    {
        return $this->belongsTo(GoogleDriveConnection::class, 'google_drive_connection_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class, 'lead_pipeline_id');
    }

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'lead_stage_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
