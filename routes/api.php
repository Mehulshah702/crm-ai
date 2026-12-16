<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('/v1/webhooks/receive/{secret}', 'App\Http\Controllers\Api\WebhookController@receive')->name('webhooks.receive');

Route::post('/v1/callyzer/webhook', 'App\Http\Controllers\Api\CallyzerWebhookController@handle')->name('callyzer.webhook');

// Inbound WhatsApp webhook from MSG91 (customer replies / status callbacks).
// Public on purpose: MSG91 calls it directly and sends no app credentials.
// Full URL: POST /api/msg91/webhook
Route::post('/msg91/webhook', 'App\Http\Controllers\Api\WhatsappWebhookController@handle')->name('msg91.webhook');

// Setu-SMS (the separate SMS website + app on this database) announces a customer's text. Signed with the shared secret, no session.
// Full URL: POST /api/setusms/events
Route::post('/setusms/events', [\App\Http\Controllers\Api\SetuSmsEventController::class, 'receive'])
    ->middleware([\App\Http\Middleware\VerifySetuSmsSignature::class, 'throttle:240,1'])->name('setusms.events');

// Setu-SMS keeps its OWN database: what it asks SetuCRM for to stay in step (the directory, the first load and the change feed of leads and contacts, the
// sign-in check, template text, the timeline write-back). Same signature as the events door. See docs/setu-sms-sync.md.
// Full URL: POST /api/setusms/v1/{companies|auth/check|directory|rows|changes|fingerprint|render|timeline}
Route::prefix('setusms/v1')->middleware([\App\Http\Middleware\VerifySetuSmsSignature::class, 'throttle:600,1'])->group(function () {
    $c = \App\Http\Controllers\Api\SetuSmsSyncController::class;
    Route::post('companies', [$c, 'companies'])->name('setusms.v1.companies');
    Route::post('auth/check', [$c, 'authCheck'])->name('setusms.v1.auth');
    Route::post('directory', [$c, 'directory'])->name('setusms.v1.directory');
    Route::post('rows', [$c, 'rows'])->name('setusms.v1.rows');
    Route::post('changes', [$c, 'changes'])->name('setusms.v1.changes');
    Route::post('fingerprint', [$c, 'fingerprint'])->name('setusms.v1.fingerprint');
    Route::post('render', [$c, 'render'])->name('setusms.v1.render');
    Route::post('timeline', [$c, 'timeline'])->name('setusms.v1.timeline');
});

// Ecommerce website events: a shopper action on the site moves their lead.
// Public on purpose — websites call these directly with no app session. The
// token identifies the website, the X-Webhook-Secret header authenticates it.
Route::prefix('v1/website-events/{token}')->group(function () {
    Route::get('/ping', 'App\Http\Controllers\Api\WebsiteEventController@ping')->name('website-events.ping');
    Route::post('/', 'App\Http\Controllers\Api\WebsiteEventController@receive')->name('website-events.receive');

    // The same website asks SetuCRM to send one WhatsApp message through the company's
    // WhatsApp Lite number (the walite_send_message MCP tool). Same token + secret.
    Route::get('/whatsapp', 'App\Http\Controllers\Api\WebsiteWhatsappController@ping')->name('website-events.whatsapp.ping');
    Route::post('/whatsapp', 'App\Http\Controllers\Api\WebsiteWhatsappController@send')->name('website-events.whatsapp.send');
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// MCP (Model Context Protocol) server — one connection per admin/tenant,
// each with its own slug + bearer token. Full URL: POST /api/mcp/{slug}.
// See config/mcp.php and app/Services/Mcp.
Route::post('/mcp/{slug}', 'App\Http\Controllers\Api\McpController@handle')
    ->middleware(['mcp.auth', 'bulkgate.ratelimit'])
    ->name('mcp.handle');

// Bulk gate (docs/PLAN-bulk-gate.md): incremental sync from the change log, the REST
// twin of the sync_changes MCP tool. Same bearer tokens as the MCP server; the master
// token names the account with ?admin_email=.
Route::get('/v2/changes', [\App\BulkGate\Http\ChangesController::class, 'index'])
    ->defaults('slug', 'main')
    ->middleware(['mcp.auth', 'bulkgate.ratelimit'])
    ->name('api.v2.changes');

// Bulk lane (bulk gate, part 5): REST twin of bulk_submit / bulk_status / bulk_result / bulk_cancel.
Route::middleware(['mcp.auth', 'bulkgate.ratelimit'])->prefix('v2/bulk')->name('api.v2.bulk.')->group(function () {
    Route::post('/', [\App\BulkGate\Http\BulkController::class, 'store'])->defaults('slug', 'main')->name('store');
    Route::get('/{uuid}', [\App\BulkGate\Http\BulkController::class, 'show'])->defaults('slug', 'main')->whereUuid('uuid')->name('show');
    Route::get('/{uuid}/result', [\App\BulkGate\Http\BulkController::class, 'result'])->defaults('slug', 'main')->whereUuid('uuid')->name('result');
    Route::post('/{uuid}/cancel', [\App\BulkGate\Http\BulkController::class, 'cancel'])->defaults('slug', 'main')->whereUuid('uuid')->name('cancel');
});
Route::get('/v2/bulk/{uuid}/result.jsonl', [\App\BulkGate\Http\BulkController::class, 'resultFile'])
    ->whereUuid('uuid')
    ->middleware('signed')
    ->name('api.v2.bulk.result_file');

// Webhooks v2: the result_file_url of a bulk.completed event (signed, expiring link).
Route::get('/v2/bulk-results/{batch}', [\App\BulkGate\Http\BulkResultFileController::class, 'show'])
    ->whereNumber('batch')
    ->middleware('signed')
    ->name('api.v2.bulk_result_file');

// Leads REST API — public on purpose (no auth). Optional ?admin_id= narrows it to one tenant.
// GET /api/v1/leads?page=1&per_page=25 — newest created first, full contact included.
Route::get('/v1/leads', 'App\Http\Controllers\Api\LeadApiController@index')->name('api.leads.index');
