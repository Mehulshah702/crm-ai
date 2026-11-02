<?php

namespace App\SetuGroups;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * v5: WhatsApp groups in WhatsApp Lite, and shared leads. config/app.php providers (after WaLite).
 * Permissions (Users → Roles): whatsapp_lite.groups, whatsapp_lite.groups_manage, lead_shares.manage.
 */
class SetuGroupsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::middleware(config('walite.middleware', ['web', 'auth']))->group(function () {
            Route::prefix('walite/groups')->name('groups.')->group(function () {
                Route::get('/', [Http\GroupsController::class, 'index'])->name('index');
                Route::get('list', [Http\GroupsController::class, 'list'])->name('list');
                Route::get('numbers/{account}', [Http\GroupsController::class, 'numberGroups'])->whereNumber('account')->name('numbers');
                Route::post('share', [Http\GroupsController::class, 'share'])->name('share');
                Route::post('settings', [Http\GroupsController::class, 'saveSettings'])->name('settings.save');
                Route::get('media/{message}', [Http\GroupsController::class, 'media'])->whereNumber('message')->name('media');
                Route::get('office', [Http\GroupsController::class, 'officeList'])->name('office.index');
                Route::post('office', [Http\GroupsController::class, 'officeAdd'])->name('office.store');
                Route::delete('office/{id}', [Http\GroupsController::class, 'officeRemove'])->whereNumber('id')->name('office.destroy');
                Route::get('avatar/chat/{chat}', [Http\AvatarController::class, 'chat'])->whereNumber('chat')->name('avatar.chat');
                Route::get('avatar/{group}', [Http\AvatarController::class, 'group'])->whereNumber('group')->name('avatar');
                Route::get('{group}/messages', [Http\GroupsController::class, 'messages'])->whereNumber('group')->name('messages');
                Route::post('{group}/send', [Http\GroupsController::class, 'send'])->whereNumber('group')->middleware('throttle:60,1')->name('send');
                Route::get('{group}/info', [Http\GroupsController::class, 'info'])->whereNumber('group')->name('info');
                Route::post('{group}/link', [Http\GroupsController::class, 'link'])->whereNumber('group')->name('link');
                Route::post('{group}/posting', [Http\GroupsController::class, 'posting'])->whereNumber('group')->name('posting');
                Route::post('{group}/remove', [Http\GroupsController::class, 'remove'])->whereNumber('group')->name('remove');
                Route::post('{group}/members/{member}/lead', [Http\GroupsController::class, 'memberLead'])->whereNumber('group')->whereNumber('member')->name('member-lead');
            });
            Route::prefix('shares')->name('shares.')->group(function () {
                Route::get('lead/{lead}', [Http\SharesController::class, 'info'])->whereNumber('lead')->name('info');
                Route::get('lead/{lead}/group-messages', [Http\SharesController::class, 'groupMessages'])->whereNumber('lead')->name('group-messages');
                Route::get('flags', [Http\SharesController::class, 'flags'])->name('flags');
                Route::post('/', [Http\SharesController::class, 'store'])->name('store');
                Route::delete('{share}', [Http\SharesController::class, 'destroy'])->whereNumber('share')->name('destroy');
                Route::post('{share}/stage', [Http\SharesController::class, 'stage'])->whereNumber('share')->name('stage');
                Route::post('destination', [Http\SharesController::class, 'destination'])->name('destination');
                Route::post('destination/stage', [Http\SharesController::class, 'createStage'])->name('create-stage');
            });
        });
    }
}
