/* SetuCRM UI styles — small behaviours that CSS alone can't do.
   - Kommo-style column headers: "N leads: ₹X" per stage
   - Kommo-style lead panel header coloured like the lead's stage
   - Hide the rail tooltips while the rail shows labels */
(function () {
    'use strict';
    const root = document.documentElement;
    const isKommo = () => root.getAttribute('data-ui-style') === 'kommo';
    const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });

    /* ---------- stage totals ---------- */
    let totals = null, totalsFor = null, fetching = false;
    const pipelineId = () => new URLSearchParams(location.search).get('pipeline_id');

    async function loadTotals(force) {
        const pid = pipelineId();
        if (!pid || !document.querySelector('.kanban-card-header[data-stage-id]') || fetching) return;
        const sig = pid + JSON.stringify(window.SetuSearch ? window.SetuSearch.params() : {}) + ((document.getElementById('pipelineSearchInput') || {}).value || '');
        if (!force && totalsFor === sig && totals) return paintTotals();
        fetching = true;
        try {
            // Same filters as the board (search box + advanced search), so the ₹ total matches the cards.
            const extra = window.SetuSearch ? window.SetuSearch.params() : {};
            const term = (document.getElementById('pipelineSearchInput') || {}).value || '';
            const qs = (window.jQuery ? window.jQuery.param(Object.assign({ pipeline_id: pid, q: term.trim() }, extra)) : 'pipeline_id=' + encodeURIComponent(pid));
            const res = await fetch((window.SETU_UI_TOTALS_URL || '/ui/stage-totals') + '?' + qs,
                { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (res.ok) { totals = (await res.json()).stages || {}; totalsFor = sig; }
        } catch (e) { /* headers simply stay without totals */ }
        fetching = false;
        paintTotals();
    }

    function paintTotals() {
        if (!isKommo()) return;
        document.querySelectorAll('.kanban-card-header[data-stage-id]').forEach((h) => {
            const id = h.getAttribute('data-stage-id');
            const badge = h.querySelector('.lead-count-badge');
            const count = badge ? parseInt(badge.textContent.trim(), 10) || 0 : ((totals && totals[id] && totals[id].leads) || 0);
            const sum = totals && totals[id] ? Number(totals[id].total) || 0 : 0;
            let el = h.querySelector('.sui-stage-total');
            if (!el) { el = document.createElement('div'); el.className = 'sui-stage-total'; h.appendChild(el); }
            const html = `${count} lead${count === 1 ? '' : 's'}: <b>${inr.format(sum)}</b>`;
            if (el.innerHTML !== html) el.innerHTML = html;
        });
    }

    /* ---------- lead panel header in the stage colour ---------- */
    function stageColour(stageId) {
        const header = stageId && document.querySelector(`.kanban-card-header[data-stage-id="${CSS.escape(String(stageId))}"]`);
        const col = header && header.closest('.kanban-col');
        return col ? getComputedStyle(col).getPropertyValue('--sui-stage').trim() : '';
    }

    function paintLeadHeader() {
        const head = document.getElementById('leadPaneHeader');
        if (!head) return;
        const sel = document.getElementById('leadStageSelect');
        const colour = isKommo() && sel ? stageColour(sel.value) : '';
        if (colour) {
            head.style.setProperty('--sui-lead-stage', colour);
            head.classList.add('sui-light');
        } else {
            head.style.removeProperty('--sui-lead-stage');
            head.classList.remove('sui-light');
        }
    }

    /* ---------- rail tooltips ---------- */
    function markRailTips(e) {
        const li = e.target.closest && e.target.closest('.app-navbar-tabs .nav-item[data-bs-toggle="tooltip"]');
        if (!li) return;
        setTimeout(() => {
            const id = li.getAttribute('aria-describedby');
            const tip = id && document.getElementById(id);
            if (tip) tip.classList.add('sui-rail-tip');
        }, 0);
    }

    /* ---------- "Find in menu" box in the side panel (Kommo-style) ---------- */
    function navSearch() {
        const brand = document.querySelector('.app-tab-content .app-side-brands');
        if (!brand || document.querySelector('.sui-nav-search')) return;
        const box = document.createElement('div');
        box.className = 'sui-nav-search';
        box.innerHTML = '<input type="search" placeholder="Find in menu" aria-label="Find in menu" autocomplete="off">';
        brand.insertAdjacentElement('afterend', box);
        const input = box.querySelector('input');
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            const pane = document.querySelector('#appMenubarTabsContent .tab-pane.active') || document.querySelector('#appMenubarTabsContent .tab-pane.show');
            if (!pane) return;
            let anyShown = false, lastHeading = null, headingHas = false;
            const flush = () => { if (lastHeading) lastHeading.style.display = (headingHas || !q) ? '' : 'none'; };
            pane.querySelectorAll(':scope li').forEach((li) => {
                if (li.classList.contains('menu-heading')) { flush(); lastHeading = li; headingHas = false; return; }
                const link = li.querySelector(':scope > .menu-link, :scope > a');
                if (!link || li.id === 'addPipelineForm' || li.classList.contains('d-none')) return;
                const hit = !q || link.textContent.toLowerCase().includes(q);
                li.style.display = hit ? '' : 'none';
                if (hit) { headingHas = true; anyShown = true; }
            });
            flush();
            let empty = pane.querySelector('.sui-nav-empty');
            if (!anyShown && q) {
                if (!empty) { empty = document.createElement('div'); empty.className = 'sui-nav-empty'; pane.appendChild(empty); }
                empty.textContent = `Nothing in this menu matches "${input.value.trim()}".`;
            } else if (empty) empty.remove();
        });
        // a new tab clears the search
        document.querySelectorAll('.app-navbar-tabs [data-bs-toggle="tab"]').forEach((t) => t.addEventListener('shown.bs.tab', () => { if (input.value) { input.value = ''; input.dispatchEvent(new Event('input')); } }));
    }

    /* ---------- Leads → Excel ---------- */
    function postExport(ids) {
        const url = window.SETU_UI_EXPORT_URL;
        if (!url || !ids.length) return;
        const form = document.createElement('form');
        form.method = 'POST'; form.action = url; form.style.display = 'none';
        const token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        form.innerHTML = `<input name="_token" value="${token}"><input name="ids" value="${ids.join(',')}">`;
        document.body.appendChild(form); form.submit(); form.remove();
    }
    function exportButtons() {
        const listBtn = document.getElementById('btnListView');
        const legacy = document.getElementById('plExportBtn');
        if (listBtn && legacy && !document.getElementById('suiExportBtn')) {
            const b = document.createElement('button');
            b.type = 'button'; b.id = 'suiExportBtn'; b.className = 'sui-export-btn ms-2';
            b.title = 'Download the leads that match the current filters as an Excel file';
            b.innerHTML = '<i class="fi fi-rr-file-download"></i> Export';
            const group = listBtn.parentElement;
            group.insertAdjacentElement('afterend', b);
            b.addEventListener('click', () => legacy.click());   // SetuCRM's filtered-ids flow, now writing .xlsx
        }
        const del = document.getElementById('lvBtnDelete');
        if (del && !document.getElementById('lvBtnExport')) {
            const b = document.createElement('button');
            b.type = 'button'; b.id = 'lvBtnExport'; b.className = 'lv-bulk-btn lv-bulk-export';
            b.innerHTML = '<i class="fi fi-rr-file-download"></i> Export';
            b.title = 'Download the selected leads as an Excel file';
            del.insertAdjacentElement('beforebegin', b);
            b.addEventListener('click', () => {
                const ids = [...document.querySelectorAll('.lv-row-check:checked')]
                    .map((c) => (c.closest('[data-lead-id]') || {}).dataset?.leadId || c.value).filter(Boolean);
                postExport(ids);
            });
        }
    }

    /* ---------- wiring ---------- */
    let debounce = null;
    const refreshSoon = () => { clearTimeout(debounce); debounce = setTimeout(() => { loadTotals(true); paintLeadHeader(); }, 600); };

    document.addEventListener('DOMContentLoaded', () => {
        loadTotals(true);
        paintLeadHeader();
        navSearch();
        exportButtons();
        // full lead name on hover where the list cuts it short
        document.addEventListener('mouseover', (e) => {
            const n = e.target.closest && e.target.closest('#pipelineDataTable .lv-open-lead');
            if (n && !n.title && n.scrollWidth > n.clientWidth) n.title = n.textContent.trim();
        });
        document.addEventListener('mouseover', markRailTips, true);

        // Board re-renders (drag between stages, filters, load more) and panel opening.
        const board = document.querySelector('.kanban-board-scroll');
        if (board) new MutationObserver((muts) => {
            if (muts.some((m) => m.target.closest && !m.target.closest('.kanban-card-header'))) refreshSoon();
        }).observe(board, { childList: true, subtree: true });
        if (window.jQuery) jQuery(document).on('change', '#leadStageSelect', paintLeadHeader);
        new MutationObserver(paintLeadHeader).observe(document.body, { attributes: true, attributeFilter: ['class'] });
        setInterval(() => { if (!document.hidden && document.body.classList.contains('lead-panel-open')) paintLeadHeader(); }, 1500);
        setInterval(() => { if (!document.hidden) loadTotals(true); }, 60000);
        document.addEventListener('setu:search-applied', () => setTimeout(() => loadTotals(true), 400));

    /* ---------- smart sidebar ----------
       Rail only by default; hovering (or clicking) a rail icon slides that section's
       menu out over the page. The pin button, or SetuCRM's own « button, keeps it docked. */
    (function smartSidebar() {
        const aside = document.getElementById('appMenubar');
        const panel = aside && aside.querySelector('.app-tab-content');
        if (!aside || !panel) return;
        const KEY = 'setu_sidebar_pinned';
        const read = () => { try { return localStorage.getItem(KEY); } catch (e) { return null; } };
        const write = (v) => { try { localStorage.setItem(KEY, v); } catch (e) { /* private mode */ } };
        const setMode = (pinned) => root.setAttribute('data-app-sidebar', pinned ? 'full' : 'mini');
        const pinnedPref = () => read() === '1';
        // SetuCRM's appSettings.js forces "full" on DOMContentLoaded; apply the user's choice after it.
        const applyPref = () => { if (window.innerWidth >= 1191) setMode(pinnedPref()); };
        applyPref();
        window.addEventListener('load', () => setTimeout(applyPref, 0));

        const brand = panel.querySelector('.app-side-brands');
        if (brand && !brand.querySelector('.sui-pin')) {
            const pin = document.createElement('button');
            pin.type = 'button';
            pin.className = 'sui-pin';
            pin.innerHTML = '<i class="fi fi-rr-thumbtack"></i>';
            const label = () => { const on = root.getAttribute('data-app-sidebar') === 'full'; pin.title = on ? 'Unpin menu (show it on hover)' : 'Keep menu open'; pin.setAttribute('aria-pressed', on); };
            label();
            pin.addEventListener('click', () => {
                const pinned = root.getAttribute('data-app-sidebar') !== 'full';
                write(pinned ? '1' : '0');
                setMode(pinned);
                root.classList.remove('sui-peek');
                label();
            });
            new MutationObserver(label).observe(root, { attributes: true, attributeFilter: ['data-app-sidebar'] });
            brand.appendChild(pin);
        }
        // SetuCRM's own « button: remember what the user chose.
        document.addEventListener('click', (e) => {
            if (e.target.closest('.app-toggler')) setTimeout(() => { write(root.getAttribute('data-app-sidebar') === 'full' ? '1' : '0'); root.classList.remove('sui-peek'); }, 0);
        });

        const homePane = panel.querySelector('.tab-pane.active');
        const homeLink = homePane && aside.querySelector('.app-navbar-tabs [href="#' + homePane.id + '"]');
        let openT = null, closeT = null;
        const isMini = () => String(root.getAttribute('data-app-sidebar') || '').startsWith('mini');
        const show = (link) => {
            clearTimeout(closeT);
            if (window.bootstrap && link) bootstrap.Tab.getOrCreateInstance(link).show();
            root.classList.add('sui-peek');
        };
        const hide = () => {
            root.classList.remove('sui-peek');
            // put the current page's section back once the menu has slid away
            setTimeout(() => { if (!root.classList.contains('sui-peek') && homeLink && window.bootstrap) bootstrap.Tab.getOrCreateInstance(homeLink).show(); }, 200);
        };
        aside.querySelectorAll('.app-navbar-tabs .menu-link[data-bs-toggle="tab"]').forEach((link) => {
            link.addEventListener('mouseenter', () => { if (!isMini()) return; clearTimeout(openT); openT = setTimeout(() => show(link), 90); });
            // SetuCRM docks the menu when a rail icon is clicked; in smart mode keep it as a flyout instead.
            link.addEventListener('click', () => { if (!pinnedPref()) setTimeout(() => { setMode(false); show(link); }, 0); });
            link.addEventListener('mouseleave', () => clearTimeout(openT));
        });
        aside.addEventListener('mouseleave', () => { clearTimeout(openT); if (root.classList.contains('sui-peek')) closeT = setTimeout(hide, 280); });
        panel.addEventListener('mouseenter', () => clearTimeout(closeT));
        aside.addEventListener('focusin', (e) => { if (isMini() && panel.contains(e.target)) root.classList.add('sui-peek'); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && root.classList.contains('sui-peek')) hide(); });
        document.addEventListener('mousedown', (e) => { if (root.classList.contains('sui-peek') && !aside.contains(e.target)) hide(); });
    })();
    });

    // Switching style live (UI Style picker) repaints straight away.
    new MutationObserver(() => { paintTotals(); paintLeadHeader(); })
        .observe(root, { attributes: true, attributeFilter: ['data-ui-style'] });
})();
