<?php

namespace App\SetuUi;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Customize menu: which sections show in the left rail, in what order, and which items are hidden.
 * A company default (set by the owner / admins) and each person's own layout on top of it.
 * Stored in setu_settings: menu.company and menu.user.{id} (JSON).
 */
class Menu
{
    public const SECTIONS = ['home', 'pipeline', 'contacts', 'whatsapp', 'chats', 'automation', 'settings'];

    private static function read(int $adminId, string $key): ?array
    {
        try {
            $v = DB::table('setu_settings')->where('admin_id', $adminId)->where('key', $key)->value('value');
        } catch (\Throwable $e) {
            return null;
        }
        $d = $v ? json_decode($v, true) : null;

        return is_array($d) ? $d : null;
    }

    public static function canSetCompany($user): bool
    {
        if (! $user) {
            return false;
        }
        if ((int) $user->id === (int) ($user->admin_id ?? $user->id)) {
            return true;
        }
        try {
            return method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Admin', 'Super Admin']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The layout to draw for this person, plus what the editor needs. */
    public static function layoutFor($user): ?array
    {
        if (! $user) {
            return null;
        }
        $adminId = (int) ($user->admin_id ?? $user->id);
        $company = self::read($adminId, 'menu.company');
        $mine = self::read($adminId, 'menu.user.'.$user->id);
        $use = $mine ?: $company ?: [];

        $pins = array_values(array_filter($use['pins'] ?? [], 'is_string'));

        return [
            'order' => array_values(array_filter($use['order'] ?? self::SECTIONS, fn ($k) => in_array($k, self::SECTIONS, true) || (is_string($k) && in_array(substr($k, 4), $pins, true)))),
            'pins' => $pins,
            'moves' => (object) array_filter((array) ($use['moves'] ?? []), fn ($v) => in_array($v, self::SECTIONS, true)),
            'hidden_secs' => array_values(array_intersect($use['hidden_secs'] ?? [], self::SECTIONS)),
            'hidden_items' => array_values(array_filter($use['hidden_items'] ?? [], 'is_string')),
            'source' => $mine ? 'me' : ($company ? 'company' : 'default'),
            'can_company' => self::canSetCompany($user),
            'save_url' => route('setu-ui.menu.save'),
        ];
    }

    public static function clean(array $in): array
    {
        $isItem = fn ($k) => is_string($k) && preg_match('/^[a-z]+\.[a-z0-9]+$/', $k);
        $pins = array_values(array_unique(array_filter((array) ($in['pins'] ?? []), $isItem)));
        $pins = array_slice($pins, 0, 12);
        $order = [];
        foreach ((array) ($in['order'] ?? []) as $k) {
            if (in_array($k, self::SECTIONS, true) || (is_string($k) && str_starts_with($k, 'pin:') && in_array(substr($k, 4), $pins, true))) {
                $order[] = $k;
            }
        }
        foreach (self::SECTIONS as $s) {
            if (! in_array($s, $order, true)) {
                $order[] = $s;
            }
        }
        foreach ($pins as $k) {
            if (! in_array('pin:'.$k, $order, true)) {
                $order[] = 'pin:'.$k;
            }
        }
        $moves = [];
        foreach ((array) ($in['moves'] ?? []) as $k => $sec) {
            if ($isItem($k) && in_array($sec, self::SECTIONS, true) && count($moves) < 100) {
                $moves[$k] = $sec;
            }
        }
        $items = array_values(array_unique(array_filter((array) ($in['hidden_items'] ?? []), $isItem)));

        return [
            'order' => array_values(array_unique($order)),
            'hidden_secs' => array_values(array_diff(array_intersect((array) ($in['hidden_secs'] ?? []), self::SECTIONS), ['settings'])),
            'hidden_items' => array_slice($items, 0, 300),
            'pins' => $pins,
            'moves' => (object) $moves,
        ];
    }

    /** Minimized pipeline stages of a person: [pipeline id => [stage ids]] */
    public static function boardFor($user): array
    {
        if (! $user) {
            return [];
        }

        return self::read((int) ($user->admin_id ?? $user->id), 'board.collapsed.'.$user->id) ?: [];
    }

    /** Board toolbar of a person: {min: bool, dock: [control keys moved to the top bar]} */
    public static function toolbarFor($user): array
    {
        if (! $user) {
            return [];
        }

        return self::read((int) ($user->admin_id ?? $user->id), 'board.toolbar.'.$user->id) ?: ['min' => false, 'dock' => []];
    }

    public static function saveToolbar(Request $request)
    {
        $user = $request->user();
        $keys = ['pipe', 'view', 'export', 'filter', 'more', 'counter', 'automate', 'newlead', 'stages'];
        $val = ['min' => $request->boolean('min'), 'dock' => array_values(array_unique(array_intersect((array) $request->input('dock', []), $keys)))];
        DB::table('setu_settings')->updateOrInsert(['admin_id' => (int) ($user->admin_id ?? $user->id), 'key' => 'board.toolbar.'.$user->id],
            ['value' => json_encode($val), 'updated_by' => $user->id, 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public static function saveBoard(Request $request)
    {
        $user = $request->user();
        $adminId = (int) ($user->admin_id ?? $user->id);
        $pid = (int) $request->input('pipeline_id');
        abort_unless($pid && DB::table('pipelines')->where('id', $pid)->where('admin_id', $adminId)->exists(), 404);
        $stages = array_values(array_unique(array_map('intval', array_slice((array) $request->input('stages', []), 0, 200))));
        $stages = $stages ? DB::table('pipleline_stages')->where('pipeline_id', $pid)->whereIn('id', $stages)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $all = self::boardFor($user);
        if ($stages) {
            $all[(string) $pid] = $stages;
        } else {
            unset($all[(string) $pid]);
        }
        DB::table('setu_settings')->updateOrInsert(['admin_id' => $adminId, 'key' => 'board.collapsed.'.$user->id],
            ['value' => json_encode((object) $all), 'updated_by' => $user->id, 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public static function save(Request $request)
    {
        $user = $request->user();
        $adminId = (int) ($user->admin_id ?? $user->id);
        $scope = $request->input('scope') === 'company' ? 'company' : 'me';
        abort_if($scope === 'company' && ! self::canSetCompany($user), 403, 'Only the company owner or an admin can set the menu for everyone.');
        $key = $scope === 'company' ? 'menu.company' : 'menu.user.'.$user->id;
        if ($request->boolean('reset')) {
            DB::table('setu_settings')->where('admin_id', $adminId)->where('key', $key)->delete();
            if ($scope === 'company' && $request->boolean('everyone')) {
                DB::table('setu_settings')->where('admin_id', $adminId)->where('key', 'like', 'menu.user.%')->delete();
            }

            return response()->json(['ok' => true, 'message' => $scope === 'company' ? 'Company menu back to the standard one.' : 'Your menu now follows the company menu.']);
        }
        $layout = self::clean((array) $request->input('layout', []));
        DB::table('setu_settings')->updateOrInsert(['admin_id' => $adminId, 'key' => $key],
            ['value' => json_encode($layout), 'updated_by' => $user->id, 'updated_at' => now(), 'created_at' => now()]);
        if ($scope === 'company' && $request->boolean('everyone')) {
            DB::table('setu_settings')->where('admin_id', $adminId)->where('key', 'like', 'menu.user.%')->delete();   // everyone gets the new company menu
        }
        return response()->json(['ok' => true, 'message' => $scope === 'company' ? 'Menu saved for the company.' : 'Your menu is saved.']);
    }
}
