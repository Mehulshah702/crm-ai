<?php
// Wires the UI style system into a SetuCRM checkout. Safe to run twice.
// Usage: php install-setu-ui.php /path/to/setucrm
$root = rtrim($argv[1] ?? getcwd(), '/');

function patch(string $file, string $marker, string $find, string $add, bool $before = false): void {
    $s = file_get_contents($file);
    if (strpos($s, $marker) !== false) { echo "  already: ".basename($file)." ($marker)\n"; return; }
    $pos = strpos($s, $find);
    if ($pos === false) { fwrite(STDERR, "  !! anchor not found in $file: ".substr($find, 0, 70)."\n"); exit(1); }
    $s = $before ? substr_replace($s, $add.$find, $pos, strlen($find)) : substr_replace($s, $find.$add, $pos, strlen($find));
    file_put_contents($file, $s);
    echo "  patched ".basename($file)." ($marker)\n";
}

// 1. provider
patch("$root/config/app.php", 'SetuUiServiceProvider',
    "        App\\Providers\\RouteServiceProvider::class,\n", "        App\\SetuUi\\SetuUiServiceProvider::class,\n");

// 2. <html> attributes on every layout that has its own <html>
$attr = '{!! \App\SetuUi\UiStyle::htmlAttributes() !!}';
foreach (['admin/layouts/admin.blade.php', 'auth/login.blade.php'] as $v) {
    $f = "$root/resources/views/$v";
    if (! file_exists($f)) continue;
    $s = file_get_contents($f);
    if (strpos($s, 'UiStyle::htmlAttributes') === false) {
        $s = preg_replace('/<html lang="en">/', '<html lang="en" '.$attr.'>', $s, 1, $n);
        if ($n) { file_put_contents($f, $s); echo "  patched $v (html attributes)\n"; } else { fwrite(STDERR, "  !! no <html lang=\"en\"> in $v\n"); }
    }
}

// 3. font + stylesheet + totals URL (admin head and login page)
$links = "\n<link href=\"https://fonts.googleapis.com/css2?family=PT+Sans:ital,wght@0,400;0,700;1,400&display=swap\" rel=\"stylesheet\">\n"
       ."<link rel=\"stylesheet\" href=\"{{ asset('assets/css/setu-ui.css') }}?v=2\">\n";
patch("$root/resources/views/admin/partials/head.blade.php", 'setu-ui.css',
    "<link rel=\"stylesheet\" href=\"{{ asset('assets/css/styles.css') }}\">", $links);
$login = "$root/resources/views/auth/login.blade.php";
$s = file_get_contents($login);
if (strpos($s, 'setu-ui.css') === false) {
    $s = str_replace('</head>', trim($links)."\n</head>", $s);
    file_put_contents($login, $s); echo "  patched login.blade.php (styles)\n";
}

// 4. script + picker modal + menu item
patch("$root/resources/views/admin/partials/scripts.blade.php", 'setu-ui.js',
    "<script src=\"{{ asset('assets/js/main.js') }}\"></script>",
    "\n<script>window.SETU_UI_TOTALS_URL = @json(route('setu-ui.stage-totals'));</script>\n<script src=\"{{ asset('assets/js/setu-ui.js') }}?v=1\"></script>");
foreach (['admin/layouts/admin.blade.php'] as $v) {   // super admin has its own head/scripts: not styled
    $f = "$root/resources/views/$v";
    if (file_exists($f) && strpos(file_get_contents($f), "@include('admin.partials.scripts')") !== false) {
        patch($f, "setu-ui.switcher", "@include('admin.partials.scripts')", "@auth @include('setu-ui.switcher') @endauth\n  ", true);
    }
}
patch("$root/resources/views/admin/partials/header.blade.php", 'setuUiModal',
    "                <a class=\"dropdown-item d-flex align-items-center gap-2\" href=\"{{ route('admin.profile.index') }}\">",
    "                <a class=\"dropdown-item d-flex align-items-center gap-2\" href=\"#\" data-bs-toggle=\"modal\" data-bs-target=\"#setuUiModal\">\n"
   ."                  <i class=\"fi fi-rr-palette scale-1x\"></i> UI Style\n"
   ."                </a>\n              </li>\n              <li>\n", true);

// 5. hard-coded purple in CSS contexts -> theme variable (quoted JS colours are left alone)
$changed = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/resources/views/admin", FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (! str_ends_with($file->getFilename(), '.blade.php')) continue;
    $s = file_get_contents($file->getPathname());
    $n1 = $n2 = 0;
    $s2 = preg_replace('/(?<![\'"#\w])#5955d1\b/i', 'var(--bs-primary)', $s, -1, $n1);
    $s2 = preg_replace('/(?<![\'"])rgba\(\s*89\s*,\s*85\s*,\s*209\s*,/i', 'rgba(var(--bs-primary-rgb),', $s2, -1, $n2);
    if ($n1 + $n2) { file_put_contents($file->getPathname(), $s2); $changed += $n1 + $n2; }
}

// 6. Leads export: .xlsx endpoint for the page script, and SetuCRM's own (CSV) export button now writes .xlsx
patch("$root/resources/views/admin/partials/scripts.blade.php", 'SETU_UI_EXPORT_URL',
    "<script>window.SETU_UI_TOTALS_URL = @json(route('setu-ui.stage-totals'));</script>",
    "\n<script>window.SETU_UI_EXPORT_URL = @json(route('setu-ui.leads.export'));</script>");
$pi = "$root/resources/views/admin/pipeline/index.blade.php";
$s = file_get_contents($pi);
if (strpos($s, "route('setu-ui.leads.export')") === false) {
    $s = str_replace("action: '{{ route('admin.pipelines.export') }}'", "action: '{{ route('setu-ui.leads.export') }}'", $s, $n);
    file_put_contents($pi, $s); echo "  patched index.blade.php (export -> xlsx x$n)\n";
}
// 7. Pipeline tools: advanced search, card fields, instant tags, stage bar
$pc = "$root/app/Http/Controllers/Admin/PipelineController.php";
patch($pc, 'LeadSearch::apply',
    "        \$this->applyContactFilters(\$query, \$request);\n",
    "        \\App\\SetuUi\\Search\\LeadSearch::apply(\$query, \$request);\n");
patch($pc, "'setuReminders'",
    "            'tags',\n        ];",
    "            'setuReminders',\n            'setuOpenFollowups',\n", true);
$pi = "$root/resources/views/admin/pipeline/index.blade.php";
$s = file_get_contents($pi);
if (strpos($s, 'window.SetuSearch') === false) {
    $old = "return $.extend({ q: ($('#pipelineSearchInput').val() || '').trim() }, appliedFilters);";
    if (strpos($s, $old) === false) { fwrite(STDERR, "  !! leadQueryParams anchor not found\n"); exit(1); }
    $s = str_replace($old, "return $.extend({ q: ($('#pipelineSearchInput').val() || '').trim() }, appliedFilters, window.SetuSearch ? window.SetuSearch.params() : {});", $s);
    file_put_contents($pi, $s); echo "  patched index.blade.php (search params)\n";
}
patch($pi, 'window.plRunSearch',
    "            /* ── Kanban columns",
    "            window.plRunSearch = runSearch;            // advanced search (setu-pipeline.js)\n            window.plLeadQueryParams = leadQueryParams;\n\n", true);
patch($pi, "setu-ui.pipeline-search",
    "{{-- ======== KANBAN VIEW ======== --}}",
    "@include('setu-ui.pipeline-search')\n\n        ", true);
patch("$root/resources/views/admin/partials/scripts.blade.php", 'setu-pipeline.js',
    "<script>window.SETU_UI_EXPORT_URL = @json(route('setu-ui.leads.export'));</script>",
    "\n<script>window.SETU_UI_BASE = @json(rtrim(url('/'), '/'));</script>\n<script src=\"{{ asset('assets/js/setu-pipeline.js') }}?v=6\" defer></script>");

$head = "$root/resources/views/admin/partials/head.blade.php";
$s = file_get_contents($head);
if (strpos($s, 'setu-pipeline.css') === false) {
    $s = preg_replace('#(<link rel="stylesheet" href="\{\{ asset\(\'assets/css/setu-ui\.css\'\) \}\}\?v=\d+">)#', "$1\n<link rel=\"stylesheet\" href=\"{{ asset('assets/css/setu-pipeline.css') }}?v=6\">", $s, 1, $n);
    if ($n) { file_put_contents($head, $s); echo "  patched head.blade.php (setu-pipeline.css)\n"; } else { fwrite(STDERR, "  !! setu-ui.css link not found in head\n"); exit(1); }
}

// 8. Browser toolbar colour: Safari/Chrome tint their toolbar from theme-color. Navy (the rail colour)
//    keeps the white app header from blending into a light browser toolbar.
$s = file_get_contents($head);
$s2 = str_replace('<meta name="theme-color" content="#5955D1">', '<meta name="theme-color" content="#0F2A43">', $s);
if ($s2 !== $s) { file_put_contents($head, $s2); echo "  patched head.blade.php (theme-color)\n"; }

// 9. v3: Kommo-exact layer — PT Sans Caption, setu-kommo.css / setu-kommo.js
$s = file_get_contents($head);
if (strpos($s, 'PT+Sans+Caption') === false) {
    $s = str_replace('family=PT+Sans:ital,wght@0,400;0,700;1,400&display=swap', 'family=PT+Sans:ital,wght@0,400;0,700;1,400&family=PT+Sans+Caption:wght@400;700&display=swap', $s);
}
if (strpos($s, 'setu-kommo.css') === false) {
    $s = preg_replace('#(<link rel="stylesheet" href="\{\{ asset\(\'assets/css/setu-pipeline\.css\'\) \}\}\?v=\d+">)#', "$1\n<link rel=\"stylesheet\" href=\"{{ asset('assets/css/setu-kommo.css') }}?v=1\">", $s, 1);
}
file_put_contents($head, $s);
patch("$root/resources/views/admin/partials/scripts.blade.php", 'setu-kommo.js',
    "<script src=\"{{ asset('assets/js/setu-pipeline.js') }}?v=",
    "<script src=\"{{ asset('assets/js/setu-kommo.js') }}?v=1\" defer></script>\n", true);

// 10. v3 app frame on every page: floating header, zoom + full screen, stage colours, full-screen windows, no scrollbars
$s = file_get_contents($head);
if (strpos($s, 'setu-v3.css') === false) {
    $s = preg_replace('#(<link rel="stylesheet" href="\{\{ asset\(\'assets/css/setu-kommo\.css\'\) \}\}\?v=\d+">)#', "$1\n<link rel=\"stylesheet\" href=\"{{ asset('assets/css/setu-v3.css') }}?v=1\">", $s, 1, $n);
    if ($n) { file_put_contents($head, $s); echo "  patched head.blade.php (setu-v3.css)\n"; } else { fwrite(STDERR, "  !! setu-kommo.css link not found in head\n"); exit(1); }
}
patch("$root/resources/views/admin/partials/scripts.blade.php", 'setu-v3.js',
    "<script src=\"{{ asset('assets/js/setu-kommo.js') }}?v=",
    "<script src=\"{{ asset('assets/js/setu-v3.js') }}?v=1\" defer></script>\n", true);

// cache-busting for the stylesheet/script
foreach (["$root/resources/views/admin/partials/head.blade.php", "$root/resources/views/auth/login.blade.php", "$root/resources/views/admin/partials/scripts.blade.php"] as $f) {
    $s = file_get_contents($f);
    $s2 = preg_replace("/(setu-(ui|pipeline|kommo|v3)\.(css|js)'\) \}\}\?v=)\d+/", '${1}16', $s);
    if ($s2 !== $s) { file_put_contents($f, $s2); echo "  bumped asset version in ".basename($f)."\n"; }
}
echo "  purple -> var(--bs-primary): $changed replacements\n";
echo "done\n";
