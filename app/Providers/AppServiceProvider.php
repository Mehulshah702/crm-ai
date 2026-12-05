<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Role;
use Spatie\Permission\Models\Permission;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fresh (yellow) vs worked (orange) leads on the board.
        \App\Services\LeadActioned::register();

        // Automatically assign new permissions to Admin and Super Admin roles
        Permission::created(function ($permission) {
            $roles = Role::whereIn('name', ['Super Admin', 'Admin'])->get();
            foreach ($roles as $role) {
                $role->givePermissionTo($permission);
            }
        });
        // The product picker shown by every followup-template editor. Bound to
        // the partial itself so each editor gets the list without carrying the
        // query in its own controller; resolved once per request.
        view()->composer('admin.partials.product_variable_select', function ($view) {
            static $products = null;

            if ($products === null) {
                $currentUser = auth()->user();
                $products    = $currentUser
                    ? \App\Models\Product::where('admin_id', $currentUser->admin_id ?? $currentUser->id)
                        ->orderBy('name')
                        ->get(['id', 'name'])
                    : collect();
            }

            $view->with('productVariables', $products);
        });

        // View Composer for sidebar to provide pipelines
        view()->composer('admin.partials.sidebar', function ($view) {
            if (auth()->check()) {
                $currentUser = auth()->user();
                $adminId     = $currentUser->admin_id ?? $currentUser->id;

                $view->with(
                    'pipelines',
                    \App\Models\Pipeline::visibleTo($currentUser)->with('responsibleUsers', 'stages')->get()
                );

                // Auto-create a company-specific datasource pipeline if none exists (limit: 1 per company)
                $dsPipelines = \App\Models\DataSourcePipeline::where('admin_id', $adminId)->get();
                if ($dsPipelines->isEmpty()) {
                    $globalPipeline = \App\Models\DataSourcePipeline::whereNull('admin_id')->first();

                    $newPipeline           = new \App\Models\DataSourcePipeline();
                    $newPipeline->name     = $globalPipeline ? $globalPipeline->name : 'Data Source Pipeline';
                    $newPipeline->admin_id = $adminId;
                    $newPipeline->created_by = $currentUser->id;
                    $newPipeline->save();

                    if ($globalPipeline && $globalPipeline->stages->isNotEmpty()) {
                        foreach ($globalPipeline->stages as $stage) {
                            $newStage                         = $stage->replicate();
                            $newStage->datasource_pipeline_id = $newPipeline->id;
                            $newStage->connection_type        = null;
                            $newStage->webhook_url            = null;
                            $newStage->webhook_secret         = null;
                            $newStage->google_spreadsheet_id  = null;
                            $newStage->google_sheet_name      = null;
                            $newStage->google_service_account_json = null;
                            $newStage->google_column_mapping  = null;
                            $newStage->webhook_column_mapping = null;
                            $newStage->save();
                        }
                    } else {
                        $defaultStages = ['Contact Form', 'Call Back Request', 'Login Form', 'Registration Form'];
                        foreach ($defaultStages as $index => $stageName) {
                            \App\Models\DataSourceStage::create([
                                'datasource_pipeline_id' => $newPipeline->id,
                                'name'                   => $stageName,
                                'position'               => $index,
                            ]);
                        }
                    }

                    $dsPipelines = \App\Models\DataSourcePipeline::where('admin_id', $adminId)->get();
                }

                $view->with('dsPipelines', $dsPipelines);

                $view->with(
                    'sidebarAssignableUsers',
                    \App\Models\User::where(function ($q) use ($adminId) {
                        $q->where('id', $adminId)->orWhere('admin_id', $adminId);
                    })->orderBy('name')->get(['id', 'name', 'email'])
                );

                $view->with(
                    'sidebarMasterPipelineExists',
                    \App\Models\Pipeline::where('admin_id', $adminId)
                        ->where('is_master', true)
                        ->exists()
                );
            }
        });
    }
}
