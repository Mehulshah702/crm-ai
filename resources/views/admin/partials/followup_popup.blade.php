{{-- Follow-up Popup Panel (Theme UI / CRM style) --}}
<style>
    :root {
        --fup-primary: var(--bs-primary);
        --fup-primary-soft: rgba(var(--bs-primary-rgb), 0.1);
        --fup-primary-soft-2: rgba(var(--bs-primary-rgb), 0.06);
        --fup-bg: #ffffff;
        --fup-surface: #f7f8fc;
        --fup-border: #eceef5;
        --fup-text: #1f2337;
        --fup-muted: #8a8fa3;
        --fup-shadow: 0 10px 40px rgba(23, 26, 60, 0.12);
        --fup-shadow-sm: 0 2px 10px rgba(23, 26, 60, 0.06);
    }

    [data-bs-theme="dark"] .fup-panel {
        --fup-bg: #1e2033;
        --fup-surface: #262942;
        --fup-border: #30334d;
        --fup-text: #eef0fb;
        --fup-muted: #9ea3bd;
    }

    /* Floating trigger button */
    .fup-fab {
        position: fixed;
        right: 24px;
        bottom: 24px;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: var(--fup-primary);
        color: #fff;
        border: none;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 10px 25px rgba(var(--bs-primary-rgb), 0.45);
        cursor: pointer;
        z-index: 1080;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .fup-fab:hover { transform: translateY(-2px) scale(1.04); box-shadow: 0 14px 30px rgba(var(--bs-primary-rgb), 0.55); }
    .fup-fab i { font-size: 22px; line-height: 1; }

    .fup-fab-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        min-width: 20px;
        height: 20px;
        padding: 0 6px;
        border-radius: 10px;
        background: #f34e4e;
        color: #fff;
        font-size: 11px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid #fff;
        box-shadow: 0 2px 6px rgba(243, 78, 78, 0.4);
    }

    /* Panel */
    .fup-panel {
        position: fixed;
        right: 24px;
        bottom: 94px;
        width: 360px;
        max-width: calc(100vw - 32px);
        max-height: calc(100vh - 130px);
        background: var(--fup-bg);
        border: 1px solid var(--fup-border);
        border-radius: 14px;
        box-shadow: var(--fup-shadow);
        z-index: 1079;
        display: none;
        flex-direction: column;
        overflow: hidden;
        transform: translateX(30px);
        opacity: 0;
        transition: transform 0.28s ease, opacity 0.28s ease;
        font-family: 'Instrument Sans', sans-serif;
    }
    .fup-panel.is-open {
        display: flex;
        transform: translateX(0);
        opacity: 1;
    }

    /* Sticky header */
    .fup-header {
        position: sticky;
        top: 0;
        z-index: 2;
        background: var(--fup-bg);
        padding: 16px 18px 12px;
        border-bottom: 1px solid var(--fup-border);
    }
    .fup-header-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .fup-title {
        font-size: 15px;
        font-weight: 700;
        color: var(--fup-text);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .fup-title .fup-title-count {
        font-size: 11px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 10px;
        background: var(--fup-primary-soft);
        color: var(--fup-primary);
    }
    .fup-close {
        border: none;
        background: transparent;
        color: var(--fup-muted);
        width: 28px;
        height: 28px;
        border-radius: 8px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 0.15s ease, color 0.15s ease;
    }
    .fup-close:hover { background: var(--fup-surface); color: var(--fup-text); }

    .fup-search {
        position: relative;
    }
    .fup-search i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--fup-muted);
        font-size: 13px;
    }
    .fup-search input {
        width: 100%;
        padding: 9px 12px 9px 34px;
        border-radius: 10px;
        border: 1px solid var(--fup-border);
        background: var(--fup-surface);
        font-size: 13px;
        color: var(--fup-text);
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .fup-search input:focus {
        border-color: var(--fup-primary);
        box-shadow: 0 0 0 3px var(--fup-primary-soft);
        background: var(--fup-bg);
    }

    /* Scrollable list */
    .fup-body {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 6px 8px 10px;
        scrollbar-width: thin;
        scrollbar-color: var(--fup-border) transparent;
    }
    .fup-body::-webkit-scrollbar { width: 6px; }
    .fup-body::-webkit-scrollbar-thumb { background: var(--fup-border); border-radius: 6px; }
    .fup-body::-webkit-scrollbar-thumb:hover { background: var(--fup-primary-soft); }

    /* Heading above each group of cards: "Today", "Overdue" */
    .fup-group {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 8px 4px 4px;
        font-size: 0.64rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--fup-muted);
    }
    .fup-group.is-overdue, .fup-group.is-missed { color: #c0392b; }
    .fup-group.is-not_answered { color: #b9770e; }
    /* the history groups get a rule above them, so they read as a separate part of the list */
    .fup-group.is-missed, .fup-group.is-not_answered { margin-top: 6px; padding-top: 12px; border-top: 1px dashed var(--fup-border); }
    .fup-group-count {
        font-size: 0.6rem;
        padding: 0 6px;
        border-radius: 8px;
        background: var(--fup-primary-soft);
        color: var(--fup-primary);
    }
    .fup-group.is-overdue .fup-group-count, .fup-group.is-missed .fup-group-count { background: rgba(192, 57, 43, 0.12); color: #c0392b; }
    .fup-group.is-not_answered .fup-group-count { background: rgba(185, 119, 14, 0.14); color: #b9770e; }

    /* Lead card - compact */
    .fup-lead-card {
        background: var(--fup-surface);
        border: 1px solid var(--fup-border);
        border-radius: 7px;
        padding: 0.28rem 0.55rem 0.28rem 0.8rem;
        margin-bottom: 0.25rem;
        cursor: pointer;
        text-decoration: none;
        display: block;
        color: inherit;
        position: relative;
        overflow: hidden;
        transition: transform 0.12s ease, background 0.12s ease;
    }
    .fup-lead-card:hover { background: var(--fup-bg); }
    .fup-lead-card:active { transform: scale(0.997); }

    .fup-priority-ribbon {
        position: absolute;
        left: 0; top: 0; bottom: 0;
        width: 3px;
    }
    .fup-card-top {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 6px;
    }
    .fup-card-contact {
        font-size: 0.72rem;
        font-weight: 700;
        color: var(--fup-text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.5;
    }
    .fup-card-priority {
        font-size: 0.62rem;
        font-weight: 700;
        text-transform: lowercase;
        flex-shrink: 0;
        line-height: 1.5;
    }
    /* The number: always on the card, never cut off (it is what the Call button rings). */
    .fup-card-phone {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--fup-text);
        line-height: 1.5;
        white-space: nowrap;
    }
    .fup-card-phone i { font-size: 0.62rem; color: var(--fup-muted); margin-right: 3px; vertical-align: -1px; }
    .fup-card-nophone { color: #c0392b; font-weight: 600; }
    .fup-card-noname { color: var(--fup-muted); font-style: italic; font-weight: 500; }
    /* Lead title and pipeline › stage: may wrap onto a second line rather than be cut. */
    .fup-card-about {
        font-size: 0.64rem;
        color: var(--fup-muted);
        line-height: 1.35;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .fup-card-title {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--fup-primary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.3;
    }
    .fup-card-meta {
        display: flex;
        align-items: center;
        gap: 6px;
        line-height: 1.3;
    }
    .fup-call-btn {
        margin-top: 6px; padding: 3px 10px; font-size: 12px; font-weight: 600; border-radius: 6px;
        border: 1px solid #0F766E; background: transparent; color: #0F766E; cursor: pointer;
    }
    .fup-call-btn:hover { background: #0F766E; color: #fff; }
    .fup-call-btn:disabled { opacity: .6; cursor: default; }
    /* What happened to a click on the button: shown under it (not inside the disabled button, where it was unreadable). */
    .fup-call-msg { margin-top: 5px; font-size: 11px; line-height: 1.35; white-space: normal; font-weight: 600; }
    .fup-call-msg.ok { color: #12998a; }
    .fup-call-msg.err { color: #e0574a; }
    .fup-card-desc {
        font-size: 0.64rem;
        color: var(--fup-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        flex: 1;
    }
    .fup-card-value {
        font-size: 0.64rem;
        color: var(--fup-muted);
        font-weight: 500;
        flex-shrink: 0;
    }

    /* Empty state */
    .fup-empty {
        padding: 40px 20px;
        text-align: center;
        color: var(--fup-muted);
    }
    .fup-empty-icon {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: var(--fup-primary-soft);
        color: var(--fup-primary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 26px;
        margin-bottom: 12px;
    }
    .fup-empty-text {
        font-size: 13.5px;
        font-weight: 600;
        color: var(--fup-text);
        margin: 0;
    }
    .fup-empty-sub {
        font-size: 12px;
        margin-top: 4px;
    }

    .fup-loading {
        padding: 30px 20px;
        text-align: center;
        color: var(--fup-muted);
        font-size: 12.5px;
    }
    .fup-spinner {
        width: 22px;
        height: 22px;
        border: 2.5px solid var(--fup-border);
        border-top-color: var(--fup-primary);
        border-radius: 50%;
        animation: fup-spin 0.8s linear infinite;
        margin: 0 auto 10px;
    }
    @keyframes fup-spin { to { transform: rotate(360deg); } }

    /* Pipeline card highlight effect */
    @keyframes fup-pulse-glow {
        0%   { box-shadow: 0 0 0 0 rgba(var(--bs-primary-rgb), 0.55); background-color: rgba(255, 236, 153, 0.55); }
        60%  { box-shadow: 0 0 0 10px rgba(var(--bs-primary-rgb), 0); background-color: rgba(255, 236, 153, 0.25); }
        100% { box-shadow: 0 0 0 0 rgba(var(--bs-primary-rgb), 0); background-color: transparent; }
    }
    .fup-highlight-target {
        animation: fup-pulse-glow 1.2s ease-out 2;
        border-radius: 10px;
        outline: 2px solid var(--bs-primary) !important;
        outline-offset: 2px;
    }

    @media (max-width: 480px) {
        .fup-panel { right: 12px; left: 12px; width: auto; bottom: 86px; }
        .fup-fab { right: 16px; bottom: 16px; }
    }
</style>

<button type="button" class="fup-fab" id="fupToggleBtn" aria-label="Today's Call Follow-ups" title="Today's Call Follow-ups">
    <i class="fi fi-rr-phone-call"></i>
    <span class="fup-fab-badge" id="fupFabBadge" style="display:none;">0</span>
</button>

<aside class="fup-panel" id="fupPanel" role="dialog" aria-label="Today's Call Follow-ups">
    <div class="fup-header">
        <div class="fup-header-top">
            <h6 class="fup-title">
                Today's Call Follow-ups
                <span class="fup-title-count" id="fupCount">0</span>
            </h6>
            <button type="button" class="fup-close" id="fupCloseBtn" aria-label="Close">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>
        <div class="fup-search">
            <i class="fi fi-rr-search"></i>
            <input type="text" id="fupSearchInput" placeholder="Search name, phone, lead, follow-up..." autocomplete="off">
        </div>
    </div>

    <div class="fup-body" id="fupBody">
        <div class="fup-loading">
            <div class="fup-spinner"></div>
            Loading follow-ups...
        </div>
    </div>
</aside>

<script>
(function () {
    var FUP_TODAY_URL    = "{{ route('admin.followup.today') }}";
    var FUP_PIPELINE_URL = "{{ route('admin.pipelines.index') }}";

    // ── Max number of call follow-ups to show. ──
    // Only the top N highest-priority follow-ups are shown (badge + list).
    // Set to 0 to show all. Change this value to set your limit.
    // 200, not 50: overdue follow-ups (still not called) are listed with today's, and must not push each other out.
    var FUP_LIMIT = 200;
    // An employee's call starts on their own phone; an admin or manager's on an employee's (see App\CallFollowups\Http\DialController).
    var FUP_CALL_LABEL = @json(\App\SetuPro\Services\Pro::isManager() ? "Call from employee's phone" : 'Call from my phone');

    // Priority ranking used to pick the "top N" (higher = more important).
    var FUP_PRIORITY_RANK = {
        urgent_high: 6,
        very_high:   5,
        high:        4,
        medium:      3,
        low:         2,
        very_low:    1
    };

    // The groups, in the order they are listed:
    //   today         due today
    //   overdue       due before today, still open
    //   missed        status "missed": nobody got to it by its day (last 7 days, one per lead, from the server)
    //   not_answered  the call went out and was not answered (reported CNR / No answer; last 7 days, one per lead)
    // A card with no group (an older server) counts as today's or overdue.
    var FUP_GROUP_RANK = { today: 0, overdue: 1, missed: 2, not_answered: 3 };
    var FUP_GROUP_LABEL = { today: 'Today', overdue: 'Overdue', missed: 'Missed', not_answered: 'Not answered' };
    function groupOf(f) {
        return FUP_GROUP_RANK.hasOwnProperty(f.group) ? f.group : (f.overdue ? 'overdue' : 'today');
    }
    // Still to be done: today's and overdue. Missed and not-answered are history (no Call button, not in the badge).
    function isOpenGroup(g) { return g === 'today' || g === 'overdue'; }

    // Order: by group, then inside a group the highest priority first, then the order the server sent them in (earliest
    // due first for today / overdue, newest first for missed / not answered). The limit counts only today's and overdue
    // follow-ups and is applied after the ordering, so a long overdue list can never push today's out.
    function applyLimit(list) {
        var sorted = (list || []).map(function (f, i) { return { f: f, i: i }; }).sort(function (a, b) {
            var ga = FUP_GROUP_RANK[groupOf(a.f)], gb = FUP_GROUP_RANK[groupOf(b.f)];
            if (ga !== gb) return ga - gb;
            var byPriority = (FUP_PRIORITY_RANK[b.f.priority] || 0) - (FUP_PRIORITY_RANK[a.f.priority] || 0);
            return byPriority !== 0 ? byPriority : a.i - b.i;
        }).map(function (x) { return x.f; });
        if (FUP_LIMIT > 0) {
            var open = 0;
            sorted = sorted.filter(function (f) { return !isOpenGroup(groupOf(f)) || ++open <= FUP_LIMIT; });
        }
        return sorted;
    }

    var $panel   = document.getElementById('fupPanel');
    var $toggle  = document.getElementById('fupToggleBtn');
    var $close   = document.getElementById('fupCloseBtn');
    var $body    = document.getElementById('fupBody');
    var $search  = document.getElementById('fupSearchInput');
    var $count   = document.getElementById('fupCount');
    var $fabBadge = document.getElementById('fupFabBadge');

    var followupsCache = [];
    var loaded = false;

    function openPanel() {
        $panel.classList.add('is-open');
        if (!loaded) loadFollowups();
        setTimeout(function(){ $search && $search.focus(); }, 200);
    }
    function closePanel() {
        $panel.classList.remove('is-open');
    }
    function togglePanel() {
        if ($panel.classList.contains('is-open')) closePanel();
        else openPanel();
    }

    $toggle.addEventListener('click', togglePanel);
    $close.addEventListener('click', closePanel);

    document.addEventListener('click', function (e) {
        if (!$panel.classList.contains('is-open')) return;
        if ($panel.contains(e.target) || $toggle.contains(e.target)) return;
        closePanel();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closePanel();
    });

    function escapeHtml(s) {
        if (s === null || s === undefined) return '';
        return String(s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    var PRIORITY_COLORS = {
        urgent_high: '#900',
        very_high:   '#c00',
        high:        '#e74c3c',
        medium:      '#d68910',
        low:         '#22ca33',
        very_low:    '#3498db'
    };

    function render(list) {
        if (!list.length) {
            $body.innerHTML =
                '<div class="fup-empty">' +
                    '<div class="fup-empty-icon"><i class="fi fi-rr-calendar-check"></i></div>' +
                    '<p class="fup-empty-text">No follow-ups for today</p>' +
                    '<p class="fup-empty-sub">You\'re all caught up. Enjoy your day!</p>' +
                '</div>';
            return;
        }

        // A heading (Today / Overdue / Missed / Not answered, with how many) above the first card of each group; the list arrives in that order.
        var groupCount = { today: 0, overdue: 0, missed: 0, not_answered: 0 };
        list.forEach(function (f) { groupCount[groupOf(f)]++; });
        var lastGroup = null;
        function groupHead(f) {
            var g = groupOf(f);
            if (g === lastGroup) return '';
            lastGroup = g;
            return '<div class="fup-group is-' + g + '">' + FUP_GROUP_LABEL[g]
                + ' <span class="fup-group-count">' + groupCount[g] + '</span></div>';
        }

        var html = list.map(function (f) {
            var params = [];
            if (f.pipeline_id) params.push('pipeline_id=' + encodeURIComponent(f.pipeline_id));
            if (f.lead_id)     params.push('lead_id='     + encodeURIComponent(f.lead_id));
            // open_tab=upcoming: the lead opens on its follow-ups tab (what the dashboard's follow-up links do too)
            if (f.lead_id)     params.push('open_tab=upcoming');
            var href = f.url || (FUP_PIPELINE_URL + (params.length ? '?' + params.join('&') : ''));

            var priorityColor = PRIORITY_COLORS[f.priority] || '#8a8fa3';
            var priorityLabel = f.priority ? f.priority.replace(/_/g, ' ') : '';

            // An overdue one was due before today and nobody has called yet: say since when, in red, above the rest.
            // What the group means for this card, in colour: overdue and missed say since when, not answered says when the call was reported.
            var g = groupOf(f);
            var overdueLine = g === 'overdue' ? '<div class="fup-card-desc" style="color:#c0392b;font-weight:600;">Overdue · was due ' + escapeHtml(f.date) + ', ' + escapeHtml(f.time) + '</div>'
                : g === 'missed' ? '<div class="fup-card-desc" style="color:#c0392b;font-weight:600;">Missed · was due ' + escapeHtml(f.date) + ', ' + escapeHtml(f.time) + '</div>'
                : g === 'not_answered' ? '<div class="fup-card-desc" style="color:#b9770e;font-weight:600;">Call not answered' + (f.happened_at ? ' · ' + escapeHtml(f.happened_at) : '') + '</div>'
                : '';
            var whoLine = [g === 'today' ? f.time : '',f.assignee_name ? 'For ' + f.assignee_name : '', f.auto ? ('Auto' + (f.attempt_no > 1 ? ', attempt ' + f.attempt_no : '')) : ''].filter(Boolean).join(' · ');

            // All of these are shown on every card, whichever of them is missing: the contact's name, the phone, the
            // follow-up's title, the lead's title and where the lead sits.
            var nameHtml = f.contact_name ? escapeHtml(f.contact_name) : '<span class="fup-card-noname">No name saved</span>';
            var phoneHtml = f.phone ? '<i class="fi fi-rr-phone-call"></i>' + escapeHtml(f.phone) : '<span class="fup-card-nophone">No phone number</span>';
            // (some lead titles already start with "Lead", e.g. "Lead: +91 94181 37137": no second label then)
            var aboutLine = [f.lead_title ? (/^lead\b/i.test(f.lead_title) ? '' : 'Lead: ') + f.lead_title : '',[f.pipeline_name, f.stage_name].filter(Boolean).join(' › ')].filter(Boolean).join(' · ');

            return groupHead(f)
                + '<a href="' + href + '" class="fup-lead-card" data-lead-id="' + escapeHtml(f.lead_id) + '"' + (f.assign_reason ? ' title="' + escapeHtml(f.assign_reason) + '"' : '') + '>'
                +   '<div class="fup-priority-ribbon" style="background-color:' + priorityColor + ';"></div>'
                +   '<div class="fup-card-top">'
                +     '<span class="fup-card-contact">' + nameHtml + '</span>'
                +     '<span class="fup-card-priority" style="color:' + priorityColor + ';">' + escapeHtml(priorityLabel) + '</span>'
                +   '</div>'
                +   '<div class="fup-card-phone">' + phoneHtml + '</div>'
                +   '<div class="fup-card-title">' + escapeHtml(f.title || 'Follow-up') + '</div>'
                +   (aboutLine ? '<div class="fup-card-about">' + escapeHtml(aboutLine) + '</div>' : '')
                +   overdueLine
                +   (whoLine ? '<div class="fup-card-desc">' + escapeHtml(whoLine) + '</div>' : '')
                // (a missed or not-answered follow-up is closed: Telecaller refuses to dial it, so no button on those)
                +   (f.type === 'call' && isOpenGroup(g) ? '<button type="button" class="fup-call-btn" data-followup-id="' + escapeHtml(f.id) + '" title="' + escapeHtml(FUP_CALL_LABEL) + '">' + escapeHtml(FUP_CALL_LABEL) + '</button>' : '')
                +   '<div class="fup-card-meta">'
                +     '<span class="fup-card-desc">' + escapeHtml(f.description || '') + '</span>'
                +     '<span class="fup-card-value">₹' + escapeHtml(String(f.lead_value || 0)) + '</span>'
                +   '</div>'
                + '</a>';
        }).join('');

        $body.innerHTML = html;
    }

    // "Call from my phone": Telecaller starts the call on a phone signed in to its app (see FUP_CALL_LABEL). The
    // answer, good or bad, is written under the button in green or red; the button itself keeps its name.
    $body.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.fup-call-btn') : null;
        if (!btn) return;
        e.preventDefault(); e.stopPropagation();
        var label = btn.textContent;
        var msg = btn.parentNode.querySelector('.fup-call-msg');
        if (!msg) { msg = document.createElement('div'); btn.insertAdjacentElement('afterend', msg); }
        msg.className = 'fup-call-msg'; msg.textContent = '';
        btn.disabled = true; btn.textContent = 'Sending…';
        function finish(ok, text) {
            msg.className = 'fup-call-msg ' + (ok ? 'ok' : 'err');
            msg.textContent = text;
            btn.textContent = label;
            // Asking again within 30 s only returns the same request, so a success keeps the button off for a few seconds.
            if (ok) { setTimeout(function () { btn.disabled = false; }, 6000); } else { btn.disabled = false; }
        }
        fetch('{{ url('call-followup-dial') }}/' + encodeURIComponent(btn.dataset.followupId), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
        }).then(function (r) { return r.json().catch(function () { return { message: 'Could not start the call.' }; }); })
          .then(function (d) { finish(!!d.success, d.message || (d.success ? 'Sent.' : 'Could not start the call.')); })
          .catch(function () { finish(false, 'Could not reach SetuCRM.'); });
    });

    function applyFilter() {
        var q = ($search.value || '').trim().toLowerCase();
        if (!q) { render(followupsCache); return; }
        // A number is matched by its digits, so "79485" finds "+91 79485-08309".
        var qDigits = q.replace(/\D+/g, '');
        var filtered = followupsCache.filter(function (f) {
            return (
                (qDigits && String(f.phone || '').replace(/\D+/g, '').indexOf(qDigits) !== -1) ||
                (f.phone || '').toLowerCase().indexOf(q) !== -1 ||
                (f.contact_name || '').toLowerCase().indexOf(q) !== -1 ||
                (f.assignee_name || '').toLowerCase().indexOf(q) !== -1 ||
                (f.lead_title   || '').toLowerCase().indexOf(q) !== -1 ||
                (f.title        || '').toLowerCase().indexOf(q) !== -1 ||
                (f.description  || '').toLowerCase().indexOf(q) !== -1 ||
                (f.stage_name   || '').toLowerCase().indexOf(q) !== -1 ||
                (f.pipeline_name|| '').toLowerCase().indexOf(q) !== -1
            );
        });
        render(filtered);
    }

    $search && $search.addEventListener('input', applyFilter);

    function updateBadge(n) {
        $count.textContent = n;
        if (n > 0) {
            $fabBadge.textContent = n;
            $fabBadge.style.display = 'flex';
        } else {
            $fabBadge.style.display = 'none';
        }
    }

    function loadFollowups() {
        $body.innerHTML = '<div class="fup-loading"><div class="fup-spinner"></div>Loading follow-ups...</div>';
        var clientDate = new Date().toLocaleDateString('en-CA');
        fetch(FUP_TODAY_URL + '?date=' + clientDate + '&type=call', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                loaded = true;
                followupsCache = applyLimit((data && data.followups) || []);
                // The number on the button and in the title: what is still to be done (today's + overdue), not the history.
                updateBadge(followupsCache.filter(function (f) { return isOpenGroup(groupOf(f)); }).length);
                render(followupsCache);
            })
            .catch(function () {
                $body.innerHTML = '<div class="fup-empty"><p class="fup-empty-text">Unable to load follow-ups</p><p class="fup-empty-sub">Please try again later.</p></div>';
            });
    }

    // Preload count for badge on page load
    loadFollowups();

    /* -- Pipeline card highlight on arrival (reads ?lead_id=... query) -- */
    document.addEventListener('DOMContentLoaded', function () {
        try {
            var params = new URLSearchParams(window.location.search);
            var leadId = params.get('lead_id');
            if (!leadId) return;

            var tryHighlight = function () {
                var target = document.querySelector('.lead-mini-card[data-lead-id="' + leadId + '"]')
                          || document.querySelector('.lv-row[data-lead-id="' + leadId + '"]');
                if (target) {
                    target.classList.add('fup-highlight-target');
                    target.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
                    setTimeout(function () { target.classList.remove('fup-highlight-target'); }, 3000);
                    return true;
                }
                return false;
            };

            // Give the pipeline page a moment to render its cards
            setTimeout(function () {
                if (!tryHighlight()) {
                    setTimeout(tryHighlight, 800);
                }
            }, 500);
        } catch (e) { /* noop */ }
    });
})();
</script>
