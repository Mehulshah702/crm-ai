<?php

namespace App\LeadMail;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Email from the lead card (Kommo-style). Registered in config/app.php. */
class LeadMailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Models resolve from the controllers' type hints (no global Route::model,
        // which would clash with other {account} routes such as WhatsApp Lite).
        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth', 'admin'])->group(__DIR__.'/routes.php');
        }
    }
}
