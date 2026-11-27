<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ContactImportBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'created_by',
        'datasource_stage_id',
        'file_name',
        'total_rows',
        'imported_count',
        'updated_count',
        'skipped_count',
        'reverted_count',
        'status',
        'issues',
        'reverted_at',
        'reverted_by',
        'bulk_batch_id',
    ];

    protected $casts = [
        'issues' => 'array',
        'reverted_at' => 'datetime',
    ];

    public function contacts()
    {
        return $this->hasMany(Contact::class, 'import_batch_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The data-source stage the file was imported into, when it came in from the Data Source page. */
    public function datasourceStage()
    {
        return $this->belongsTo(DataSourceStage::class, 'datasource_stage_id');
    }

    /**
     * The most recent import for this admin that still has contacts to undo.
     *
     * @param  array<int, int>|null  $datasourceStageIds  limit to imports into these
     *                                                    data-source stages (one pipeline's)
     */
    public static function lastRevertable(int $adminId, ?array $datasourceStageIds = null): ?self
    {
        return static::where('admin_id', $adminId)
            ->where('status', 'completed')
            ->where('imported_count', '>', 0)
            ->when($datasourceStageIds !== null, fn ($q) => $q->whereIn('datasource_stage_id', $datasourceStageIds))
            ->latest('id')
            ->first();
    }
}
