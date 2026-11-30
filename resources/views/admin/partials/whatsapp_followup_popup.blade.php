{{-- WhatsApp Follow-up Popup Panel --}}
<style>
    :root {
        --wfup-primary: #25d366;
        --wfup-primary-dark: #128c7e;
        --wfup-primary-soft: rgba(37, 211, 102, 0.1);
        --wfup-primary-soft-2: rgba(37, 211, 102, 0.06);
        --wfup-bg: #ffffff;
        --wfup-surface: #f7f8fc;
        --wfup-border: #eceef5;
        --wfup-text: #1f2337;
        --wfup-muted: #8a8fa3;
        --wfup-shadow: 0 10px 40px rgba(23, 26, 60, 0.12);
        --wfup-shadow-sm: 0 2px 10px rgba(23, 26, 60, 0.06);
    }

    [data-bs-theme="dark"] .wfup-panel {
        --wfup-bg: #1e2033;
        --wfup-surface: #262942;
        --wfup-border: #30334d;
        --wfup-text: #eef0fb;
        --wfup-muted: #9ea3bd;
    }

    /* Floating trigger button */
    .wfup-fab {
        position: fixed;
        right: 90px;
        bottom: 24px;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: var(--wfup-primary);
        color: #fff;
        border: none;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 10px 25px rgba(37, 211, 102, 0.45);
        cursor: pointer;
        z-index: 1080;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .wfup-fab:hover { transform: translateY(-2px) scale(1.04); box-shadow: 0 14px 30px rgba(37, 211, 102, 0.55); }
    .wfup-fab i { font-size: 22px; line-height: 1; }

    .wfup-fab-badge {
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
    .wfup-panel {
        position: fixed;
        right: 90px;
        bottom: 94px;
        width: 360px;
        max-width: calc(100vw - 32px);
        max-height: calc(100vh - 130px);
        background: var(--wfup-bg);
        border: 1px solid var(--wfup-border);
        border-radius: 14px;
        box-shadow: var(--wfup-shadow);
        z-index: 1079;
        display: none;
        flex-direction: column;
        overflow: hidden;
        transform: translateX(30px);
        opacity: 0;
        transition: transform 0.28s ease, opacity 0.28s ease;
        font-family: 'Instrument Sans', sans-serif;
    }
    .wfup-panel.is-open {
        display: flex;
        transform: translateX(0);
        opacity: 1;
    }

    /* Sticky header */
    .wfup-header {
        position: sticky;
        top: 0;
        z-index: 2;
        background: var(--wfup-bg);
        padding: 16px 18px 12px;
        border-bottom: 1px solid var(--wfup-border);
    }
    .wfup-header-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .wfup-title {
        font-size: 15px;
        font-weight: 700;
        color: var(--wfup-text);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .wfup-title .wfup-title-count {
        font-size: 11px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 10px;
        background: var(--wfup-primary-soft);
        color: var(--wfup-primary-dark);
    }
    .wfup-close {
        border: none;
        background: transparent;
        color: var(--wfup-muted);
        width: 28px;
        height: 28px;
        border-radius: 8px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 0.15s ease, color 0.15s ease;
    }
    .wfup-close:hover { background: var(--wfup-surface); color: var(--wfup-text); }

    .wfup-search {
        position: relative;
    }
    .wfup-search i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--wfup-muted);
        font-size: 13px;
    }
    .wfup-search input {
        width: 100%;
        padding: 9px 12px 9px 34px;
        border-radius: 10px;
        border: 1px solid var(--wfup-border);
        background: var(--wfup-surface);
        font-size: 13px;
        color: var(--wfup-text);
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .wfup-search input:focus {
        border-color: var(--wfup-primary);
        box-shadow: 0 0 0 3px var(--wfup-primary-soft);
        background: var(--wfup-bg);
    }

    /* Scrollable list */
    .wfup-body {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 6px 8px 10px;
        scrollbar-width: thin;
        scrollbar-color: var(--wfup-border) transparent;
    }
    .wfup-body::-webkit-scrollbar { width: 6px; }
    .wfup-body::-webkit-scrollbar-thumb { background: var(--wfup-border); border-radius: 6px; }
    .wfup-body::-webkit-scrollbar-thumb:hover { background: var(--wfup-primary-soft); }

    /* Heading above each group of cards: "Today", "Overdue" */
    .wfup-group {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 8px 4px 4px;
        font-size: 0.64rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--wfup-muted);
    }
    .wfup-group.is-overdue, .wfup-group.is-missed { color: #c0392b; }
    .wfup-group.is-not_answered { color: #b9770e; }
    /* the history groups get a rule above them, so they read as a separate part of the list */
    .wfup-group.is-missed, .wfup-group.is-not_answered { margin-top: 6px; padding-top: 12px; border-top: 1px dashed var(--wfup-border); }
    .wfup-group-count {
        font-size: 0.6rem;
        padding: 0 6px;
        border-radius: 8px;
        background: var(--wfup-primary-soft);
        color: var(--wfup-primary);
    }
    .wfup-group.is-overdue .wfup-group-count, .wfup-group.is-missed .wfup-group-count { background: rgba(192, 57, 43, 0.12); color: #c0392b; }
    .wfup-group.is-not_answered .wfup-group-count { background: rgba(185, 119, 14, 0.14); color: #b9770e; }

    /* Lead card - compact */
    .wfup-lead-card {
        background: var(--wfup-surface);
        border: 1px solid var(--wfup-border);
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
    .wfup-lead-card:hover { background: var(--wfup-bg); }
    .wfup-lead-card:active { transform: scale(0.997); }

    .wfup-priority-ribbon {
        position: absolute;
        left: 0; top: 0; bottom: 0;
        width: 3px;
    }
    .wfup-card-top {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 6px;
    }
    .wfup-card-contact {
        font-size: 0.72rem;
        font-weight: 700;
        color: var(--wfup-text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.5;
    }
    .wfup-card-priority {
        font-size: 0.62rem;
        font-weight: 700;
        text-transform: lowercase;
        flex-shrink: 0;
        line-height: 1.5;
    }
    .wfup-wa-actions { display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap; }
    .wfup-wa-btn {
        padding: 3px 10px; font-size: 12px; font-weight: 600; border-radius: 6px;
        border: 1px solid #128C7E; background: transparent; color: #128C7E; cursor: pointer;
    }
    .wfup-wa-btn:hover { background: #128C7E; color: #fff; }
    .wfup-wa-btn:disabled { opacity: .6; cursor: default; }
    /* What happened to a click on "WhatsApp from my phone": shown under the buttons, not inside the disabled one. */
    .wfup-phone-msg { margin-top: 5px; font-size: 11px; line-height: 1.35; white-space: normal; font-weight: 600; }
    .wfup-phone-msg.ok { color: #12998a; }
    .wfup-phone-msg.err { color: #e0574a; }
    .wfup-card-message { font-size: 0.68rem; font-style: italic; color: #5b6275; margin-top: 4px; white-space: normal; }
    /* The number: always on the card, never cut off (it is who the message goes to). */
    .wfup-card-phone {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--wfup-text);
        line-height: 1.5;
        white-space: nowrap;
    }
    .wfup-card-phone i { font-size: 0.62rem; color: var(--wfup-muted); margin-right: 3px; vertical-align: -1px; }
    .wfup-card-nophone { color: #c0392b; font-weight: 600; }
    .wfup-card-noname { color: var(--wfup-muted); font-style: italic; font-weight: 500; }
    /* Lead title and pipeline › stage: may wrap onto a second line rather than be cut. */
    .wfup-card-about {
        font-size: 0.64rem;
        color: var(--wfup-muted);
        line-height: 1.35;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .wfup-card-title {
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--wfup-primary-dark);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.3;
    }
    .wfup-card-meta {
        display: flex;
        align-items: center;
        gap: 6px;
        line-height: 1.3;
    }
    .wfup-card-desc {
        font-size: 0.64rem;
        color: var(--wfup-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        flex: 1;
    }
    .wfup-card-value {
        font-size: 0.64rem;
        color: var(--wfup-muted);
        font-weight: 500;
        flex-shrink: 0;
    }

    /* Empty state */
    .wfup-empty {
        padding: 40px 20px;
        text-align: center;
        color: var(--wfup-muted);
    }
    .wfup-empty-icon {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: var(--wfup-primary-soft);
        color: var(--wfup-primary-dark);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 26px;
        margin-bottom: 12px;
    }
    .wfup-empty-text {
        font-size: 13.5px;
        font-weight: 600;
        color: var(--wfup-text);
        margin: 0;
    }
    .wfup-empty-sub {
        font-size: 12px;
        margin-top: 4px;
    }

    .wfup-loading {
        padding: 30px 20px;
        text-align: center;
        color: var(--wfup-muted);
        font-size: 12.5px;
    }
    .wfup-spinner {
        width: 22px;
        height: 22px;
        border: 2.5px solid var(--wfup-border);
        border-top-color: var(--wfup-primary);
        border-radius: 50%;
        animation: wfup-spin 0.8s linear infinite;
        margin: 0 auto 10px;
    }
    @keyframes wfup-spin { to { transform: rotate(360deg); } }

    @media (max-width: 480px) {
        .wfup-panel { right: 12px; left: 12px; width: auto; bottom: 86px; }
        .wfup-fab { right: 80px; bottom: 16px; }
    }
</style>

<button type="button" class="wfup-fab" id="wfupToggleBtn" aria-label="Today's WhatsApp Follow-ups" title="Today's WhatsApp Follow-ups">
    <i class="fab fa-whatsapp"></i>
    <span class="wfup-fab-badge" id="wfupFabBadge" style="display:none;">0</span>
</button>

<aside class="wfup-panel" id="wfupPanel" role="dialog" aria-label="Today's WhatsApp Follow-ups">
    <div class="wfup-header">
        <div class="wfup-header-top">
            <h6 class="wfup-title">
                Today's WhatsApp Follow-ups
                <span class="wfup-title-count" id="wfupCount">0</span>
            </h6>
            <button type="button" class="wfup-close" id="wfupCloseBtn" aria-label="Close">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>
        <div class="wfup-search">
            <i class="fi fi-rr-search"></i>
            <input type="text" id="wfupSearchInput" placeholder="Search name, phone, lead, follow-up..." autocomplete="off">
        </div>
    </div>

    <div class="wfup-body" id="wfupBody">
        <div class="wfup-loading">
            <div class="wfup-spinner"></div>
            Loading follow-ups...
        </div>
    </div>
</aside>

<script>
(function () {
    var WFUP_TODAY_URL    = "{{ route('admin.followup.today') }}";
    var WFUP_PIPELINE_URL = "{{ route('admin.pipelines.index') }}";

    // ── Max number of WhatsApp follow-ups to show. ──
    // Only the top N highest-priority follow-ups are shown (badge + list).
    // Set to 0 to show all. Change this value to set your limit.
    // 200, not 50: overdue follow-ups (still not messaged) are listed with today's, and must not push each other out.
    var WFUP_LIMIT = 200;
    // An employee's chat opens on their own phone; an admin or manager's on an employee's (see App\CallFollowups\Http\DialController).
    var WFUP_PHONE_LABEL = @json(\App\SetuPro\Services\Pro::isManager() ? "WhatsApp from employee's phone" : 'WhatsApp from my phone');

    // Priority ranking used to pick the "top N" (higher = more important).
    var WFUP_PRIORITY_RANK = {
        urgent_high: 6,
        very_high:   5,
        high:        4,
        medium:      3,
        low:         2,
        very_low:    1
    };

    // The groups, in the order they are listed:
    //   today    due today
    //   overdue  due before today, still open
    //   missed   status "missed": nobody got to it by its day (last 7 days, one per lead, from the server)
    // (A WhatsApp message has no "call not answered" group: that one is for the call popup.)
    // A card with no group (an older server) counts as today's or overdue.
    var WFUP_GROUP_RANK = { today: 0, overdue: 1, missed: 2, not_answered: 3 };
    var WFUP_GROUP_LABEL = { today: 'Today', overdue: 'Overdue', missed: 'Missed', not_answered: 'Not answered' };
    function groupOf(f) {
        return WFUP_GROUP_RANK.hasOwnProperty(f.group) ? f.group : (f.overdue ? 'overdue' : 'today');
    }
    // Still to be done: today's and overdue. Missed is history (no "from my phone" button, not in the badge).
    function isOpenGroup(g) { return g === 'today' || g === 'overdue'; }

    // Order: by group, then inside a group the highest priority first, then the order the server sent them in (earliest
    // due first for today / overdue, newest first for missed). The limit counts only today's and overdue follow-ups and
    // is applied after the ordering, so a long overdue list can never push today's out.
    function applyLimit(list) {
        var sorted = (list || []).map(function (f, i) { return { f: f, i: i }; }).sort(function (a, b) {
            var ga = WFUP_GROUP_RANK[groupOf(a.f)], gb = WFUP_GROUP_RANK[groupOf(b.f)];
            if (ga !== gb) return ga - gb;
            var byPriority = (WFUP_PRIORITY_RANK[b.f.priority] || 0) - (WFUP_PRIORITY_RANK[a.f.priority] || 0);
            return byPriority !== 0 ? byPriority : a.i - b.i;
        }).map(function (x) { return x.f; });
        if (WFUP_LIMIT > 0) {
            var open = 0;
            sorted = sorted.filter(function (f) { return !isOpenGroup(groupOf(f)) || ++open <= WFUP_LIMIT; });
        }
        return sorted;
    }

    var $panel   = document.getElementById('wfupPanel');
    var $toggle  = document.getElementById('wfupToggleBtn');
    var $close   = document.getElementById('wfupCloseBtn');
    var $body    = document.getElementById('wfupBody');
    var $search  = document.getElementById('wfupSearchInput');
    var $count   = document.getElementById('wfupCount');
    var $fabBadge = document.getElementById('wfupFabBadge');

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
                '<div class="wfup-empty">' +
                    '<div class="wfup-empty-icon"><i class="fab fa-whatsapp"></i></div>' +
                    '<p class="wfup-empty-text">No WhatsApp follow-ups for today</p>' +
                    '<p class="wfup-empty-sub">You\'re all caught up. Enjoy your day!</p>' +
                '</div>';
            return;
        }

        // A heading (Today / Overdue / Missed, with how many) above the first card of each group; the list arrives in that order.
        var groupCount = { today: 0, overdue: 0, missed: 0, not_answered: 0 };
        list.forEach(function (f) { groupCount[groupOf(f)]++; });
        var lastGroup = null;
        function groupHead(f) {
            var g = groupOf(f);
            if (g === lastGroup) return '';
            lastGroup = g;
            return '<div class="wfup-group is-' + g + '">' + WFUP_GROUP_LABEL[g]
                + ' <span class="wfup-group-count">' + groupCount[g] + '</span></div>';
        }

        var html = list.map(function (f) {
            var params = [];
            if (f.pipeline_id) params.push('pipeline_id=' + encodeURIComponent(f.pipeline_id));
            if (f.lead_id)     params.push('lead_id='     + encodeURIComponent(f.lead_id));
            if (f.lead_id)     params.push('open_tab=upcoming');   // the lead opens on its follow-ups tab
            var href = WFUP_PIPELINE_URL + (params.length ? '?' + params.join('&') : '');

            var priorityColor = PRIORITY_COLORS[f.priority] || '#8a8fa3';
            var priorityLabel = f.priority ? f.priority.replace(/_/g, ' ') : '';

            // An overdue one was due before today and nobody has messaged yet: say since when, in red, above the rest.
            // What the group means for this card, in red: overdue and missed say since when.
            var g = groupOf(f);
            var overdueLine = g === 'overdue' ? '<div class="wfup-card-desc" style="color:#c0392b;font-weight:600;">Overdue · was due ' + escapeHtml(f.date) + ', ' + escapeHtml(f.time) + '</div>'
                : g === 'missed' ? '<div class="wfup-card-desc" style="color:#c0392b;font-weight:600;">Missed · was due ' + escapeHtml(f.date) + ', ' + escapeHtml(f.time) + '</div>'
                : '';
            var whoLine = [g === 'today' ? f.time : '',f.assignee_name ? 'For ' + f.assignee_name : '', f.auto ? 'Auto' : ''].filter(Boolean).join(' · ');
            var web = waLink(f);

            // All of these are shown on every card, whichever of them is missing: the contact's name, the phone, the
            // follow-up's title, the lead's title and where the lead sits.
            var nameHtml = f.contact_name ? escapeHtml(f.contact_name) : '<span class="wfup-card-noname">No name saved</span>';
            var phoneHtml = f.phone ? '<i class="fi fi-rr-phone-call"></i>' + escapeHtml(f.phone) : '<span class="wfup-card-nophone">No phone number</span>';
            // (some lead titles already start with "Lead", e.g. "Lead: +91 94181 37137": no second label then)
            var aboutLine = [f.lead_title ? (/^lead\b/i.test(f.lead_title) ? '' : 'Lead: ') + f.lead_title : '',[f.pipeline_name, f.stage_name].filter(Boolean).join(' › ')].filter(Boolean).join(' · ');

            return groupHead(f)
                + '<a href="' + href + '" class="wfup-lead-card" data-lead-id="' + escapeHtml(f.lead_id) + '"' + (f.assign_reason ? ' title="' + escapeHtml(f.assign_reason) + '"' : '') + '>'
                +   '<div class="wfup-priority-ribbon" style="background-color:' + priorityColor + ';"></div>'
                +   '<div class="wfup-card-top">'
                +     '<span class="wfup-card-contact">' + nameHtml + '</span>'
                +     '<span class="wfup-card-priority" style="color:' + priorityColor + ';">' + escapeHtml(priorityLabel) + '</span>'
                +   '</div>'
                +   '<div class="wfup-card-phone">' + phoneHtml + '</div>'
                +   '<div class="wfup-card-title">' + escapeHtml(f.title || 'WhatsApp Follow-up') + '</div>'
                +   (aboutLine ? '<div class="wfup-card-about">' + escapeHtml(aboutLine) + '</div>' : '')
                +   overdueLine
                +   (whoLine ? '<div class="wfup-card-desc">' + escapeHtml(whoLine) + '</div>' : '')
                +   (f.message ? '<div class="wfup-card-message">“' + escapeHtml(f.message) + '”</div>' : '')
                +   '<div class="wfup-wa-actions">'
                // ("from my phone" asks Telecaller, which refuses a closed follow-up: a missed one has only the WhatsApp Web link)
                +     (isOpenGroup(g) ? '<button type="button" class="wfup-wa-btn wfup-phone-btn" data-followup-id="' + escapeHtml(f.id) + '" title="Opens WhatsApp on the phone with the message filled in">' + escapeHtml(WFUP_PHONE_LABEL) + '</button>' : '')
                +     (web ? '<button type="button" class="wfup-wa-btn wfup-web-btn" data-url="' + escapeHtml(web) + '" title="Open the chat in WhatsApp Web">WhatsApp Web</button>' : '')
                +   '</div>'
                +   '<div class="wfup-card-meta">'
                +     '<span class="wfup-card-desc">' + escapeHtml(f.description || '') + '</span>'
                +     '<span class="wfup-card-value">₹' + escapeHtml(String(f.lead_value || 0)) + '</span>'
                +   '</div>'
                + '</a>';
        }).join('');

        $body.innerHTML = html;
    }

    // https://wa.me/<number with country code>?text=<message>. A bare 10-digit Indian number gets 91 in front.
    function waLink(f) {
        var d = String(f.phone || '').replace(/\D+/g, '');
        if (d.length === 11 && d.charAt(0) === '0') d = d.slice(1);
        if (d.length === 10) d = '91' + d;
        if (d.length < 8) return '';
        return 'https://wa.me/' + d + (f.message ? '?text=' + encodeURIComponent(f.message) : '');
    }

    // The two buttons on a card. Neither should follow the card's link to the lead.
    $body.addEventListener('click', function (e) {
        var web = e.target.closest ? e.target.closest('.wfup-web-btn') : null;
        if (web) {
            e.preventDefault(); e.stopPropagation();
            window.open(web.dataset.url, '_blank', 'noopener');
            return;
        }
        var btn = e.target.closest ? e.target.closest('.wfup-phone-btn') : null;
        if (!btn) return;
        e.preventDefault(); e.stopPropagation();
        // Telecaller opens WhatsApp on a phone signed in to its app (see WFUP_PHONE_LABEL), with the message filled in.
        // The answer is written under the buttons in green or red; the button keeps its name.
        var label = btn.textContent;
        var row = btn.parentNode;
        var msg = row.parentNode.querySelector('.wfup-phone-msg');
        if (!msg) { msg = document.createElement('div'); row.insertAdjacentElement('afterend', msg); }
        msg.className = 'wfup-phone-msg'; msg.textContent = '';
        btn.disabled = true; btn.textContent = 'Sending…';
        function finish(ok, text) {
            msg.className = 'wfup-phone-msg ' + (ok ? 'ok' : 'err');
            msg.textContent = text;
            btn.textContent = label;
            if (ok) { setTimeout(function () { btn.disabled = false; }, 6000); } else { btn.disabled = false; }
        }
        fetch('{{ url('call-followup-dial') }}/' + encodeURIComponent(btn.dataset.followupId), {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
        }).then(function (r) { return r.json().catch(function () { return { message: 'Could not open WhatsApp.' }; }); })
          .then(function (d) { finish(!!d.success, d.message || (d.success ? 'Sent.' : 'Could not open WhatsApp.')); })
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
                (f.assignee_name || '').toLowerCase().indexOf(q) !== -1 ||
                (f.contact_name || '').toLowerCase().indexOf(q) !== -1 ||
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
        $body.innerHTML = '<div class="wfup-loading"><div class="wfup-spinner"></div>Loading follow-ups...</div>';
        var clientDate = new Date().toLocaleDateString('en-CA');
        fetch(WFUP_TODAY_URL + '?date=' + clientDate + '&type=whatsapp', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                loaded = true;
                followupsCache = applyLimit((data && data.followups) || []);
                // The number on the button and in the title: what is still to be done (today's + overdue), not the history.
                updateBadge(followupsCache.filter(function (f) { return isOpenGroup(groupOf(f)); }).length);
                render(followupsCache);
            })
            .catch(function () {
                $body.innerHTML = '<div class="wfup-empty"><p class="wfup-empty-text">Unable to load follow-ups</p><p class="wfup-empty-sub">Please try again later.</p></div>';
            });
    }

    loadFollowups();
})();
</script>
