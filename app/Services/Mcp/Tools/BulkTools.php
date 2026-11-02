<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\BulkActionController;
use App\Models\BulkEmailBatch;
use App\Models\BulkSmsBatch;
use App\Models\BulkWhatsappBatch;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Bulk SMS/WhatsApp/email send. These are queue+dispatch operations built on
 * recipient-gathering logic (stage/pipeline expansion, audience filters,
 * per-channel template + credential resolution) that already lives in
 * BulkActionController. Rather than re-implement that here — and risk it
 * drifting from the web UI's behavior — each tool impersonates the tenant
 * admin just long enough to call the controller's own store()/start() methods
 * directly, since that controller resolves everything through auth()->user().
 */
class BulkTools
{
    public function sendSms(User $admin, array $args): array
    {
        return $this->run($admin, function (BulkActionController $c) use ($args) {
            $store = $c->smsStore($this->request([
                'source_type'     => $args['source_type'] ?? null,
                'stage_ids'       => $args['stage_ids'] ?? [],
                'sms_template_id' => $args['sms_template_id'] ?? null,
                'filters'         => $args['filters'] ?? [],
                'queue_name'      => $args['queue_name'] ?? null,
            ]));

            $batch = $this->batchFromStore($store, BulkSmsBatch::class);

            return $this->result($store, $c->smsStart($batch));
        });
    }

    public function sendWhatsapp(User $admin, array $args): array
    {
        return $this->run($admin, function (BulkActionController $c) use ($args) {
            $store = $c->whatsappStore($this->request([
                'source_type'          => $args['source_type'] ?? null,
                'stage_ids'            => $args['stage_ids'] ?? [],
                'whatsapp_template_id' => $args['whatsapp_template_id'] ?? null,
                'variable_mappings'    => $args['variable_mappings'] ?? [],
                'header_media_url'     => $args['header_media_url'] ?? null,
                'header_media_name'    => $args['header_media_name'] ?? null,
                'filters'              => $args['filters'] ?? [],
                'queue_name'           => $args['queue_name'] ?? null,
            ]));

            $batch = $this->batchFromStore($store, BulkWhatsappBatch::class);

            return $this->result($store, $c->whatsappStart($batch));
        });
    }

    public function sendEmail(User $admin, array $args): array
    {
        return $this->run($admin, function (BulkActionController $c) use ($args) {
            $store = $c->emailStore($this->request([
                'source_type'       => $args['source_type'] ?? null,
                'stage_ids'         => $args['stage_ids'] ?? [],
                'email_template_id' => $args['email_template_id'] ?? null,
                'filters'           => $args['filters'] ?? [],
                'queue_name'        => $args['queue_name'] ?? null,
            ]));

            $batch = $this->batchFromStore($store, BulkEmailBatch::class);

            return $this->result($store, $c->emailStart($batch));
        });
    }

    /**
     * Impersonate the tenant admin on the "web" guard for the duration of the
     * closure, then drop the guard entirely — nothing here touches the
     * session (this route runs under the sessionless "api" middleware group),
     * so there is no state to restore, only to discard.
     */
    private function run(User $admin, Closure $fn): array
    {
        Auth::guard('web')->setUser($admin);

        try {
            return $fn(app(BulkActionController::class));
        } catch (HttpException $e) {
            throw new McpToolException(
                $e->getStatusCode() === 403
                    ? 'The tenant admin account does not have permission for this bulk action.'
                    : ($e->getMessage() ?: 'Bulk send request failed.')
            );
        } finally {
            Auth::forgetGuards();
        }
    }

    private function request(array $data): Request
    {
        return Request::create('/internal/mcp-bulk', 'POST', array_filter($data, fn ($v) => $v !== null));
    }

    private function batchFromStore(JsonResponse $storeResponse, string $model)
    {
        $data = json_decode($storeResponse->getContent(), true);

        if ($storeResponse->getStatusCode() >= 400) {
            throw new McpToolException($data['message'] ?? 'Could not build the send queue.');
        }

        $batch = $model::find($data['batch']['id'] ?? null);
        if (!$batch) {
            throw new McpToolException('The batch was created but could not be reloaded.');
        }

        return $batch;
    }

    private function result(JsonResponse $storeResponse, JsonResponse $startResponse): array
    {
        $store = json_decode($storeResponse->getContent(), true);
        $start = json_decode($startResponse->getContent(), true);

        if ($startResponse->getStatusCode() >= 400) {
            throw new McpToolException($start['message'] ?? 'Could not start the send.');
        }

        return [
            'batch_id'         => $store['batch']['id'],
            'total_recipients' => $store['batch']['total_count'],
            'queued'           => $start['queued'] ?? 0,
        ];
    }
}
