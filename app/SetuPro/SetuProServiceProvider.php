<?php

namespace App\SetuPro;

use App\SetuPro\Services\Activity;
use App\SetuPro\Services\Duplicates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Setu Pro (v3): duplicate control, AI assistant and insights, calls for the telecaller app,
 * and "latest activity first" ordering on the board. config/app.php providers.
 */
class SetuProServiceProvider extends ServiceProvider
{

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Console\CallsCommand::class, Console\NudgesCommand::class, Console\RebuildActivityCommand::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('pro:calls')->everyMinute()->withoutOverlapping(10);
            $schedule->command('pro:nudges')->dailyAt(config('setupro.nudge_time', '10:00'))->timezone(config('setupro.timezone', 'Asia/Kolkata'));
        });

        $this->activityHooks();

        // Users → Roles: one gate for the new modules' pages and actions (see Http\PermissionGate::MAP)
        $this->app['router']->pushMiddlewareToGroup('web', Http\PermissionGate::class);

        if ($this->app->routesAreCached()) {
            return;
        }
        // Telecaller app: token auth, no session.
        Route::prefix('api/pro')->middleware(['throttle:240,1'])->group(function () {
            Route::get('me', [Http\ApiController::class, 'me']);
            Route::get('lookup', [Http\ApiController::class, 'lookup']);
            Route::post('calls', [Http\ApiController::class, 'storeCall']);
            Route::post('calls/{id}/recording', [Http\ApiController::class, 'storeRecording'])->whereNumber('id');
        });

        Route::middleware(['web', 'auth'])->prefix('pro')->name('pro.')->group(function () {
            Route::get('lookup', [Http\ProController::class, 'lookup'])->name('lookup');
            Route::post('leads/{lead}/request', [Http\ProController::class, 'requestLead'])->whereNumber('lead')->name('request');
            Route::post('requests/{id}/decide', [Http\ProController::class, 'decide'])->whereNumber('id')->name('decide');
            Route::get('board-flags', [Http\ProController::class, 'boardFlags'])->name('board-flags');
            Route::get('chat-info', [Http\ProController::class, 'chatInfo'])->name('chat-info');

            Route::get('ai/status', [Http\ProController::class, 'aiStatus'])->name('ai.status');
            Route::post('ai/ask', [Http\ProController::class, 'aiAsk'])->middleware('throttle:30,1')->name('ai.ask');
            Route::get('ai/history', [Http\ProController::class, 'aiHistory'])->name('ai.history');
            Route::post('ai/clear', [Http\ProController::class, 'aiClear'])->name('ai.clear');
            Route::post('ai/action', [Http\ProController::class, 'aiAction'])->name('ai.action');
            Route::post('ai/reply', [Http\ProController::class, 'aiReply'])->middleware('throttle:30,1')->name('ai.reply');

            Route::get('ai-connector', [Http\ProController::class, 'aiConnector'])->name('ai-connector');
            Route::post('ai-connector', [Http\ProController::class, 'saveAiConnector'])->name('ai-connector.save');
            Route::post('ai-connector/test', [Http\ProController::class, 'testAiConnector'])->middleware('throttle:10,1')->name('ai-connector.test');
            Route::get('insights', [Http\ProController::class, 'insights'])->name('insights');
            Route::post('insights/coach', [Http\ProController::class, 'coach'])->middleware('throttle:10,1')->name('coach');

            Route::get('leads/{lead}/calls', [Http\ProController::class, 'leadCalls'])->whereNumber('lead')->name('lead-calls');
            Route::get('calls/{id}/recording', [Http\ProController::class, 'recording'])->whereNumber('id')->name('recording');
            Route::post('calls/{id}/action', [Http\ProController::class, 'runCallAction'])->whereNumber('id')->name('call-action');
            Route::post('calls/{id}/reanalyse', [Http\ProController::class, 'reanalyse'])->whereNumber('id')->name('reanalyse');
            Route::get('telecaller', [Http\ProController::class, 'telecaller'])->name('telecaller');
            Route::post('tokens', [Http\ProController::class, 'createToken'])->name('tokens.store');
            Route::delete('tokens/{id}', [Http\ProController::class, 'deleteToken'])->whereNumber('id')->name('tokens.destroy');
            Route::post('routes', [Http\ProController::class, 'saveRoute'])->name('routes.save');
            Route::post('calls/simulate', [Http\ProController::class, 'simulate'])->name('simulate');
        });
    }

    /** Any activity moves the lead up its stage; contact through someone else's channel is reported (duplicate control). */
    private function activityHooks(): void
    {
        $touch = fn ($m) => Activity::touchFrom($m);
        // Every kind of timeline entry: history rows, notes, reminders, follow-ups and their reports,
        // call reports, orders, WhatsApp (Cloud API) messages and emails. What the follow-up engine
        // books by itself does not count (Activity::isAutomatic).
        foreach ([\App\Models\LeadHistory::class, \App\Models\Notes::class, \App\Models\LeadReminder::class, \App\Models\Followup::class,
            \App\Models\FollowupReport::class, \App\Models\CallReport::class, \App\Models\LeadOrder::class, \App\Models\WhatsappMessage::class,
            \App\LeadMail\Models\LeadEmail::class] as $cls) {
            if (class_exists($cls)) {
                $cls::created($touch);
            }
        }
        \App\Models\Lead::updated(function ($lead) {
            if ($lead->wasChanged('stage_id') || $lead->wasChanged('status')) {
                Activity::touch($lead->id);
            }
        });

        if (class_exists(\App\WaLite\Models\WaLiteMessage::class)) {
            \App\WaLite\Models\WaLiteMessage::created(function ($m) {
                if ($m->is_history) {
                    return;
                }
                $chat = DB::table('walite_chats')->where('id', $m->chat_id)->first(['lead_id']);
                if (! $chat || ! $chat->lead_id) {
                    return;
                }
                Activity::touch($chat->lead_id, $m->sent_at ?: now());
                if (! $m->from_me) {
                    $owner = DB::table('walite_accounts')->where('id', $m->account_id)->value('user_id');
                    Duplicates::touched((int) $chat->lead_id, $owner ? (int) $owner : null, 'whatsapp', $m->preview());
                }
            });
        }
        if (class_exists(\App\Social\Models\SocialMessage::class)) {
            \App\Social\Models\SocialMessage::created(function ($m) {
                $t = DB::table('social_threads')->where('id', $m->thread_id)->first(['lead_id', 'account_id', 'provider']);
                if (! $t || ! $t->lead_id) {
                    return;
                }
                Activity::touch($t->lead_id);
                if (! $m->from_me) {
                    $acc = \App\Social\Models\SocialAccount::withTrashed()->find($t->account_id);
                    Duplicates::touched((int) $t->lead_id, $acc ? ((int) $acc->setting('user_id') ?: null) : null, $t->provider, $m->body);
                }
            });
        }
    }
}
