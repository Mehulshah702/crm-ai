<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsappApiService
{
    private const SEND_ENDPOINT = 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/';

    /** MSG91 "Send Message (once Session Started)" — free-form, non-template sends. */
    private const SESSION_ENDPOINT = 'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/';

    /** Media kinds WhatsApp accepts as a free-form session message. */
    public const MEDIA_TYPES = ['image', 'video', 'document', 'audio'];

    private string $authKey;
    private string $integratedNumber;

    public function __construct(?string $authKey = null, ?string $integratedNumber = null)
    {
        // Cast rather than default: an unset config key returns null, not the
        // fallback, so `?? config(...)` alone still assigns null to these
        // string properties and throws before the caller reaches anything.
        $this->authKey          = (string) ($authKey ?? config('services.msg91.authkey', ''));
        $this->integratedNumber = (string) ($integratedNumber ?? config('services.msg91.whatsapp_number', ''));
    }

    /**
     * Send a WhatsApp template message.
     *
     * @param string      $to               Recipient phone in international format (e.g. 919925030650)
     * @param string      $templateName     MSG91 template slug
     * @param string|null $namespace        Template namespace from MSG91
     * @param array       $variableMappings ['body' => [['position'=>1,'field'=>'contact.name',...]], 'header' => [...]]
     * @param array       $crmData          ['contact.name' => 'John', 'lead.title' => 'Deal', ...]
     * @param array       $headerMedia      ['type'=>'image','value'=>'https://…','filename'=>'x.pdf'] for media-header templates
     */
    public function sendTemplate(
        string $to,
        string $templateName,
        ?string $namespace = null,
        array $variableMappings = [],
        array $crmData = [],
        array $headerMedia = []
    ): array {
        $components = $this->buildComponents($variableMappings, $crmData, $headerMedia);

        $templatePayload = [
            'name'              => $templateName,
            'language'          => ['code' => 'en', 'policy' => 'deterministic'],
            'to_and_components' => [
                [
                    'to'         => [$to],
                    'components' => empty($components) ? (object) [] : $components,
                ],
            ],
        ];

        if ($namespace) {
            $templatePayload['namespace'] = $namespace;
        }

        $body = [
            'integrated_number' => $this->integratedNumber,
            'content_type'      => 'template',
            'payload'           => [
                'messaging_product' => 'whatsapp',
                'type'              => 'template',
                'template'          => $templatePayload,
            ],
        ];

        Log::debug("WhatsappApiService: variableMappings=" . json_encode($variableMappings) . " | components=" . json_encode($components));
        Log::debug("WhatsappApiService sending: " . json_encode($body));

        try {
            // Without a timeout a stalled MSG91 call holds up whatever sent it
            // (a queue worker, a stage rule) for Laravel's 30-second default.
            $response = Http::withHeaders(['authkey' => $this->authKey])
                ->connectTimeout(5)
                ->timeout(15)
                ->asJson()
                ->post(self::SEND_ENDPOINT, $body);

            Log::info("WhatsappApiService: to={$to} | template={$templateName} | status={$response->status()} | body=" . substr($response->body(), 0, 500));

            return [
                'ok'     => $this->responseAccepted($response->successful(), $response->body()),
                'status' => $response->status(),
                'body'   => $response->body(),
            ];
        } catch (\Exception $e) {
            Log::error("WhatsappApiService: Exception for {$to}: " . $e->getMessage());
            return ['ok' => false, 'status' => 0, 'body' => $e->getMessage()];
        }
    }

    /**
     * Send a free-form ("session") text message — no template, no approval.
     *
     * Only valid inside the 24-hour customer service window that the customer's
     * own inbound message opens; outside it WhatsApp rejects everything but an
     * approved template, so callers must check WhatsappSession first.
     *
     * Note this endpoint differs from the template one: it takes its arguments
     * as query parameters and sends no request body.
     *
     * @param string $to   Recipient phone in international format (e.g. 919925030650)
     * @param string $text The message body
     */
    public function sendText(string $to, string $text): array
    {
        // The parameters go in a JSON body, matching the other content types on
        // this endpoint (interactive, location, …). Passing them as query
        // parameters instead makes MSG91 reject the call with
        // "Invalid json in request for Content type:-application/json".
        return $this->postSession([
            'integrated_number' => $this->integratedNumber,
            'recipient_number'  => $to,
            'content_type'      => 'text',
            'text'              => $text,
        ]);
    }

    /**
     * Send a free-form ("session") media message — an image, video, document or
     * audio file, with an optional caption.
     *
     * Same rule as sendText(): only valid inside the 24-hour window, so callers
     * must check WhatsappSession first. The file is never uploaded to MSG91 —
     * it fetches the URL itself, so it must be reachable from the public
     * internet and answer quickly (its fetcher gives up after ~2 seconds).
     *
     * The payload shape is not guesswork: probing the endpoint on 2026-08-04
     * showed `content_type` must be the media type itself ("media" is rejected
     * with "invalid content_type in request") and the URL must sit at the top
     * level in `attachment_url` ("attachment_url not found in request" when it
     * is nested under `media`/`image`).
     *
     * @param string      $to       Recipient phone in international format
     * @param string      $type     One of self::MEDIA_TYPES
     * @param string      $url      Publicly reachable media URL
     * @param string|null $caption  Shown under the media (not supported for audio)
     * @param string|null $filename Display name, documents only
     */
    public function sendMedia(
        string $to,
        string $type,
        string $url,
        ?string $caption = null,
        ?string $filename = null
    ): array {
        $type = strtolower(trim($type));

        if (!in_array($type, self::MEDIA_TYPES, true)) {
            return ['ok' => false, 'status' => 0, 'body' => "Unsupported WhatsApp media type '{$type}'."];
        }

        $caption  = trim((string) $caption);
        $filename = trim((string) $filename);

        $body = [
            'integrated_number' => $this->integratedNumber,
            'recipient_number'  => $to,
            'content_type'      => $type,
            'attachment_url'    => $url,
        ];

        // Audio messages have no caption; only documents carry a filename.
        if ($caption !== '' && $type !== 'audio') {
            $body['caption'] = $caption;
        }
        if ($filename !== '' && $type === 'document') {
            $body['filename'] = $filename;
        }

        return $this->postSession($body);
    }

    /** POST one free-form message body to the session endpoint. */
    private function postSession(array $body): array
    {
        $to   = $body['recipient_number'] ?? '';
        $kind = $body['content_type'] ?? '';

        // The media URL is the usual suspect when MSG91 answers 200 but nothing
        // arrives, so it has to be in the log line to be diagnosable at all.
        $media  = $body['attachment_url'] ?? null;
        $urlBit = $media ? " | media={$media}" : '';

        try {
            $response = Http::withHeaders([
                'authkey' => $this->authKey,
                'accept'  => 'application/json',
            ])->connectTimeout(5)->timeout(15)->asJson()->post(self::SESSION_ENDPOINT, $body);

            Log::info("WhatsappApiService session send: to={$to} | content_type={$kind}{$urlBit} | status={$response->status()} | body=" . substr($response->body(), 0, 500));

            return [
                'ok'     => $this->responseAccepted($response->successful(), $response->body()),
                'status' => $response->status(),
                'body'   => $response->body(),
            ];
        } catch (\Exception $e) {
            Log::error("WhatsappApiService session send: Exception for {$to}{$urlBit}: " . $e->getMessage());
            return ['ok' => false, 'status' => 0, 'body' => $e->getMessage()];
        }
    }

    /** Content types Meta accepts for each media kind. */
    private const MEDIA_MIMES = [
        'image'    => ['image/jpeg', 'image/png'],
        'video'    => ['video/mp4', 'video/3gpp'],
        'document' => [], // Meta accepts many document types; leave it unchecked.
        'audio'    => [],
    ];

    /**
     * Preflight a media URL the way Meta will fetch it.
     *
     * Meta downloads the link itself and decodes it as a real media file; a
     * share page, a redirect to HTML, or a host it cannot reach all come back as
     * "131053 Media upload error" — and MSG91 accepts the send regardless and
     * answers 200, so without this check a send reports success but is never
     * delivered.
     *
     * Returns a human-readable reason to reject, or null when the URL looks
     * sendable. Ambiguous results (timeouts, CDNs that block unknown clients)
     * deliberately pass: Meta fetches from its own network and may well succeed.
     *
     * BulkActionController and StageChangeRuleController still carry their own
     * copies of this for template header media; they can be pointed here.
     */
    public function verifyMediaUrl(string $url, string $type = 'image'): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return "That {$type} link could not be read. Paste the full URL of the file, starting with https://.";
        }

        // A LAN/loopback address resolves fine from this server but not from Meta's.
        if ($this->isPrivateHost($host)) {
            return "WhatsApp downloads the {$type} from the internet, and {$host} is only reachable on this network. "
                 . 'Host the file on your public site or a CDN and paste that link instead.';
        }

        if (!$this->hostResolves($host)) {
            return "No server was found at {$host}. Check the link — WhatsApp has to download the file from a public address.";
        }

        $response = $this->probeMediaUrl($url);
        if ($response === null) {
            Log::warning("WhatsappApiService: could not preflight media {$url} — allowing the send.");
            return null;
        }

        if (in_array($response->status(), [404, 410], true)) {
            return "The {$type} link returned HTTP {$response->status()} — there is no file at that address.";
        }

        // 401/403/5xx are ambiguous: many CDNs refuse HEAD or unknown user-agents
        // while serving Meta normally. Only a readable response is judged below.
        if (!$response->successful()) {
            Log::warning("WhatsappApiService: media {$url} answered HTTP {$response->status()} — allowing the send.");
            return null;
        }

        // The decisive check: Meta needs the file itself, not a page that shows it.
        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $allowed     = self::MEDIA_MIMES[strtolower($type)] ?? [];

        // A ranged GET or an edge that omits the type tells us nothing either way.
        if ($allowed && $contentType !== '' && !in_array($contentType, $allowed, true)) {
            $hint = str_starts_with($contentType, 'text/')
                ? ' That link opens a web page rather than the file — open the image itself and copy its direct link (it usually ends in .jpg or .png).'
                : '';

            return "That link serves {$contentType}, but WhatsApp needs " . implode(' or ', $allowed) . ".{$hint}";
        }

        return null;
    }

    /**
     * HEAD the media URL to read its content type. Some CDNs reject HEAD, so fall
     * back to a GET that asks for only the first byte. Null means unreachable.
     *
     * A browser user-agent is sent because plenty of CDNs (Wikimedia among them)
     * refuse default HTTP-library agents outright, which would otherwise look
     * like a broken link.
     */
    private function probeMediaUrl(string $url): ?\Illuminate\Http\Client\Response
    {
        $client = fn () => Http::timeout(8)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; SetuCRM-MediaCheck/1.0)'])
            ->withOptions(['allow_redirects' => true]);

        try {
            $response = $client()->head($url);

            if (in_array($response->status(), [403, 405, 501], true)) {
                $response = $client()->withHeaders(['Range' => 'bytes=0-0'])->get($url);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::warning("WhatsappApiService: media preflight failed for {$url}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Whether this server should fetch the given URL at all.
     *
     * Used before pulling down media a webhook told us about: that endpoint is
     * unauthenticated, so the URL in its payload is attacker-controllable and
     * must never be allowed to point at loopback or the private network.
     */
    public function isFetchableUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host   = parse_url($url, PHP_URL_HOST);

        if (!$host || !in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return !$this->isPrivateHost($host) && $this->hostResolves($host);
    }

    private function hostResolves(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        return gethostbyname($host) !== $host;   // unchanged return means lookup failed
    }

    /**
     * True when the host is loopback, a private/reserved IP, or a .local/.test
     * name — i.e. resolvable here but not from Meta's servers.
     */
    private function isPrivateHost(string $host): bool
    {
        $host = strtolower($host);

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return true;
        }

        // Resolve names too: a domain pointed at 192.168.x.x is just as unreachable.
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false; // could not resolve — let the fetch decide
        }

        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /**
     * Whether MSG91 actually accepted a send.
     *
     * The HTTP status alone is not enough: MSG91 answers rejected requests with
     * 200 OK and signals the failure only in the body — either as JSON
     * ({"status":"error","hasError":true,"errors":"…"}) or, when its own
     * upstream fetch fails, as bare prose like
     * "Resolving timed out after 2000 milliseconds".
     *
     * Every accepted send answers with JSON, so a 200 whose body is not JSON is
     * a failure, not an unrecognised success. Treating it as success is what
     * makes an undelivered message show a sent tick in the thread.
     */
    private function responseAccepted(bool $httpOk, string $body): bool
    {
        if (!$httpOk) {
            return false;
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            Log::warning('WhatsappApiService: non-JSON body on an HTTP-OK response, treating as failed: ' . substr($body, 0, 200));
            return false;
        }

        if (($decoded['hasError'] ?? false) === true) {
            return false;
        }

        return strtolower((string) ($decoded['status'] ?? '')) !== 'error';
    }

    /**
     * Best-effort pull of the MSG91 request/message id out of a send response,
     * for correlating later delivery/read callbacks and inbound replies.
     */
    public function messageIdFromResponse(array $result): ?string
    {
        $decoded = json_decode($result['body'] ?? '', true);
        if (!is_array($decoded)) return null;

        // Template sends answer with `request_id`; free-form session sends
        // answer with `data.message_uuid`.
        return $decoded['request_id']
            ?? $decoded['data']['request_id']
            ?? $decoded['messageId']
            ?? $decoded['data']['messageId']
            ?? $decoded['message_uuid']
            ?? $decoded['data']['message_uuid']
            ?? null;
    }

    /**
     * Human-readable failure reason from a send response.
     */
    public function errorFromResponse(array $result): string
    {
        $body    = $result['body'] ?? '';
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            // MSG91 puts the reason in `errors`, as either a string or a list.
            $errors = $decoded['errors'] ?? null;
            if (is_array($errors)) {
                $errors = implode(', ', array_map(fn($e) => is_scalar($e) ? (string) $e : json_encode($e), $errors));
            }

            $reason = $errors ?: ($decoded['message'] ?? $decoded['error'] ?? null);

            return (string) ($reason ?: substr($body, 0, 200));
        }

        return $body !== '' ? substr($body, 0, 200) : 'Send failed.';
    }

    /**
     * A contact with no known name is stored as literally "Unknown" (see
     * SyncGoogleSheets, WebhookController, CallyzerWebhookController) rather
     * than left blank — useful in the CRM's own lists, but not something a
     * customer should read back at themselves in a template greeting. This is
     * the one place every WhatsApp template send resolves a mapped field
     * (sendTemplate → buildComponents, and renderBody for the stored copy), so
     * fixing it here covers reply automation, stage change rules, bulk sends
     * and the backfill command without touching each of them separately.
     */
    private function resolveCrmValue(string $field, array $crmData): string
    {
        $value = (string) ($crmData[$field] ?? '');

        if ($field === 'contact.name' && (trim($value) === '' || strtolower(trim($value)) === 'unknown')) {
            return 'Customer';
        }

        return $value;
    }

    /**
     * Build MSG91 components object from variable mappings and resolved CRM data.
     * MSG91 format: { "body_1": {"type":"text","value":"..."}, "body_2": {...} }
     *
     * $variableMappings example:
     *   ['body' => [['position'=>1,'field'=>'contact.name'],['position'=>2,'field'=>'custom','custom_value'=>'Hello']]]
     *
     * A media header is passed separately as $headerMedia and takes the
     * header_1 slot: { "header_1": {"type":"image","value":"<media url>"} }.
     */
    private function buildComponents(array $variableMappings, array $crmData, array $headerMedia = []): array
    {
        $components = [];

        foreach (['header', 'body'] as $part) {
            if (empty($variableMappings[$part])) continue;

            $mappings = $variableMappings[$part];
            usort($mappings, fn($a, $b) => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));

            foreach ($mappings as $mapping) {
                $value = $mapping['field'] === 'custom'
                    ? ($mapping['custom_value'] ?? '')
                    : $this->resolveCrmValue($mapping['field'], $crmData);

                // Key format: body_1, body_2, header_1, etc.
                $key = $part . '_' . $mapping['position'];
                $components[$key] = ['type' => 'text', 'value' => (string) $value];
            }
        }

        // Applied last so it always wins the header_1 slot: a template with an
        // IMAGE/VIDEO/DOCUMENT header has no header text variables to collide with.
        $media = $this->buildMediaHeader($headerMedia);
        if ($media) {
            $components['header_1'] = $media;
        }

        return $components;
    }

    /**
     * Normalize the media-header input into the MSG91 header_1 component.
     * Returns null when no usable media was supplied.
     */
    private function buildMediaHeader(array $headerMedia): ?array
    {
        $type  = strtolower(trim((string) ($headerMedia['type'] ?? '')));
        $value = trim((string) ($headerMedia['value'] ?? ''));

        if ($value === '' || !in_array($type, ['image', 'video', 'document'], true)) {
            return null;
        }

        $component = ['type' => $type, 'value' => $value];

        // Documents display under their filename; MSG91 falls back to the URL without it.
        $filename = trim((string) ($headerMedia['filename'] ?? ''));
        if ($type === 'document' && $filename !== '') {
            $component['filename'] = $filename;
        }

        return $component;
    }

    /**
     * The header media format of a template — 'IMAGE', 'VIDEO' or 'DOCUMENT' —
     * or null when the template has no header or only a TEXT one. Templates that
     * return a format here cannot be sent without a media URL.
     */
    public function headerMediaFormat(array $templateComponents): ?string
    {
        foreach ($templateComponents as $comp) {
            if (strtolower($comp['type'] ?? '') !== 'header') continue;

            $format = strtoupper($comp['format'] ?? 'TEXT');
            return in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true) ? $format : null;
        }

        return null;
    }

    /**
     * Render the human-readable message text for a template by substituting the
     * variable mappings + resolved CRM data into the template's BODY (and, if
     * present, TEXT header) placeholders. Used to persist "what was actually
     * sent" for the lead activity timeline — mirrors buildComponents()'s value
     * resolution so the stored text matches the message MSG91 delivers.
     *
     * Returns an empty string if no body/header text is available.
     */
    public function renderBody(array $templateComponents, array $variableMappings = [], array $crmData = []): string
    {
        $parts = [];

        foreach (['header', 'body'] as $part) {
            $text = $this->componentText($templateComponents, $part);
            if ($text === '') continue;

            // Build position => resolved value for this component.
            $values = [];
            foreach (($variableMappings[$part] ?? []) as $mapping) {
                $value = ($mapping['field'] ?? '') === 'custom'
                    ? ($mapping['custom_value'] ?? '')
                    : $this->resolveCrmValue($mapping['field'] ?? '', $crmData);
                $values[(int) ($mapping['position'] ?? 0)] = (string) $value;
            }

            $rendered = preg_replace_callback('/\{\{(\d+)\}\}/', function ($m) use ($values) {
                $pos = (int) $m[1];
                return $values[$pos] ?? $m[0];
            }, $text);

            $parts[] = trim($rendered);
        }

        return trim(implode("\n", array_filter($parts)));
    }

    /**
     * Pull the raw text of a component ('body' or 'header') from a template's
     * component list. Only TEXT-format headers carry text.
     */
    private function componentText(array $templateComponents, string $part): string
    {
        foreach ($templateComponents as $comp) {
            if (strtolower($comp['type'] ?? '') !== $part) continue;
            if ($part === 'header' && strtoupper($comp['format'] ?? 'TEXT') !== 'TEXT') continue;
            return (string) ($comp['text'] ?? '');
        }
        return '';
    }

    /**
     * Parse variable positions from MSG91 template components.
     * Returns: [['component'=>'body','position'=>1], ['component'=>'header','position'=>1], ...]
     */
    public function parseTemplateVariables(array $templateComponents): array
    {
        $variables = [];

        foreach ($templateComponents as $comp) {
            $type = strtolower($comp['type'] ?? '');
            if (!in_array($type, ['body', 'header'])) continue;
            // Only TEXT headers have variables; skip IMAGE/VIDEO/DOCUMENT headers
            if ($type === 'header' && strtoupper($comp['format'] ?? 'TEXT') !== 'TEXT') continue;

            $text = $comp['text'] ?? '';
            preg_match_all('/\{\{(\d+)\}\}/', $text, $matches);

            foreach (array_unique($matches[1]) as $pos) {
                $variables[] = ['component' => $type, 'position' => (int) $pos];
            }
        }

        return $variables;
    }

    /**
     * Fetch templates from MSG91 using the get-template-client endpoint.
     * Returns raw array of template rows or null on failure.
     *
     * The endpoint pages its results, and the sync deletes every local template
     * missing from what this returns — so reading only the first page deleted
     * every template past the 25th. Pages are walked until one comes back short
     * (or only repeats names already seen, should page_num ever be ignored), and
     * a page failing part-way returns null rather than a partial list.
     */
    public function fetchTemplates(): ?array
    {
        $url      = "https://control.msg91.com/api/v5/whatsapp/get-template-client/{$this->integratedNumber}";
        $pageSize = 25;
        $all      = [];
        $seen     = [];

        for ($page = 1; $page <= 40; $page++) {
            $rows = $this->fetchTemplatePage($url, $page, $pageSize);
            if ($rows === null) {
                return null;
            }

            $fresh = 0;
            foreach ($rows as $row) {
                $name = is_array($row) ? ($row['name'] ?? $row['template_name'] ?? null) : null;
                if ($name !== null && isset($seen[$name])) {
                    continue;
                }
                if ($name !== null) {
                    $seen[$name] = true;
                    $fresh++;
                }
                $all[] = $row;
            }

            if (count($rows) < $pageSize || $fresh === 0) {
                break;
            }
        }

        return $all;
    }

    private function fetchTemplatePage(string $url, int $page, int $pageSize): ?array
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'authkey'      => $this->authKey,
                    'accept'       => 'application/json',
                    'content-type' => 'text/plain',
                ])
                ->get($url, ['page_num' => $page, 'page_size' => $pageSize, 'pagination' => 'true']);

            Log::info("WhatsappApiService fetchTemplates page={$page} status={$response->status()} body=" . substr($response->body(), 0, 800));

            if ($response->successful()) {
                $body = $response->json();
                $rows = $body['data'] ?? $body['templates'] ?? $body['result'] ?? $body['rows'] ?? $body ?? null;

                return is_array($rows) ? $rows : null;
            }
        } catch (\Exception $e) {
            Log::warning("WhatsappApiService fetchTemplates failed: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Normalize a phone number to international format (91XXXXXXXXXX).
     */
    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        if (str_starts_with($digits, '91') && strlen($digits) === 12) {
            return $digits;
        }

        return $digits;
    }
}
