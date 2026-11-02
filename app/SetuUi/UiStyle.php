<?php

namespace App\SetuUi;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * Which look a user sees.
 *  - Each user can pick a style and a pipeline board background.
 *  - Users who never picked follow their company owner's choice (the team default).
 *  - The login page (no user yet) uses the last style chosen on this browser.
 */
class UiStyle
{
    public const COOKIE = 'setu_ui_style';

    public const STYLES = [
        'classic' => ['label' => 'Classic', 'desc' => 'The current SetuCRM look: purple, Instrument Sans, roomy spacing.'],
        'kommo' => ['label' => 'Kommo-style', 'desc' => 'Navy sidebar with labels, blue accents, PT Sans, coloured stages, compact cards.'],
        'compact' => ['label' => 'Compact', 'desc' => 'Classic colours with smaller text and tighter spacing — more leads on screen.'],
    ];

    public const BOARDS = [
        'plain' => 'Plain',
        'navy' => 'Night navy',
        'ocean' => 'Ocean blue',
        'field' => 'Green field',
        'sunset' => 'Sunset',
    ];

    protected static ?array $cache = null;

    protected static function resolve(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $style = $board = null;
        $user = auth()->user();
        if ($user) {
            $style = $user->ui_style ?? null;
            $board = $user->ui_board ?? null;
            $ownerId = (int) ($user->admin_id ?? $user->id);
            if ((! $style || ! $board) && $ownerId !== (int) $user->id) {
                $owner = DB::table('users')->where('id', $ownerId)->first(['ui_style', 'ui_board']);
                $style = $style ?: ($owner->ui_style ?? null);
                $board = $board ?: ($owner->ui_board ?? null);
            }
        }
        $style = $style ?: request()->cookie(self::COOKIE);

        return self::$cache = [
            'style' => isset(self::STYLES[$style]) ? $style : 'classic',
            'board' => isset(self::BOARDS[$board]) ? $board : 'plain',
        ];
    }

    public static function style(): string
    {
        return self::resolve()['style'];
    }

    public static function board(): string
    {
        return self::resolve()['board'];
    }

    /** Attributes for the <html> tag. */
    public static function htmlAttributes(): string
    {
        return 'data-ui-style="'.e(self::style()).'" data-ui-board="'.e(self::board()).'"';
    }

    public static function isOwner($user = null): bool
    {
        $user = $user ?: auth()->user();

        return $user && (int) $user->id === (int) ($user->admin_id ?? $user->id);
    }

    public static function remember(string $style): void
    {
        Cookie::queue(self::COOKIE, $style, 60 * 24 * 365);
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
