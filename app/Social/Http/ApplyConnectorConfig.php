<?php

namespace App\Social\Http;

use App\Social\Services\SocialConfig;
use Closure;
use Illuminate\Http\Request;

/** Connector settings saved on the Integrations screen (Meta, LinkedIn, Google) override .env for the logged-in company. */
class ApplyConnectorConfig
{
    public function handle(Request $request, Closure $next)
    {
        try {
            SocialConfig::apply();
        } catch (\Throwable $e) {
            // settings table missing: .env only
        }

        return $next($request);
    }
}
