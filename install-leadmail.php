<?php
// Wires "Email + WhatsApp from the lead Timeline" into a SetuCRM checkout. Safe to run twice.
// Usage: php install-leadmail.php /path/to/setucrm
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

patch("$root/config/app.php", 'LeadMailServiceProvider',
    "        App\\Providers\\RouteServiceProvider::class,\n", "        App\\LeadMail\\LeadMailServiceProvider::class,\n");

patch("$root/resources/views/admin/pipeline/index.blade.php", "leadmail.partials.lead-panel",
    "        @include('walite.partials.lead-panel')\n", "        @include('leadmail.partials.lead-panel')\n");

$lp = "$root/resources/views/admin/pipeline/partials/lead_panel.blade.php";
// 1) WhatsApp + Email in the Note / Reminder / Report switch
patch($lp, 'data-type="email"',
    "                            <div class=\"note-type-option\" data-type=\"report\">Report <span\n                                    class=\"note-type-check\"></span></div>\n",
    "                            <div class=\"note-type-sep\"></div>\n"
   ."                            <div class=\"note-type-option\" data-type=\"whatsapp\"><i class=\"fab fa-whatsapp\" style=\"color:#25d366\"></i>WhatsApp <span\n                                    class=\"note-type-check\"></span></div>\n"
   ."                            <div class=\"note-type-option\" data-type=\"email\"><i class=\"fi fi-rr-envelope\"></i>Email <span\n                                    class=\"note-type-check\"></span></div>\n");
// 2) Email cards in the Timeline
patch($lp, 'LeadMailTimeline.load',
    "                    if (window.WaLiteTimeline) WaLiteTimeline.load(leadId, renderUnifiedTimeline);\n",
    "                    if (window.LeadMailTimeline) LeadMailTimeline.load(leadId, renderUnifiedTimeline);\n");
patch($lp, 'LeadMailTimeline.items',
    "            if (window.WaLiteTimeline) WaLiteTimeline.items().forEach(function(it) { allItems.push(it); });\n",
    "            if (window.LeadMailTimeline) LeadMailTimeline.items().forEach(function(it) { allItems.push(it); });\n");
patch($lp, 'LeadMailTimeline.render',
    "                if (item.type === 'walite') {\n",
    "                if (item.type === 'email') {\n                    list.insertAdjacentHTML('beforeend', LeadMailTimeline.render(item.data));\n                    return;\n                }\n", true);

// 3) Settings sidebar: Email Accounts + Email Templates
$sb = "$root/resources/views/admin/partials/sidebar.blade.php";
$s = file_get_contents($sb);
if (strpos($s, "routeIs('leadmail.*')") === false) {
    $s = str_replace("|| request()->routeIs('admin.reply-automations.*') ?", "|| request()->routeIs('admin.reply-automations.*') || request()->routeIs('leadmail.*') ?", $s, $n);
    file_put_contents($sb, $s);
    echo "  patched sidebar.blade.php (settings active state x$n)\n";
}
patch($sb, "leadmail.accounts.index",
    "                                            <span class=\"menu-label\">WhatsApp Accounts</span>\n                                        </a>\n                                    </li>\n",
    "                                    <li class=\"menu-item\">\n"
   ."                                        <a class=\"menu-link {{ request()->routeIs('leadmail.accounts.*') ? 'active' : '' }}\" href=\"{{ route('leadmail.accounts.index') }}\">\n"
   ."                                            <i class=\"fi fi-rr-envelope\"></i>\n"
   ."                                            <span class=\"menu-label\">Email Accounts</span>\n"
   ."                                        </a>\n"
   ."                                    </li>\n"
   ."                                    <li class=\"menu-item\">\n"
   ."                                        <a class=\"menu-link {{ request()->routeIs('leadmail.templates.*') ? 'active' : '' }}\" href=\"{{ route('leadmail.templates.index') }}\">\n"
   ."                                            <i class=\"fi fi-rr-document\"></i>\n"
   ."                                            <span class=\"menu-label\">Email Templates</span>\n"
   ."                                        </a>\n"
   ."                                    </li>\n");
echo "done\n";
