<?php
// Wires the social channels module (Instagram, Facebook, LinkedIn, IndiaMART + Chats menu) into SetuCRM. Safe to run twice.
// Usage: php install-social.php /path/to/setucrm
$root = rtrim($argv[1] ?? getcwd(), '/');
$changed = function (string $file, string $s, string $what) { file_put_contents($file, $s); echo "  patched ".basename($file)." ($what)\n"; };

// 1. provider
$app = "$root/config/app.php";
$s = file_get_contents($app);
if (strpos($s, 'SocialServiceProvider') === false) {
    $anchor = "        App\\SetuUi\\SetuUiServiceProvider::class,\n";
    if (strpos($s, $anchor) === false) { $anchor = "        App\\Providers\\RouteServiceProvider::class,\n"; }
    $changed($app, str_replace($anchor, $anchor."        App\\Social\\SocialServiceProvider::class,\n", $s), 'provider');
}

// 2. sidebar: WhatsApp Lite leaves the Dashboard menu; a "Chats" rail item + menu panel arrive
$sb = "$root/resources/views/admin/partials/sidebar.blade.php";
$s = file_get_contents($sb);
if (strpos($s, 'social.partials.chats-rail') === false) {
    $s = str_replace(" || request()->routeIs('walite.*')", '', $s);
    $s = preg_replace("/\n[ \t]*@include\('walite\.partials\.nav'\)[ \t]*/", '', $s);

    // rail: right after the Pipeline item (Kommo puts Chats after Leads), outside its permission block
    $pos = strpos($s, 'href="#pagesTab"');
    if ($pos === false) { fwrite(STDERR, "  !! Pipeline rail item not found\n"); exit(1); }
    $end = strpos($s, '</li>', $pos) + 5;
    $rest = substr($s, $end);
    if (preg_match('/^\s*@endcan(any)?/', $rest, $m)) { $end += strlen($m[0]); }
    $s = substr($s, 0, $end)."\n                @include('social.partials.chats-rail')".substr($s, $end);

    // panel: before the Follow Up panel
    $anchor = "<div class=\"tab-pane fade {{ request()->routeIs('admin.followup.*') ? 'show active' : '' }}\" id=\"followupTab\"";
    if (strpos($s, $anchor) === false) { fwrite(STDERR, "  !! Follow Up panel not found\n"); exit(1); }
    $s = str_replace($anchor, "@include('social.partials.chats-pane')\n\n                    ".$anchor, $s);
    $changed($sb, $s, 'Chats menu');
}

// 3. .env keys (empty until the Meta / LinkedIn apps exist)
$env = "$root/.env";
$s = file_get_contents($env);
$add = '';
foreach (['META_APP_ID' => '', 'META_APP_SECRET' => '', 'META_WEBHOOK_VERIFY_TOKEN' => bin2hex(random_bytes(12)), 'LINKEDIN_CLIENT_ID' => '', 'LINKEDIN_CLIENT_SECRET' => ''] as $k => $v) {
    if (! preg_match('/^'.$k.'=/m', $s)) { $add .= "$k=$v\n"; }
}
if ($add !== '') { file_put_contents($env, rtrim($s)."\n\n# Social channels (Instagram, Facebook, LinkedIn)\n".$add); echo "  added social keys to .env\n"; }
echo "done\n";
