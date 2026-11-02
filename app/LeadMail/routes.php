<?php

use App\LeadMail\Http\Controllers\AccountController;
use App\LeadMail\Http\Controllers\ComposeController;
use App\LeadMail\Http\Controllers\GoogleController;
use App\LeadMail\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('lead-mail')->name('leadmail.')->group(function () {
    Route::get('lead/{leadId}/compose', [ComposeController::class, 'data'])->where('leadId', '[0-9]+')->name('compose');
    Route::post('lead/{leadId}/send', [ComposeController::class, 'send'])->where('leadId', '[0-9]+')->name('send');
    Route::get('lead/{leadId}/emails', [ComposeController::class, 'index'])->where('leadId', '[0-9]+')->name('emails');
    Route::get('email/{email}/attachment/{index}', [ComposeController::class, 'attachment'])->where('index', '[0-9]+')->name('attachment');

    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::put('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
    Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
    Route::get('google/connect', [GoogleController::class, 'connect'])->name('google.connect');
    Route::get('google/callback', [GoogleController::class, 'callback'])->name('google.callback');
    Route::post('accounts/{account}/test', [AccountController::class, 'test'])->name('accounts.test');
});
