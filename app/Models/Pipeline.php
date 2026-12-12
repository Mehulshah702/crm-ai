<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pipeline extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'is_master',
        'is_paused',
        'datasource_pipeline_id',
        'created_by',
        'admin_id',
    ];

    protected $casts = [
        'is_master' => 'boolean',
        'is_paused' => 'boolean',
    ];

    /**
     * Ids of a company's EMPLOYEE pipelines: not the master, and every stage copied from the master pipeline
     * (master_stage_id set). A pipeline with any stage of its own is a SUB pipeline. Same rule as the sidebar
     * (admin/partials/sidebar-pipelines.blade.php). The master (Default) board shows employee-pipeline leads.
     *
     * @return int[]
     */
    public static function employeePipelineIds(int $adminId): array
    {
        return static::query()
            ->where('admin_id', $adminId)
            ->where('is_master', false)
            ->whereHas('stages')
            ->whereDoesntHave('stages', fn ($q) => $q->whereNull('master_stage_id'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Global scope that hides Data Source mirror pipelines from every pipeline list. */
    public const DATASOURCE_SCOPE = 'datasource';

    protected static function booted(): void
    {
        static::addGlobalScope(self::DATASOURCE_SCOPE, function (Builder $query) {
            $query->whereNull($query->getModel()->getTable() . '.datasource_pipeline_id');
        });

        static::deleting(function (Pipeline $pipeline) {
            if ($pipeline->is_master) {
                throw new \RuntimeException('The master pipeline cannot be deleted.');
            }
        });
    }

    public function stages()
    {
        return $this->hasMany(PiplelineStages::class, 'pipeline_id')->orderBy('position');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function responsibles()
    {
        return $this->hasMany(PipelineResponsible::class, 'pipeline_id');
    }

    public function vacations()
    {
        return $this->hasMany(PipelineVacation::class, 'pipeline_id')->latest('paused_at');
    }

    /** The vacation currently running, or null when the pipeline is active. */
    public function currentVacation(): ?PipelineVacation
    {
        return $this->vacations()->open()->first();
    }

    /**
     * Whether vacation mode may be offered for this pipeline at all.
     *
     * Only sub-pipelines can take a vacation: they are the ones that map to a
     * person or team, and pausing one freezes every responsible on it. The
     * master pipeline is the tenant's shared backbone and stays always-on.
     */
    public function canTakeVacation(): bool
    {
        return !$this->is_master;
    }

    /**
     * Ids of every paused pipeline, for callers that need to exclude their
     * work in bulk. Almost always an empty set, which is why the guards that
     * use it can skip their extra query entirely when it comes back empty.
     */
    public static function pausedIds(): array
    {
        return static::query()->where('is_paused', true)->pluck('id')->all();
    }

    public function responsibleUsers()
    {
        return $this->belongsToMany(
            User::class,
            'pipeline_responsibles',
            'pipeline_id',
            'responsible_id'
        )->withTimestamps();
    }

    /**
     * Restrict a pipelines query to those the given user can see.
     *
     * Admin / Manager roles (and the tenant admin itself) see every
     * pipeline in the tenant, while any other role only sees pipelines
     * where they are listed as a responsible user.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        $adminId = $user->admin_id ?? $user->id;
        $query->where('admin_id', $adminId);

        $isTenantAdmin = ($user->id === $adminId);
        $hasPrivilegedRole = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole(['Super Admin', 'Admin', 'Manager'])
            : false;

        if ($isTenantAdmin || $hasPrivilegedRole) {
            return $query;
        }

        return $query->where('is_master', false)->whereHas('responsibles', function ($q) use ($user) {
            $q->where('responsible_id', $user->id);
        });
    }
}
