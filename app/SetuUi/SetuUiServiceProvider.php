<?php

namespace App\SetuUi;

use App\Models\Lead;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * UI styles for SetuCRM (Classic / Kommo-style / Compact), plus the pipeline
 * tools that ship with them: advanced search, saved searches, board card
 * layouts, instant lead tags and the Excel export.
 * Laravel 10: registered in config/app.php providers.
 */
class SetuUiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Open tasks for the board card's "Next task" line (eager-loaded by PipelineController::leadRelations).
        Lead::resolveRelationUsing('setuReminders', fn (Lead $lead) => $lead->hasMany(\App\Models\LeadReminder::class, 'lead_id')
            ->where('status', 'pending')->orderBy('remind_at'));
        Lead::resolveRelationUsing('setuOpenFollowups', fn (Lead $lead) => $lead->hasMany(\App\Models\Followup::class, 'lead_id')
            ->whereIn('status', ['pending', 'in_progress', 'rescheduled'])->orderBy('followup_date'));

        if ($this->app->routesAreCached()) {
            return;
        }
        Route::middleware(['web', 'auth'])->prefix('ui')->name('setu-ui.')->group(function () {
            Route::post('style', [UiStyleController::class, 'update'])->name('update');
            Route::post('menu', [\App\SetuUi\Menu::class, 'save'])->name('menu.save');
            Route::post('board-collapse', [\App\SetuUi\Menu::class, 'saveBoard'])->name('board.collapse');
            Route::post('board-toolbar', [\App\SetuUi\Menu::class, 'saveToolbar'])->name('board.toolbar');
            Route::get('stage-totals', [UiStyleController::class, 'stageTotals'])->name('stage-totals');
            Route::post('leads/export', [LeadExportController::class, 'export'])->name('leads.export');

            Route::get('leads/{lead}/stage-age', [PipelineToolsController::class, 'stageAge'])->whereNumber('lead')->name('leads.stage-age');
            Route::post('leads/{lead}/tags', [PipelineToolsController::class, 'syncTags'])->whereNumber('lead')->name('leads.tags');
            Route::get('searches', [PipelineToolsController::class, 'searches'])->name('searches');
            Route::post('searches', [PipelineToolsController::class, 'saveSearch'])->name('searches.store');
            Route::delete('searches/{id}', [PipelineToolsController::class, 'deleteSearch'])->whereNumber('id')->name('searches.destroy');
            Route::get('pipelines/{pipeline}/card-layout', [PipelineToolsController::class, 'cardLayout'])->name('card-layout');
            Route::post('pipelines/{pipeline}/card-layout', [PipelineToolsController::class, 'saveCardLayout'])->name('card-layout.save');
            Route::get('pipelines/{pipeline}/stage-colors', [PipelineToolsController::class, 'stageColors'])->name('stage-colors');
            Route::post('stages/{stage}/color', [PipelineToolsController::class, 'saveStageColor'])->whereNumber('stage')->name('stage-color');
        });
    }
}
