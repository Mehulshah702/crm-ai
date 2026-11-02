<?php

namespace App\Social;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Social lead channels (Instagram, Facebook, LinkedIn, IndiaMART) and the unified Chats inbox. config/app.php providers. */
class SocialServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Console\PollCommand::class]);
        }
        // connector settings from the Integrations screen: web requests (per company) and scheduled jobs (the company that saved them)
        $this->app['router']->pushMiddlewareToGroup('web', Http\ApplyConnectorConfig::class);
        if ($this->app->runningInConsole()) {
            $this->app->booted(function () { try { Services\SocialConfig::apply(); } catch (\Throwable $e) { /* not migrated */ } });
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('social:poll')->everyTenMinutes()->withoutOverlapping(15);
        });
        if ($this->app->routesAreCached()) {
            return;
        }
        // Meta calls these from the internet: no session, no CSRF — verified by signature / verify token.
        Route::get('social/webhook/meta', [Http\WebhookController::class, 'verify'])->name('social.webhook.meta');
        Route::post('social/webhook/meta', [Http\WebhookController::class, 'receive']);
        Route::match(['get', 'post'], 'social/webhook/indiamart/{token}', [Http\WebhookController::class, 'indiamart'])
            ->where('token', '[A-Za-z0-9]{32,80}')->name('social.webhook.indiamart');

        Route::middleware(config('social.middleware', ['web', 'auth']))->group(function () {
            Route::get('chats', [Http\ChatsController::class, 'index'])->name('social.chats');
            Route::get('chats/list', [Http\ChatsController::class, 'list'])->name('social.chats.list');
            Route::get('chats/social/{thread}/messages', [Http\ChatsController::class, 'messages'])->whereNumber('thread')->name('social.chats.messages');
            Route::post('chats/social/{thread}/send', [Http\ChatsController::class, 'send'])->whereNumber('thread')->name('social.chats.send');

            Route::get('integrations', [Http\IntegrationsController::class, 'index'])->name('social.integrations');
            Route::get('integrations/meta/connect', [Http\IntegrationsController::class, 'metaConnect'])->name('social.meta.connect');
            Route::get('integrations/meta/callback', [Http\IntegrationsController::class, 'metaCallback'])->name('social.meta.callback');
            Route::get('integrations/meta/choose', [Http\IntegrationsController::class, 'metaChoose'])->name('social.meta.choose');
            Route::post('integrations/meta/save', [Http\IntegrationsController::class, 'metaSave'])->name('social.meta.save');
            Route::get('integrations/linkedin/connect', [Http\IntegrationsController::class, 'linkedinConnect'])->name('social.linkedin.connect');
            Route::get('integrations/linkedin/callback', [Http\IntegrationsController::class, 'linkedinCallback'])->name('social.linkedin.callback');
            Route::post('integrations/indiamart', [Http\IntegrationsController::class, 'indiamartSave'])->name('social.indiamart.save');
            Route::post('integrations/channels/{account}/push-url', [Http\IntegrationsController::class, 'indiamartPushUrl'])->whereNumber('account')->name('social.indiamart.push-url');
            Route::post('integrations/connector', [Http\IntegrationsController::class, 'saveConnector'])->name('social.connector.save');
            Route::post('integrations/connector/test', [Http\IntegrationsController::class, 'testConnector'])->name('social.connector.test');
            Route::post('integrations/sandbox', [Http\IntegrationsController::class, 'sandbox'])->name('social.sandbox');
            Route::post('integrations/channels/{account}/settings', [Http\IntegrationsController::class, 'settings'])->whereNumber('account')->name('social.account.settings');
            Route::post('integrations/channels/{account}/test', [Http\IntegrationsController::class, 'test'])->whereNumber('account')->name('social.account.test');
            Route::post('integrations/channels/{account}/poll', [Http\IntegrationsController::class, 'poll'])->whereNumber('account')->name('social.account.poll');
            Route::delete('integrations/channels/{account}', [Http\IntegrationsController::class, 'destroy'])->whereNumber('account')->name('social.account.destroy');
        });
    }
}
