<?php

namespace App\WaLite\Services;

/**
 * Files WhatsApp delivers (photos, voice notes, documents) stay on the gateway, in DATA_DIR/media, and are not
 * copied into the CRM. walite_messages.media_path then holds a reference instead of a path on the CRM disk:
 *
 *     gateway:/media/<session key>/<file>
 *
 * The CRM streams the file from the gateway when someone opens it (ChatController::media). Any media_path
 * without this prefix is a file on the CRM disk: messages stored before this change, files we sent from the
 * CRM, and Salesbot / broadcast attachments.
 */
final class GatewayMedia
{
    public const PREFIX = 'gateway:';

    /** The only path shape the gateway serves (see GET /media/:id/:file in wa-gateway/src/index.js). */
    private const PATH_PATTERN = '#^/media/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}$#';

    public static function validPath(string $gatewayPath): bool
    {
        return (bool) preg_match(self::PATH_PATTERN, $gatewayPath);
    }

    /** media_path value for a file the gateway holds, or null when the path is not one the gateway serves. */
    public static function ref(string $gatewayPath): ?string
    {
        return self::validPath($gatewayPath) ? self::PREFIX.$gatewayPath : null;
    }

    public static function isRef(?string $mediaPath): bool
    {
        return $mediaPath !== null && str_starts_with($mediaPath, self::PREFIX);
    }

    /** "/media/<session>/<file>" out of a reference. */
    public static function gatewayPath(string $ref): string
    {
        return substr($ref, strlen(self::PREFIX));
    }
}
