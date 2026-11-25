<?php

namespace App\WaLite\Services;

/**
 * A message could not be stored right now, for a reason a later attempt fixes: a database deadlock,
 * a lock wait, a duplicate another request has just written, or another message of the same customer
 * still being stored. The webhook then answers 503, and the gateway sends the event again (it retries
 * every status except 401 / 403 / 404 / 419). Resending is safe: a message already stored is skipped.
 */
class IngestRetryException extends \RuntimeException
{
}
