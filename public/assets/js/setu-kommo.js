/* SetuCRM v3 — Kommo-exact layer (only when the Kommo style is on).
   Top bar: pipeline switcher, Automate, + New lead, "N leads: ₹X" counter.
   Search panel: Kommo's tags column with counts. Lead header: days in stage. */
(function () {
    'use strict';
    const root = document.documentElement;
    const isKommo = () => root.getAttribute('data-ui-style') === 'kommo';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const base = window.SETU_UI_BASE || '';
    const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });

    function topbar() {
        const head = document.getElementById('pipelinePageHead');
        if (!head || head.classList.contains('k-topbar') || !isKommo()) return;
        head.classList.add('k-topbar');
        const pid = new URLSearchParams(location.search).get('pipeline_id');

        // Pipeline switcher in place of the breadcrumb, grouped like the sidebar.
        const nav = head.querySelector('nav');
        if (nav) {
            let menu = '', current = 'Pipeline';
            const seen = new Set();
            document.querySelectorAll('#pagesTab a.menu-link[href*="pipeline_id"]').forEach((a) => {
                const id = new URL(a.href, location.href).searchParams.get('pipeline_id');
                if (seen.has(id)) return; seen.add(id);
                const name = a.textContent.trim();
                if (id === pid) current = name;
                const group = a.closest('ul') && a.closest('ul').closest('li') ? (a.closest('ul').closest('li').querySelector(':scope > a .menu-label, :scope > .menu-label') || {}).textContent : '';
                menu += `<li><a class="dropdown-item ${id === pid ? 'active' : ''}" href="${esc(a.href)}">${esc(name)}${group && group.trim() && group.trim() !== 'Pipeline' ? ` <small class="text-muted">· ${esc(group.trim())}</small>` : ''}</a></li>`;
            });
            nav.innerHTML = `<div class="dropdown k-pipe"><button class="k-pipe-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Switch pipeline">${esc(current)} <i class="fi fi-rr-angle-small-down"></i></button><ul class="dropdown-menu">${menu || '<li><span class="dropdown-item-text text-muted">No other pipelines</span></li>'}</ul></div>`;
        }

        const row = head.querySelector('.d-flex.align-items-center.gap-2') || head.lastElementChild;
        if (row && !row.querySelector('.k-newlead')) {
            row.insertAdjacentHTML('beforeend',
                `<span class="k-counter" id="kCounter" aria-live="polite"></span>`
                + (pid ? `<a class="k-btn k-btn-ghost k-automate" href="${base}/automation-overview?pipeline_id=${encodeURIComponent(pid)}" title="Pipeline automation"><i class="fi fi-rr-bolt"></i> Automate</a>` : '')
                + `<button type="button" class="k-btn k-btn-primary k-newlead"><i class="fi fi-rr-plus-small"></i> New lead</button>`);
            row.querySelector('.k-newlead').addEventListener('click', () => {
                const add = document.querySelector('.kanban-card-header .btn-col-add');
                if (add) add.click();
            });
        }
        const s = document.getElementById('pipelineSearchInput');
        if (s) s.placeholder = 'Search and filter';
        // One filter: the funnel opens the same search-and-filter panel as the search box (Kommo).
        // The older extra-filters panel (country, taluka, transport…) opens from "More contact filters" inside it.
        const ft = document.getElementById('plFilterToggle');
        if (ft && s) {
            ft.title = 'Search and filter';
            ft.addEventListener('click', (e) => {
                if (ft.dataset.passthrough || !isKommo()) return;
                const old = document.getElementById('plFilterPanel');
                if (old && old.offsetParent !== null) return;          // let it close the open extra-filters panel
                e.preventDefault(); e.stopImmediatePropagation();
                s.focus(); s.click();
            }, true);
        }
        // dropdowns escape the page's overflow clipping
        head.querySelectorAll('[data-bs-toggle="dropdown"]').forEach((b) => b.setAttribute('data-bs-popper-config', '{"strategy":"fixed"}'));
        counter();
    }

    /* "N leads: ₹X" — the sum of the column totals the board already shows. */
    function counter() {
        const el = document.getElementById('kCounter');
        if (!el) return;
        let n = 0, sum = 0;
        document.querySelectorAll('.kanban-card-header .sui-stage-total').forEach((t) => {
            const m = t.textContent.match(/(\d[\d,]*)\s+leads?/);
            if (m) n += parseInt(m[1].replace(/,/g, ''), 10);
            const b = t.querySelector('b');
            if (b) sum += parseFloat(b.textContent.replace(/[^\d.]/g, '')) || 0;
        });
        el.textContent = n + (n === 1 ? ' lead: ' : ' leads: ') + inr.format(sum);
    }

    /* Tags column in the search panel (Kommo lists every tag with its lead count). */
    function tagColumn() {
        const panel = document.getElementById('suiSearch');
        const sel = panel && panel.querySelector('select[name="x_tags"]');
        if (!panel || !sel || panel.querySelector('.sx-tagcol')) return;
        const col = document.createElement('div');
        col.className = 'sx-tagcol';
        col.innerHTML = `<div class="sx-tagcol-head"><span class="sx-tagcol-title">Tags</span>
            <span class="sx-toggle" role="group" aria-label="Tag match"><button type="button" data-tagmode="any" class="is-on">Any</button><button type="button" data-tagmode="all">All</button></span></div>
            <input type="search" placeholder="Find tags" aria-label="Find tags"><div class="sx-taglist"></div>
            <label class="sx-notags"><input type="checkbox" data-notags> Leads without tags</label>`;
        panel.appendChild(col);
        const list = col.querySelector('.sx-taglist');
        const opts = () => [...sel.options].sort((a, b) => (+b.dataset.count || 0) - (+a.dataset.count || 0));
        const paint = (q) => {
            q = (q || '').toLowerCase();
            const chosen = ($(sel).val() || []).map(String);
            list.innerHTML = opts().filter((o) => !q || o.textContent.toLowerCase().includes(q))
                .map((o) => `<button type="button" class="sx-tagbtn ${chosen.includes(o.value) ? 'is-on' : ''}" data-tag="${o.value}"><b>${esc(o.textContent.trim())}</b><span>${+o.dataset.count || 0}</span></button>`).join('')
                || '<div class="sx-empty">No tags</div>';
        };
        const $ = window.jQuery;
        paint('');
        col.querySelector('input[type=search]').addEventListener('input', (e) => paint(e.target.value));
        list.addEventListener('click', (e) => {
            const b = e.target.closest('[data-tag]'); if (!b) return;
            const v = ($(sel).val() || []).map(String);
            const i = v.indexOf(b.dataset.tag);
            if (i >= 0) v.splice(i, 1); else v.push(b.dataset.tag);
            $(sel).val(v).trigger('change');
            b.classList.toggle('is-on', i < 0);
        });
        // keep the column in step when the panel is reopened with a saved search
        new MutationObserver(() => { if (!panel.hidden) paint(col.querySelector('input[type=search]').value); }).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
        // "without tags" mirrors the hidden checkbox in the form
        const nt = panel.querySelector('input[name="x_no_tags"]');
        const mine = col.querySelector('[data-notags]');
        if (nt) { mine.checked = nt.checked; mine.addEventListener('change', () => { nt.checked = mine.checked; nt.dispatchEvent(new Event('change', { bubbles: true })); }); }
        // the any/all toggle: forward to the form's own toggle buttons
        col.querySelectorAll('[data-tagmode]').forEach((b) => b.addEventListener('click', () => {
            const twin = panel.querySelector('.sx-field-tags [data-tagmode="' + b.dataset.tagmode + '"]');
            if (twin) twin.click();
            col.querySelectorAll('[data-tagmode]').forEach((x) => x.classList.toggle('is-on', x === b));
        }));
    }

    /* "Initial contact (12 days)" in the lead header. */
    let ageFor = null;
    async function stageAge() {
        const id = window._currentLeadId;
        const name = document.querySelector('#leadPaneHeader .lc-stage-name');
        if (!id || !name || !isKommo()) return;
        const sel = document.getElementById('leadStageSelect');
        const key = id + ':' + (sel ? sel.value : '');
        if (ageFor === key && name.querySelector('.lc-stage-days')) return;
        ageFor = key;
        try {
            const d = await fetch(base + '/ui/leads/' + id + '/stage-age', { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json());
            if (String(window._currentLeadId) !== String(id)) return;
            let span = name.querySelector('.lc-stage-days');
            if (!span) { span = document.createElement('span'); span.className = 'lc-stage-days'; name.appendChild(span); }
            span.textContent = '(' + d.days + (d.days === 1 ? ' day' : ' days') + ')';
        } catch (e) { /* the header simply shows no age */ }
    }

    function boot() {
        topbar();
        tagColumn();
        const board = document.querySelector('.kanban-board-scroll');
        if (board) new MutationObserver(() => { clearTimeout(boot._t); boot._t = setTimeout(counter, 300); }).observe(board, { childList: true, subtree: true, characterData: true });
        setInterval(() => { if (document.body.classList.contains('lead-panel-open')) stageAge(); }, 1200);
        new MutationObserver(() => { if (isKommo()) topbar(); }).observe(root, { attributes: true, attributeFilter: ['data-ui-style'] });
    }
    window.addEventListener('load', () => setTimeout(boot, 50));
})();
