<?php
// Wires Setu Pro into a SetuCRM v3 checkout (files already copied in). Safe to run twice.
// Usage: php install-setu-pro.php /path/to/setucrm
$root = rtrim($argv[1] ?? getcwd(), '/');

function patch(string $file, string $marker, string $find, string $add, bool $before = false): void {
    $s = file_get_contents($file);
    if (strpos($s, $marker) !== false) { echo "  already: ".basename($file)." ($marker)\n"; return; }
    $pos = strpos($s, $find);
    if ($pos === false) { fwrite(STDERR, "  !! anchor not found in $file: ".substr($find, 0, 80)."\n"); exit(1); }
    $s = $before ? substr_replace($s, $add.$find, $pos, strlen($find)) : substr_replace($s, $find.$add, $pos, strlen($find));
    file_put_contents($file, $s);
    echo "  patched ".basename($file)." ($marker)\n";
}
function replace(string $file, string $marker, string $find, string $with): void {
    $s = file_get_contents($file);
    if (strpos($s, $marker) !== false) { echo "  already: ".basename($file)." ($marker)\n"; return; }
    if (strpos($s, $find) === false) { fwrite(STDERR, "  !! not found in $file: ".substr($find, 0, 80)."\n"); exit(1); }
    file_put_contents($file, str_replace($find, $with, $s));
    echo "  patched ".basename($file)." ($marker)\n";
}

// 1. provider
patch("$root/config/app.php", 'SetuProServiceProvider', "        App\\Social\\SocialServiceProvider::class,\n", "        App\\SetuPro\\SetuProServiceProvider::class,\n");

// 2. assets on every admin page
$head = "$root/resources/views/admin/partials/head.blade.php";
$s = file_get_contents($head);
if (strpos($s, 'setu-pro.css') === false) {
    $s = preg_replace('#(<link rel="stylesheet" href="\{\{ asset\(\'assets/css/setu-v3\.css\'\) \}\}\?v=\d+">)#', "$1\n<link rel=\"stylesheet\" href=\"{{ asset('assets/css/setu-pro.css') }}?v=1\">", $s, 1, $n);
    if (! $n) { fwrite(STDERR, "  !! setu-v3.css link not found\n"); exit(1); }
    file_put_contents($head, $s); echo "  patched head.blade.php (setu-pro.css)\n";
}
patch("$root/resources/views/admin/partials/scripts.blade.php", 'setu-pro.js',
    "<script src=\"{{ asset('assets/js/setu-v3.js') }}?v=",
    "<script src=\"{{ asset('assets/js/setu-pro.js') }}?v=1\" defer></script>\n", true);

// 3. lead timeline: extra card sources (calls) — window.SetuTimelineSources
$lp = "$root/resources/views/admin/pipeline/partials/lead_panel.blade.php";
patch($lp, 'SetuTimelineSources || []).forEach(function(s) { s.load',
    "if (window.LeadMailTimeline) LeadMailTimeline.load(leadId, renderUnifiedTimeline);",
    "\n                    (window.SetuTimelineSources || []).forEach(function(s) { s.load(leadId, renderUnifiedTimeline); });");
patch($lp, 'SetuTimelineSources || []).forEach(function(s) { s.items',
    "if (window.LeadMailTimeline) LeadMailTimeline.items().forEach(function(it) { allItems.push(it); });",
    "\n            (window.SetuTimelineSources || []).forEach(function(s) { s.items().forEach(function(it) { allItems.push(it); }); });");
patch($lp, 'var _proSrc',
    "                if (item.type === 'walite') {",
    "                var _proSrc = (window.SetuTimelineSources || []).find(function(s) { return s.type === item.type; });\n                if (_proSrc) {\n                    list.insertAdjacentHTML('beforeend', _proSrc.render(item.data));\n                    return;\n                }\n", true);
patch($lp, 'window.loadActivityFeed = loadActivityFeed',
    "        var _callOutcomeTypes = @json(\$callOutcomeTypes ?? []);",
    "\n        window.loadActivityFeed = loadActivityFeed;   // Setu Pro refreshes the timeline after an AI action");

// 4. notifications addressed to named people (meta.notify_user_ids) + their own link (meta.url)
$nm = "$root/app/Models/Notification.php";
patch($nm, 'notify_user_ids', "        \$adminId = \$user->admin_id ?? \$user->id;\n        \$query->where('admin_id', \$adminId);\n",
    "\n        // Setu Pro: a notification addressed to named people shows only to them.\n"
   ."        \$query->where(fn (\$q) => \$q->whereNull('meta->notify_user_ids')->orWhereJsonLength('meta->notify_user_ids', 0)->orWhereJsonContains('meta->notify_user_ids', (int) \$user->id));\n");
replace($nm, "orWhereJsonContains('meta->notify_user_ids', (int) \$user->id));\n    }",
    "        return \$query->whereIn('lead_id', Lead::visibleTo(\$user)->select('id'));\n    }",
    "        return \$query->where(fn (\$q) => \$q->whereIn('lead_id', Lead::visibleTo(\$user)->select('id'))\n            ->orWhereJsonContains('meta->notify_user_ids', (int) \$user->id));\n    }");
patch($nm, "meta['url']", "    public function deepLinkUrl(): ?string\n    {\n",
    "        if (! empty(\$this->meta['url'])) {\n            return \$this->meta['url'];\n        }\n");

// 5. board: latest activity first in every stage
replace("$root/app/Http/Controllers/Admin/PipelineController.php", 'COALESCE(last_activity_at',
    "private const BOARD_ORDER = self::PRIORITY_ORDER . ', created_at DESC, id DESC';",
    "private const BOARD_ORDER = 'COALESCE(last_activity_at, created_at) DESC, id DESC';   // Setu Pro: any activity moves a lead to the top");

// 6. Pipeline menu: WhatsApp inbox, Find lead, Insights, Calls under the pipelines
$tail = "                            </ul>\n                        </nav>\n                    </div>\n                    @endcan\n\n                    @include('social.partials.chats-pane')";
replace("$root/resources/views/admin/partials/sidebar.blade.php", "pro.partials.pipeline-menu",
    "                                @endisset\n".$tail,
    "                                @endisset\n                                @include('pro.partials.pipeline-menu')\n".$tail);

// 7. .env keys
$env = "$root/.env";
$e = file_get_contents($env);
if (strpos($e, 'AI_ASSIST_KEY') === false) {
    $e .= "\n# ── Setu AI assistant, insights and call summaries (any OpenAI-compatible provider) ──\n"
        ."# Empty values fall back to the AI_REPLY_* settings above.\nAI_ASSIST_ENDPOINT=\nAI_ASSIST_KEY=\nAI_ASSIST_MODEL=\n"
        ."# Call recordings → text (OpenAI: https://api.openai.com/v1/audio/transcriptions + whisper-1; Groq: https://api.groq.com/openai/v1/audio/transcriptions + whisper-large-v3)\n"
        ."AI_TRANSCRIBE_ENDPOINT=\nAI_TRANSCRIBE_KEY=\nAI_TRANSCRIBE_MODEL=whisper-1\nSETU_STALE_DAYS=3\n";
    file_put_contents($env, $e); echo "  .env: added AI_ASSIST_* / AI_TRANSCRIBE_* keys\n";
}
// 8. Location data (countries / states JSON) may not be installed: the city list must not crash without it
$loc = "$root/app/Http/Controllers/Admin/LocationController.php";
if (file_exists($loc)) {
    patch($loc, 'city list not installed', "        \$filePath    = public_path('assets/json/cities.json');\n",
        "        if (! is_file(\$filePath)) {\n            return [];   // city list not installed: the form keeps the free-text city box\n        }\n");
}

// 10. Users → Roles: permissions for the new modules (App\SetuPro\Services\Perm). The fixed "Admin role" checks
//     in WhatsApp Lite and Lead Mail become permission checks; the company owner always keeps full access.
function edit_all(string $file, string $marker, array $pairs): void {
    if (! file_exists($file)) { echo "  skip (missing): ".basename($file)."\n"; return; }
    $s = file_get_contents($file);
    if (strpos($s, $marker) !== false) { echo "  already: ".basename($file)." ($marker)\n"; return; }
    foreach ($pairs as [$find, $with]) {
        if (strpos($s, $find) === false) { fwrite(STDERR, "  !! not found in $file: ".substr($find, 0, 80)."\n"); exit(1); }
        $s = str_replace($find, $with, $s);
    }
    file_put_contents($file, $s);
    echo "  patched ".basename($file)." ($marker)\n";
}
$wl = "$root/app/WaLite";
edit_all("$wl/Services/Access.php", 'function seesAll', [
    ["    /** Accounts this user can read and reply from. */",
     "    /** A permission from Users → Roles (Setu Pro); without Setu Pro, the old Admin-role rule. */\n"
    ."    public static function allows(string \$perm): bool\n    {\n"
    ."        return class_exists(\\App\\SetuPro\\Services\\Perm::class) ? \\App\\SetuPro\\Services\\Perm::allows(\$perm) : self::isAdmin();\n    }\n\n"
    ."    public static function seesAll(): bool { return self::allows('inbox.view_all'); }\n"
    ."    public static function canManageNumbers(): bool { return self::allows('whatsapp_lite.manage_numbers'); }\n"
    ."    public static function canTemplates(): bool { return self::allows('whatsapp_lite.templates'); }\n"
    ."    public static function canSalesbot(): bool { return self::allows('whatsapp_lite.salesbot'); }\n"
    ."    public static function canBroadcast(): bool { return self::allows('whatsapp_lite.broadcasts'); }\n\n"
    ."    /** Accounts this user can read and reply from. */"],
    ["        if (! self::isAdmin()) {\n            \$q->where('user_id', auth()->id());", "        if (! self::seesAll()) {\n            \$q->where('user_id', auth()->id());"],
    ["(self::isAdmin() || (int) \$account->user_id === (int) auth()->id())", "(self::seesAll() || (int) \$account->user_id === (int) auth()->id())"],
]);
foreach (["$wl/Http/Controllers/AccountController.php" => 'canManageNumbers', "$wl/Http/Controllers/ChatController.php" => 'canManageNumbers',
          "$wl/Automation/Http/BotController.php" => 'canSalesbot', "$wl/Automation/Http/BroadcastController.php" => 'canBroadcast',
          "$wl/Automation/Http/TemplateController.php" => 'canTemplates',
          "$root/resources/views/walite/studio/broadcasts.blade.php" => 'canBroadcast', "$root/resources/views/walite/studio/broadcast-show.blade.php" => 'canBroadcast'] as $f => $m) {
    edit_all($f, "Access::$m()", [['Access::isAdmin()', "Access::$m()"]]);
}
$lm = "$root/app/LeadMail";
edit_all("$lm/Support.php", 'function allows', [[
    "    public static function lead(\$leadId): ?object",
    "    /** A permission from Users → Roles (Setu Pro); without Setu Pro, the old Admin-role rule. */\n"
   ."    public static function allows(string \$perm): bool\n    {\n"
   ."        return class_exists(\\App\\SetuPro\\Services\\Perm::class) ? \\App\\SetuPro\\Services\\Perm::allows(\$perm) : self::isAdmin();\n    }\n\n"
   ."    public static function lead(\$leadId): ?object"]]);
foreach (["$lm/Http/Controllers/AccountController.php" => 'lead_mail.manage_accounts', "$lm/Http/Controllers/GoogleController.php" => 'lead_mail.manage_accounts',
          "$lm/Http/Controllers/ComposeController.php" => 'lead_mail.manage_accounts', "$lm/Http/Controllers/TemplateController.php" => 'lead_mail.templates'] as $f => $p) {
    edit_all($f, "Support::allows('$p')", [['Support::isAdmin()', "Support::allows('$p')"]]);
}
// the page scripts know which buttons to show
patch("$root/resources/views/admin/partials/scripts.blade.php", 'SETU_PERMS',
    "<script src=\"{{ asset('assets/js/setu-pro.js') }}?v=",
    "@auth<script>window.SETU_PERMS = {!! json_encode(\\App\\SetuPro\\Services\\Perm::forJs()) !!};</script>@endauth\n", true);
// fresh installs: the seeder that creates the roles also gives them the new permissions
$seeder = "$root/database/seeders/RolesAndPermissionsSeeder.php";
$s = file_get_contents($seeder);
if (strpos($s, 'Perm::seedDefaults') === false) {
    $pos = strrpos($s, "    }\n}");
    if ($pos === false) { fwrite(STDERR, "  !! end of run() not found in seeder\n"); exit(1); }
    $s = substr_replace($s, "\n        // Setu Pro modules (Chats, WhatsApp Lite, Lead Mail, Integrations, Setu AI, Insights, Telecaller)\n        \\App\\SetuPro\\Services\\Perm::seedDefaults();\n", $pos, 0);
    file_put_contents($seeder, $s); echo "  patched RolesAndPermissionsSeeder.php (Perm::seedDefaults)\n";
}

// 9. cache-busting for setu-pro.css / setu-pro.js
foreach ([$head, "$root/resources/views/admin/partials/scripts.blade.php"] as $f) {
    $s = file_get_contents($f);
    $s2 = preg_replace("/(setu-pro\.(css|js)'\) \}\}\?v=)\d+/", '${1}4', $s);
    if ($s2 !== $s) { file_put_contents($f, $s2); echo "  bumped setu-pro asset version in ".basename($f)."\n"; }
}
echo "done\n";
