<?php

use App\WaLite\Http\Controllers\AccountController;
use App\WaLite\Http\Controllers\ChatController;
use App\WaLite\Automation\Http\BotController;
use App\WaLite\Automation\Http\BroadcastController;
use App\WaLite\Automation\Http\TemplateController;
use Illuminate\Support\Facades\Route;

// Loaded by WaLiteServiceProvider inside config('walite.middleware') (web + auth).
Route::prefix('walite')->name('walite.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts/lead-settings', [AccountController::class, 'leadSettings'])->name('accounts.lead-settings');
    Route::get('accounts/create', [AccountController::class, 'create'])->name('accounts.create');
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::get('accounts/{account}/edit', [AccountController::class, 'edit'])->name('accounts.edit');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
    Route::get('accounts/{account}/connect', [AccountController::class, 'connect'])->name('accounts.connect');
    Route::post('accounts/{account}/start', [AccountController::class, 'start'])->name('accounts.start');
    Route::post('accounts/{account}/pair', [AccountController::class, 'pair'])->name('accounts.pair');
    Route::post('accounts/{account}/lead-route', [AccountController::class, 'leadRoute'])->name('accounts.lead-route');
    Route::get('accounts/{account}/status', [AccountController::class, 'status'])->name('accounts.status');
    Route::post('accounts/{account}/logout', [AccountController::class, 'logout'])->name('accounts.logout');
    Route::post('accounts/{account}/reconnect', [AccountController::class, 'reconnect'])->name('accounts.reconnect');

    Route::get('inbox', [ChatController::class, 'inbox'])->name('inbox');
    Route::get('chats', [ChatController::class, 'chats'])->name('chats');
    Route::get('chats/{chat}/messages', [ChatController::class, 'messages'])->name('chats.messages');
    Route::post('chats/{chat}/send', [ChatController::class, 'send'])->name('chats.send');
    Route::post('chats/{chat}/read', [ChatController::class, 'read'])->name('chats.read');
    Route::post('chats/{chat}/link', [ChatController::class, 'link'])->name('chats.link');
    Route::get('leads/search', [ChatController::class, 'searchLeads'])->name('leads.search');

    Route::get('lead/{leadId}/messages', [ChatController::class, 'leadMessages'])->where('leadId', '[0-9]+')->name('lead.messages');
    Route::get('lead/{leadId}/timeline', [ChatController::class, 'leadTimeline'])->where('leadId', '[0-9]+')->name('lead.timeline');
    Route::post('lead/{leadId}/send', [ChatController::class, 'leadSend'])->where('leadId', '[0-9]+')->name('lead.send');

    Route::get('board/whatsapp-leads', [ChatController::class, 'boardLeads'])->name('board.leads');

    Route::get('media/{message}', [ChatController::class, 'media'])->name('media');

    // Templates, Salesbot, Broadcasts (Kommo-style)
    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('templates/list', [TemplateController::class, 'list'])->name('templates.list');
    Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::post('templates/ai', [TemplateController::class, 'ai'])->name('templates.ai');
    Route::post('templates/{template}', [TemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
    Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');
    Route::get('templates/{template}/render', [TemplateController::class, 'render'])->whereNumber('template')->name('templates.render');
    Route::get('templates/{template}/media', [TemplateController::class, 'media'])->whereNumber('template')->name('templates.media');

    Route::get('bots', [BotController::class, 'index'])->name('bots.index');
    Route::get('bots/create', [BotController::class, 'create'])->name('bots.create');
    Route::get('bots/manual', [BotController::class, 'manual'])->name('bots.manual');
    Route::post('bots', [BotController::class, 'store'])->name('bots.store');
    Route::get('bots/{bot}/edit', [BotController::class, 'edit'])->whereNumber('bot')->name('bots.edit');
    Route::put('bots/{bot}', [BotController::class, 'update'])->whereNumber('bot')->name('bots.update');
    Route::post('bots/{bot}/toggle', [BotController::class, 'toggle'])->whereNumber('bot')->name('bots.toggle');
    Route::post('bots/{bot}/run', [BotController::class, 'run'])->whereNumber('bot')->name('bots.run');
    Route::delete('bots/{bot}', [BotController::class, 'destroy'])->whereNumber('bot')->name('bots.destroy');
    Route::post('bot-runs/{run}/stop', [BotController::class, 'stopRun'])->whereNumber('run')->name('bots.runs.stop');

    Route::get('broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
    Route::get('broadcasts/create', [BroadcastController::class, 'create'])->name('broadcasts.create');
    Route::post('broadcasts/audience', [BroadcastController::class, 'audience'])->name('broadcasts.audience');
    Route::post('broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');
    Route::get('broadcasts/{broadcast}', [BroadcastController::class, 'show'])->whereNumber('broadcast')->name('broadcasts.show');
    Route::get('broadcasts/{broadcast}/status', [BroadcastController::class, 'status'])->whereNumber('broadcast')->name('broadcasts.status');
    Route::post('broadcasts/{broadcast}/action', [BroadcastController::class, 'action'])->whereNumber('broadcast')->name('broadcasts.action');
});
