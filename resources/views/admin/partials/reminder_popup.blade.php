{{-- Today's Reminders Floating Popup --}}
<style>
    :root {
        --rup-primary: var(--bs-primary);
        --rup-primary-soft: rgba(var(--bs-primary-rgb), 0.12);
        --rup-bg: #ffffff;
        --rup-surface: #f7f8fc;
        --rup-border: #eceef5;
        --rup-text: #1f2337;
        --rup-muted: #8a8fa3;
        --rup-shadow: 0 10px 40px rgba(23, 26, 60, 0.14);
    }

    [data-bs-theme="dark"] .rup-panel {
        --rup-bg: #1e2033;
        --rup-surface: #262942;
        --rup-border: #30334d;
        --rup-text: #eef0fb;
        --rup-muted: #9ea3bd;
    }

    .rup-fab {
        position: fixed;
        right: 156px;
        bottom: 24px;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        border: none;
        cursor: pointer;
        z-index: 1080;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        display: none;
        padding: 0;
        outline: none;
    }
    .rup-fab.has-reminders {
        display: flex !important;
        align-items: center;
        justify-content: center;
        background-color: var(--bs-primary) !important;
        color: #fff !important;
        box-shadow: 0 10px 25px rgba(var(--bs-primary-rgb), 0.45);
    }
    .rup-fab.has-reminders:hover { transform: translateY(-2px) scale(1.04); box-shadow: 0 14px 30px rgba(var(--bs-primary-rgb), 0.55); }
    .rup-fab i { font-size: 20px; line-height: 1; color: #fff; }

    .rup-fab-badge {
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

    .rup-panel {
        position: fixed;
        right: 156px;
        bottom: 94px;
        width: 340px;
        max-width: calc(100vw - 32px);
        max-height: calc(100vh - 130px);
        background: var(--rup-bg);
        border: 1px solid var(--rup-border);
        border-radius: 14px;
        box-shadow: var(--rup-shadow);
        z-index: 1079;
        display: none;
        flex-direction: column;
        overflow: hidden;
        transform: translateY(12px);
        opacity: 0;
        transition: transform 0.26s ease, opacity 0.26s ease;
        font-family: 'Instrument Sans', sans-serif;
    }
    .rup-panel.is-open {
        display: flex;
        transform: translateY(0);
        opacity: 1;
    }

    .rup-header {
        padding: 14px 16px 10px;
        border-bottom: 1px solid var(--rup-border);
        background: var(--rup-bg);
    }
    .rup-header-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
    .rup-title { font-size: 0.88rem; font-weight: 700; color: var(--rup-text); margin: 0; display: flex; align-items: center; gap: 6px; }
    .rup-title-count { background: var(--rup-primary); color: #fff; font-size: 0.72rem; font-weight: 700; border-radius: 999px; padding: 1px 7px; }
    .rup-close { background: none; border: none; color: var(--rup-muted); cursor: pointer; font-size: 16px; line-height: 1; padding: 2px 4px; border-radius: 4px; }
    .rup-close:hover { color: var(--rup-text); background: var(--rup-surface); }

    .rup-search { display: flex; align-items: center; gap: 8px; background: var(--rup-surface); border: 1px solid var(--rup-border); border-radius: 8px; padding: 6px 10px; }
    .rup-search i { color: var(--rup-muted); font-size: 13px; flex-shrink: 0; }
    .rup-search input { border: none; background: none; outline: none; font-size: 0.82rem; color: var(--rup-text); width: 100%; }
    .rup-search input::placeholder { color: var(--rup-muted); }

    .rup-body { flex: 1; overflow-y: auto; padding: 8px 0; }

    .rup-lead-card {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 10px 14px;
        text-decoration: none;
        color: inherit;
        border-bottom: 1px solid var(--rup-border);
        transition: background 0.15s;
    }
    .rup-lead-card:last-child { border-bottom: none; }
    .rup-lead-card:hover { background: var(--rup-primary-soft); }

    .rup-card-icon {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: var(--rup-primary-soft);
        color: var(--rup-primary);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 14px;
        margin-top: 1px;
    }
    .rup-card-body { flex: 1; min-width: 0; }
    .rup-card-contact { font-size: 0.82rem; font-weight: 700; color: var(--rup-text); display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .rup-card-time { font-size: 0.75rem; font-weight: 600; color: var(--rup-primary); margin: 1px 0 3px; display: block; }
    .rup-card-details { font-size: 0.77rem; color: var(--rup-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }

    .rup-empty { text-align: center; padding: 32px 16px; color: var(--rup-muted); }
    .rup-empty-icon { font-size: 2rem; margin-bottom: 10px; color: var(--rup-primary); opacity: 0.4; }
    .rup-empty-text { font-size: 0.88rem; font-weight: 600; margin: 0 0 4px; color: var(--rup-text); }
    .rup-empty-sub { font-size: 0.78rem; margin: 0; }

    .rup-loading { text-align: center; padding: 28px 16px; color: var(--rup-muted); font-size: 0.83rem; }
    .rup-spinner { width: 22px; height: 22px; border: 2px solid var(--rup-border); border-top-color: var(--rup-primary); border-radius: 50%; animation: rup-spin 0.8s linear infinite; margin: 0 auto 10px; }
    @keyframes rup-spin { to { transform: rotate(360deg); } }

    @media (max-width: 480px) {
        .rup-panel { right: 12px; left: 12px; width: auto; bottom: 86px; }
        .rup-fab { right: 156px; bottom: 16px; }
    }
</style>

<button type="button" class="rup-fab" id="rupToggleBtn" aria-label="Today's Reminders" title="Today's Reminders">
    <i class="fi fi-rr-bell"></i>
    <span class="rup-fab-badge" id="rupFabBadge">0</span>
</button>

<aside class="rup-panel" id="rupPanel" role="dialog" aria-label="Today's Reminders">
    <div class="rup-header">
        <div class="rup-header-top">
            <h6 class="rup-title">
                <i class="fi fi-rr-bell" style="font-size:14px;"></i>
                Today's Reminders
                <span class="rup-title-count" id="rupCount">0</span>
            </h6>
            <button type="button" class="rup-close" id="rupCloseBtn" aria-label="Close">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>
        <div class="rup-search">
            <i class="fi fi-rr-search"></i>
            <input type="text" id="rupSearchInput" placeholder="Search reminders..." autocomplete="off">
        </div>
    </div>
    <div class="rup-body" id="rupBody">
        <div class="rup-loading"><div class="rup-spinner"></div>Loading reminders...</div>
    </div>
</aside>

<script>
(function () {
    var RUP_TODAY_PATH   = '/leads/today-reminders';
    var RUP_PIPELINE_PATH = '/pipelines';

    var panel   = document.getElementById('rupPanel');
    var toggle  = document.getElementById('rupToggleBtn');
    var closeBtn = document.getElementById('rupCloseBtn');
    var body    = document.getElementById('rupBody');
    var search  = document.getElementById('rupSearchInput');
    var count   = document.getElementById('rupCount');
    var badge   = document.getElementById('rupFabBadge');

    var cache = [];
    var loaded = false;

    function openPanel() {
        panel.classList.add('is-open');
        if (!loaded) loadReminders();
        setTimeout(function () { search && search.focus(); }, 200);
    }
    function closePanel() { panel.classList.remove('is-open'); }
    function togglePanel() {
        if (panel.classList.contains('is-open')) closePanel(); else openPanel();
    }

    toggle.addEventListener('click', togglePanel);
    closeBtn.addEventListener('click', closePanel);
    document.addEventListener('click', function (e) {
        if (!panel.classList.contains('is-open')) return;
        if (panel.contains(e.target) || toggle.contains(e.target)) return;
        closePanel();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanel(); });

    function escapeHtml(s) {
        if (s == null) return '';
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function render(list) {
        if (!list.length) {
            body.innerHTML =
                '<div class="rup-empty">' +
                    '<div class="rup-empty-icon"><i class="fi fi-rr-bell"></i></div>' +
                    '<p class="rup-empty-text">No reminders for today</p>' +
                    '<p class="rup-empty-sub">You\'re all caught up!</p>' +
                '</div>';
            return;
        }
        var html = list.map(function (r) {
            var qs = '';
            if (r.pipeline_id) qs += 'pipeline_id=' + encodeURIComponent(r.pipeline_id) + '&';
            if (r.lead_id)     qs += 'lead_id='     + encodeURIComponent(r.lead_id) + '&';
            qs += 'open_tab=reminders';
            var href = RUP_PIPELINE_PATH + '?' + qs;
            return '<a href="' + href + '" class="rup-lead-card">' +
                '<div class="rup-card-icon"><i class="fi fi-rr-bell"></i></div>' +
                '<div class="rup-card-body">' +
                    '<span class="rup-card-contact">' + escapeHtml(r.contact_name || r.lead_title || 'Lead') + '</span>' +
                    '<span class="rup-card-time"><i class="fi fi-rr-clock-three" style="font-size:10px;margin-right:3px;"></i>' + escapeHtml(r.remind_at_human) + '</span>' +
                    (r.details ? '<span class="rup-card-details">' + escapeHtml(r.details) + '</span>' : '') +
                '</div>' +
            '</a>';
        }).join('');
        body.innerHTML = html;
    }

    function applyFilter() {
        var q = (search.value || '').trim().toLowerCase();
        if (!q) { render(cache); return; }
        render(cache.filter(function (r) {
            return (r.contact_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.lead_title   || '').toLowerCase().indexOf(q) !== -1 ||
                   (r.details      || '').toLowerCase().indexOf(q) !== -1;
        }));
    }
    search && search.addEventListener('input', applyFilter);

    function updateBadge(n) {
        count.textContent = n;
        badge.textContent = n > 99 ? '99+' : n;
        if (n > 0) {
            toggle.classList.add('has-reminders');
        } else {
            toggle.classList.remove('has-reminders');
            closePanel();
        }
    }

    function loadReminders() {
        body.innerHTML = '<div class="rup-loading"><div class="rup-spinner"></div>Loading...</div>';
        jQuery.ajax({
            url: RUP_TODAY_PATH,
            type: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function (data) {
                loaded = true;
                cache = (data && data.reminders) || [];
                updateBadge(cache.length);
                render(cache);
            },
            error: function () {
                body.innerHTML = '<div class="rup-empty"><p class="rup-empty-text">Unable to load reminders</p></div>';
            }
        });
    }

    loadReminders();
})();
</script>
