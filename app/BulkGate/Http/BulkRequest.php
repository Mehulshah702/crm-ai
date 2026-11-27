<?php

namespace App\BulkGate\Http;

use App\BulkGate\Origin;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Route middleware "bulkgate.bulk:<origin>": the whole request is one bulk batch, so
 * every change it makes (and every job it queues) carries that origin and batch id.
 *
 * When the route has a {batch} model (bulk SMS / WhatsApp / email), the batch id is that
 * batch's own ("bulk_whatsapp_batch:42"), so start, retry and resend of one campaign
 * share it. Otherwise each request gets a fresh id.
 */
class BulkRequest
{
    public function handle(Request $request, Closure $next, string $origin = Origin::BULK_ACTION)
    {
        if (Origin::isBulk()) {
            return $next($request);
        }

        $batch = $request->route('batch');
        $id = $batch instanceof Model ? $batch->getTable().':'.$batch->getKey() : Origin::newBatchId();

        return Origin::run($origin, mb_substr($id, 0, 36), fn () => $next($request));
    }
}
