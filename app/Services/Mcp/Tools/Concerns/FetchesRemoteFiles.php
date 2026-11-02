<?php

namespace App\Services\Mcp\Tools\Concerns;

use App\Exceptions\McpToolException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\MimeTypes;

/**
 * An MCP caller cannot attach a file, but it can point at one. These helpers
 * download a public link and hand it to the web controller as an ordinary
 * uploaded file, so the website's own validation, resizing and storage apply
 * exactly as they do to a browser upload.
 *
 * Only public http(s) addresses are fetched — a link to localhost or a
 * private network is refused, on redirects too — and the download stops at
 * the size the target field allows.
 */
trait FetchesRemoteFiles
{
    protected function fetchAsUpload(mixed $url, string $field, int $maxKb, ?string $name = null): UploadedFile
    {
        $url   = trim((string) $url);
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            throw new McpToolException("{$field} must be a public http(s) link to the file.");
        }
        $this->assertPublicHost($parts['host'], $field);

        try {
            $response = Http::timeout(30)->withOptions([
                'stream'          => true,
                'allow_redirects' => [
                    'max'         => 3,
                    'on_redirect' => fn ($request, $response, $uri) => $this->assertPublicHost($uri->getHost(), $field),
                ],
            ])->get($url);
        } catch (\Throwable $e) {
            $cause = $e instanceof McpToolException ? $e : ($e->getPrevious() instanceof McpToolException ? $e->getPrevious() : null);
            throw $cause ?? new McpToolException("{$field} could not be downloaded: {$e->getMessage()}");
        }

        if (!$response->successful()) {
            throw new McpToolException("{$field} could not be downloaded: the link answered HTTP {$response->status()}.");
        }

        // Read at most one byte past the limit, so an oversized file is caught
        // without pulling all of it.
        $limit  = $maxKb * 1024;
        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (!$stream->eof() && strlen($body) <= $limit) {
            $body .= $stream->read(65536);
        }

        if ($body === '') {
            throw new McpToolException("{$field} points at an empty file.");
        }
        if (strlen($body) > $limit) {
            $mb = round($maxKb / 1024, 1);
            throw new McpToolException("{$field} is larger than the {$mb} MB this field allows.");
        }

        $mime = trim(explode(';', (string) $response->header('Content-Type'))[0]) ?: null;
        $path = tempnam(sys_get_temp_dir(), 'mcp_upload_');
        file_put_contents($path, $body);

        return new UploadedFile($path, $this->uploadName($name, $parts['path'] ?? '', $mime), $mime, null, true);
    }

    /** Remove a downloaded file the controller did not move into place (a validation failure, say). */
    protected function discardUploads(UploadedFile ...$files): void
    {
        foreach ($files as $file) {
            if (is_file($file->getPathname())) {
                @unlink($file->getPathname());
            }
        }
    }

    private function assertPublicHost(string $host, string $field): void
    {
        $host = strtolower(trim($host, '[]'));
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            $ips[] = '127.0.0.1';
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new McpToolException("{$field} must link to a public address, not a private or local one.");
            }
        }
    }

    /** The name the file is stored under: the one given, else the link's file name, with an extension. */
    private function uploadName(?string $given, string $path, ?string $mime): string
    {
        $name = trim((string) $given) ?: rawurldecode(basename($path));
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: '';
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file';
        }

        if (!pathinfo($name, PATHINFO_EXTENSION) && $mime) {
            $ext  = MimeTypes::getDefault()->getExtensions($mime)[0] ?? null;
            $name .= $ext ? ".{$ext}" : '';
        }

        return mb_substr($name, 0, 200);
    }
}
