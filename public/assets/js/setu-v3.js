/* SetuCRM v3 — app frame for every page: zoom and full-screen tools in the header, browser toolbar colour,
   stage colour codes (board, lead header, list), full-screen windows, drag-to-scroll board. */
(function () {
    'use strict';
    const root = document.documentElement;
    const base = window.SETU_UI_BASE || '';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const store = {
        get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
        set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode: not remembered */ } },
    };

    /* ================================================================ zoom */
    const STEPS = [0.7, 0.75, 0.8, 0.85, 0.9, 1, 1.1, 1.2, 1.3];
    let zoom = parseFloat(store.get('setu_zoom')) || 1;
    if (!STEPS.includes(zoom)) zoom = 1;

    // CSS zoom does not rescale vh/vw, so full-height areas (board, lead window, chats) would end short.
    // Every same-origin rule that uses vh/vw gets a twin that divides by the zoom.
    let vhSheetBuilt = false;
    function buildVhSheet() {
        if (vhSheetBuilt) return;
        vhSheetBuilt = true;
        const fix = (v) => v.replace(/(-?\d*\.?\d+)(d|s|l)?(vh|vw)\b/g, (m) => `calc(${m} / var(--v3-z, 1))`);
        const out = [];
        const walk = (rules, wrapOpen, wrapClose) => {
            for (const r of rules) {
                if (r.media && r.cssRules) { walk(r.cssRules, wrapOpen + '@media ' + r.media.mediaText + '{', wrapClose + '}'); continue; }
                if (r.cssRules && !r.selectorText) continue;
                if (!r.selectorText || !/v[hw]\b/.test(r.style.cssText) || r.selectorText.includes('::')) continue;
                if (/^\s*(html|:root)/.test(r.selectorText)) continue;
                const decl = [];
                for (let i = 0; i < r.style.length; i++) {
                    const p = r.style[i]; const v = r.style.getPropertyValue(p);
                    if (/v[hw]\b/.test(v)) decl.push(`${p}:${fix(v)}${r.style.getPropertyPriority(p) ? ' !important' : ''}`);
                }
                if (decl.length) out.push(`${wrapOpen}html[data-v3-zoom] :is(${r.selectorText}){${decl.join(';')}}${wrapClose}`);
            }
        };
        for (const sh of document.styleSheets) {
            let rules; try { rules = sh.cssRules; } catch (e) { continue; }   // CDN sheets: not readable, none size by vh
            if (sh.ownerNode && sh.ownerNode.id === 'v3-vh') continue;
            walk(rules, '', '');
        }
        const el = document.createElement('style');
        el.id = 'v3-vh';
        el.textContent = out.join('\n');
        document.head.appendChild(el);
    }
    function fixInlineVh() {
        document.querySelectorAll('[style*="vh"], [style*="vw"], [data-v3-style]').forEach((el) => {
            if (!el.hasAttribute('data-v3-style')) el.setAttribute('data-v3-style', el.getAttribute('style'));
            const orig = el.getAttribute('data-v3-style');
            el.setAttribute('style', zoom === 1 ? orig : orig.replace(/(-?\d*\.?\d+)(vh|vw)\b/g, (m) => `calc(${m} / ${zoom})`));
        });
    }

    function applyZoom(z, save) {
        zoom = z;
        if (z === 1) { root.style.zoom = ''; root.removeAttribute('data-v3-zoom'); }
        else { buildVhSheet(); root.style.zoom = String(z); root.setAttribute('data-v3-zoom', ''); }
        root.style.setProperty('--v3-z', String(z));
        fixInlineVh();
        if (save) store.set('setu_zoom', String(z));
        const val = document.querySelector('.v3-zoom-val');
        if (val) val.textContent = Math.round(z * 100) + '%';
        window.dispatchEvent(new Event('resize'));
    }
    function stepZoom(dir) {
        const i = STEPS.indexOf(zoom);
        const n = STEPS[Math.min(STEPS.length - 1, Math.max(0, i + dir))];
        if (n !== zoom) applyZoom(n, true);
    }

    /* ========================================================= full screen */
    const fsEl = () => document.fullscreenElement || document.webkitFullscreenElement;
    function toggleFullscreen() {
        if (fsEl()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
        else {
            const req = root.requestFullscreen || root.webkitRequestFullscreen;
            if (req) req.call(root).catch(() => {});
        }
    }
    function paintFs() {
        const b = document.querySelector('.v3-fs');
        if (!b) return;
        const on = !!fsEl();
        b.innerHTML = on ? '<i class="fi fi-rr-compress"></i>' : '<i class="fi fi-rr-expand"></i>';
        b.title = on ? 'Exit full screen (F11)' : 'Full screen';
        b.setAttribute('aria-label', b.title);
    }

    /* ============================================================ header */
    function headerTools() {
        const end = document.querySelector('.app-header .app-header-end');
        if (!end || end.querySelector('.v3-tools')) return;
        const box = document.createElement('div');
        box.className = 'v3-tools';
        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', 'Zoom and full screen');
        box.innerHTML = '<button type="button" class="v3-zoom-out" title="Zoom out (Ctrl −)" aria-label="Zoom out"><i class="fi fi-rr-minus-small"></i></button>'
            + '<button type="button" class="v3-zoom-val" title="Reset zoom to 100%" aria-label="Reset zoom">100%</button>'
            + '<button type="button" class="v3-zoom-in" title="Zoom in (Ctrl +)" aria-label="Zoom in"><i class="fi fi-rr-plus-small"></i></button>'
            + '<span class="v3-sep" aria-hidden="true"></span>'
            + '<button type="button" class="v3-fs"></button>'
            + '<span class="v3-sep" aria-hidden="true"></span>'
            + '<div class="dropdown v3-recent"><button type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Recently opened leads" aria-label="Recently opened leads"><i class="fi fi-rr-time-past"></i></button>'
            + '<div class="dropdown-menu dropdown-menu-end v3-recent-menu"></div></div>'
            + '<button type="button" class="v3-keys" title="Keyboard shortcuts (?)" aria-label="Keyboard shortcuts"><i class="fi fi-rr-keyboard"></i></button>';
        end.insertBefore(box, end.firstChild);
        box.querySelector('.v3-zoom-out').addEventListener('click', () => stepZoom(-1));
        box.querySelector('.v3-zoom-in').addEventListener('click', () => stepZoom(1));
        box.querySelector('.v3-zoom-val').addEventListener('click', () => applyZoom(1, true));
        box.querySelector('.v3-fs').addEventListener('click', toggleFullscreen);
        box.querySelector('.v3-keys').addEventListener('click', showKeys);
        box.querySelector('.v3-recent [data-bs-toggle]').addEventListener('click', paintRecent);
        box.querySelector('.v3-zoom-val').textContent = Math.round(zoom * 100) + '%';
        paintFs();
        document.addEventListener('fullscreenchange', paintFs);
        document.addEventListener('webkitfullscreenchange', paintFs);
    }

    // Browser toolbar takes the page colour, so the floating header reads as its own bar.
    function themeColour() {
        let m = document.querySelector('meta[name="theme-color"]');
        if (!m) { m = document.createElement('meta'); m.name = 'theme-color'; document.head.appendChild(m); }
        const bg = getComputedStyle(document.body).backgroundColor;
        if (bg && m.content !== bg) m.content = bg;
    }

    /* ===================================================== stage colours */
    const PALETTE = ['#98CBFF', '#FFF19C', '#FFD28F', '#FFC2C2', '#D4F39E', '#A8ECD2', '#DCCDFF', '#FFCDEB', '#BFE6FF', '#F1E2BB', '#BFF0EC', '#DFE3E8',
                     '#3D8AF7', '#2FB67C', '#F2994A', '#EB5757', '#9B51E0', '#5B6B7C'];
    let colours = {};
    const pipelineId = () => { const s = document.getElementById('suiSearch'); return s ? s.dataset.pipeline : new URLSearchParams(location.search).get('pipeline_id'); };
    const canEdit = () => { const s = document.getElementById('suiSearch'); return s && s.dataset.canCards === '1'; };

    function paintStages() {
        const names = {};
        document.querySelectorAll('.kanban-card-header[data-stage-id]').forEach((h) => {
            const id = h.dataset.stageId; const col = h.closest('.kanban-col'); if (!col) return;
            const c = colours[id];
            if (c) { col.style.setProperty('--sui-stage', c); col.classList.add('v3-colored'); }
            else { col.style.removeProperty('--sui-stage'); col.classList.remove('v3-colored'); }
            const t = h.querySelector('.kanban-col-title');
            if (t) {
                names[t.textContent.trim().toLowerCase()] = getComputedStyle(col).getPropertyValue('--sui-stage').trim() || c || '';
                if (canEdit() && !h.querySelector('.v3-swatch-btn')) {
                    const b = document.createElement('button');
                    b.type = 'button'; b.className = 'v3-swatch-btn'; b.dataset.stage = id;
                    b.title = 'Stage colour'; b.setAttribute('aria-label', 'Stage colour for ' + t.textContent.trim());
                    t.insertBefore(b, t.firstChild);
                }
                const menu = h.querySelector('.dropdown-menu');
                if (canEdit() && menu && !menu.querySelector('.v3-colour-item')) {
                    menu.insertAdjacentHTML('afterbegin', `<li><a class="dropdown-item v3-colour-item" href="javascript:void(0);" data-stage="${id}"><i class="fi fi-rr-palette me-2"></i>Colour code</a></li>`);
                }
            }
        });
        paintListBadges(names);
        // lead header follows (setu-ui.js reads --sui-stage from the column)
        const head = document.getElementById('leadPaneHeader');
        const sel = document.getElementById('leadStageSelect');
        if (head && sel && colours[sel.value]) { head.style.setProperty('--sui-lead-stage', colours[sel.value]); }
    }
    let stageNames = {};
    function paintListBadges(names) {
        if (names) stageNames = names;
        document.querySelectorAll('.lv-stage-badge').forEach((b) => {
            const c = stageNames[b.textContent.trim().toLowerCase()];
            if (c) { b.style.setProperty('--sui-stage', c); b.classList.add('v3-colored'); }
        });
    }

    async function loadColours() {
        const pid = pipelineId();
        if (!pid || !document.querySelector('.kanban-card-header[data-stage-id]')) return;
        try {
            const d = await fetch(`${base}/ui/pipelines/${encodeURIComponent(pid)}/stage-colors`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json());
            colours = d.colors || {};
        } catch (e) { colours = {}; }
        paintStages();
    }

    function closePalette() { const p = document.querySelector('.v3-palette'); if (p) p.remove(); }
    function openPalette(stageId, anchor) {
        closePalette();
        const cur = (colours[stageId] || '').toUpperCase();
        const head = document.querySelector(`.kanban-card-header[data-stage-id="${CSS.escape(stageId)}"]`);
        const name = head ? head.querySelector('.kanban-col-title').textContent.trim() : 'Stage';
        const p = document.createElement('div');
        p.className = 'v3-palette'; p.setAttribute('role', 'dialog'); p.setAttribute('aria-label', 'Stage colour');
        p.innerHTML = `<div class="v3-palette-title">Colour for ${name.replace(/[<>&]/g, '')}</div>`
            + `<div class="v3-palette-grid">${PALETTE.map((c) => `<button type="button" data-c="${c}" style="background:${c}" class="${c === cur ? 'is-on' : ''}" aria-label="${c}"></button>`).join('')}</div>`
            + `<div class="v3-palette-foot"><label class="d-flex align-items-center gap-2 mb-0">Custom <input type="color" value="${cur || '#3D8AF7'}"></label><button type="button" data-reset>Default</button></div>`;
        document.body.appendChild(p);
        const r = anchor.getBoundingClientRect();
        const z = zoom || 1;
        // the page is zoomed, so screen pixels are divided back into page pixels
        p.style.left = Math.max(8, Math.min(r.left / z, innerWidth / z - 244)) + 'px';
        p.style.top = Math.min(r.bottom / z + 6, innerHeight / z - 200) + 'px';
        const save = async (c) => {
            colours[stageId] = c || undefined; if (!c) delete colours[stageId];
            paintStages(); closePalette();
            try {
                const res = await fetch(`${base}/ui/stages/${encodeURIComponent(stageId)}/color`, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ color: c || null }),
                });
                if (!res.ok) throw new Error(res.status);
            } catch (e) { loadColours(); if (window.Swal) Swal.fire({ icon: 'error', title: 'Colour not saved', text: 'Check your connection and try again.', timer: 2500, showConfirmButton: false }); }
        };
        p.addEventListener('click', (e) => {
            const b = e.target.closest('[data-c]'); if (b) save(b.dataset.c);
            if (e.target.closest('[data-reset]')) save(null);
        });
        p.querySelector('input[type=color]').addEventListener('change', (e) => save(e.target.value.toUpperCase()));
        setTimeout(() => document.addEventListener('mousedown', function off(e) {
            if (!e.target.closest('.v3-palette')) { closePalette(); document.removeEventListener('mousedown', off); }
        }), 0);
    }
    document.addEventListener('click', (e) => {
        const b = e.target.closest('.v3-swatch-btn, .v3-colour-item');
        if (!b) return;
        e.preventDefault(); e.stopPropagation();
        openPalette(b.dataset.stage, b.classList.contains('v3-colour-item') ? b.closest('.kanban-card-header') : b);
    }, true);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePalette(); });

    /* ================================================== full-screen windows */
    function markModal(m) {
        if (!m || m.classList.contains('v3-full') || m.classList.contains('v3-keep-small')) return;
        const d = m.querySelector('.modal-dialog');
        if (!d || d.classList.contains('modal-sm')) return;
        m.classList.add('v3-full');
    }
    document.addEventListener('show.bs.modal', (e) => markModal(e.target));

    /* ======================================= board: drag the background to scroll */
    function dragScroll() {
        const board = document.querySelector('.kanban-board-scroll');
        if (!board || board.dataset.v3drag) return;
        board.dataset.v3drag = '1';
        let sx = 0, sl = 0, on = false, moved = false;
        board.addEventListener('mousedown', (e) => {
            if (e.button !== 0 || e.target.closest('.lead-mini-card, button, a, input, select, textarea, label, .dropdown-menu, .kanban-card-header')) return;
            on = true; moved = false; sx = e.clientX; sl = board.scrollLeft;
        });
        window.addEventListener('mousemove', (e) => {
            if (!on) return;
            const dx = e.clientX - sx;
            if (!moved && Math.abs(dx) < 4) return;
            moved = true; board.classList.add('v3-grab');
            board.scrollLeft = sl - dx / (zoom || 1);
        });
        window.addEventListener('mouseup', () => { on = false; board.classList.remove('v3-grab'); });
    }

    /* ===================================================== recent leads */
    const esc = (t) => String(t == null ? '' : t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    function recentList() { try { return JSON.parse(store.get('setu_recent_leads') || '[]'); } catch (e) { return []; } }
    function trackRecent() {
        const id = window._currentLeadId;
        if (!id || !document.body.classList.contains('lead-panel-open')) return;
        const t = document.querySelector('#leadPaneHeader .lead-title-input');
        const title = (t && (t.value || t.textContent) || '').trim();
        if (!title) return;
        const stage = document.getElementById('leadStageSelect');
        const stageName = stage && stage.selectedOptions[0] ? stage.selectedOptions[0].textContent.trim() : '';
        let list = recentList();
        if (list[0] && String(list[0].id) === String(id) && list[0].title === title && list[0].stage === stageName) return;
        list = [{ id: String(id), title, stage: stageName, t: Date.now() }].concat(list.filter((x) => String(x.id) !== String(id))).slice(0, 12);
        store.set('setu_recent_leads', JSON.stringify(list));
    }
    function paintRecent() {
        const menu = document.querySelector('.v3-recent-menu');
        if (!menu) return;
        const list = recentList();
        menu.innerHTML = '<h6 class="dropdown-header">Recently opened leads</h6>' + (list.length
            ? list.map((x) => `<a class="dropdown-item" href="${base}/pipelines?lead_id=${encodeURIComponent(x.id)}"><span class="v3-recent-title">${esc(x.title)}</span><small>${esc(x.stage || '')}${x.stage ? ' · ' : ''}${timeAgo(x.t)}</small></a>`).join('')
            : '<span class="dropdown-item-text text-muted small">Leads you open show here.</span>');
    }
    function timeAgo(t) {
        const m = Math.round((Date.now() - t) / 60000);
        if (m < 1) return 'just now'; if (m < 60) return m + ' min ago';
        const h = Math.round(m / 60); if (h < 24) return h + ' h ago';
        return Math.round(h / 24) + ' d ago';
    }

    /* ================================================== keyboard shortcuts */
    const KEYS = [['/', 'Search and filter leads'], ['N', 'New lead (first stage)'], ['F', 'Full screen on / off'], ['Ctrl +  /  Ctrl −', 'Zoom in / out'], ['Ctrl 0', 'Zoom back to 100%'], ['Esc', 'Close the open window'], ['?', 'This list']];
    function showKeys() {
        const html = '<table class="v3-keys-table">' + KEYS.map(([k, d]) => `<tr><td><kbd>${esc(k)}</kbd></td><td>${esc(d)}</td></tr>`).join('') + '</table>';
        if (window.Swal) Swal.fire({ title: 'Keyboard shortcuts', html, showConfirmButton: false, showCloseButton: true, width: 420 });
    }
    const typing = (e) => e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"], .note-editable, .swal2-container');
    document.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey || typing(e) || document.querySelector('.modal.show')) return;
        if (e.key === '/') { const s = document.getElementById('pipelineSearchInput'); if (s) { e.preventDefault(); s.focus(); s.click(); } }
        else if (e.key === 'n' || e.key === 'N') { const add = document.querySelector('.kanban-card-header .btn-col-add'); if (add && !document.body.classList.contains('lead-panel-open')) { e.preventDefault(); add.click(); } }
        else if (e.key === 'f' || e.key === 'F') { e.preventDefault(); toggleFullscreen(); }
        else if (e.key === '?') { e.preventDefault(); showKeys(); }
    });

    /* ============================================================== boot */
    if (zoom !== 1) applyZoom(zoom, false);
    function boot() {
        headerTools();
        themeColour();
        document.querySelectorAll('.modal').forEach(markModal);
        new MutationObserver(themeColour).observe(root, { attributes: true, attributeFilter: ['data-bs-theme', 'data-ui-style'] });
        dragScroll();
        loadColours();
        // the list view and lazy columns re-render: keep colours on new badges
        const list = document.querySelector('.list-view-table, #listViewContainer');
        new MutationObserver(() => { clearTimeout(boot._t); boot._t = setTimeout(() => { paintListBadges(); if (Object.keys(colours).length) paintStages(); }, 150); })
            .observe(list ? list.parentElement : document.body, { childList: true, subtree: true });
        setInterval(trackRecent, 1500);
        setInterval(() => {   // lead header: re-apply after SetuCRM repaints it on stage change
            const head = document.getElementById('leadPaneHeader'); const sel = document.getElementById('leadStageSelect');
            if (head && sel && colours[sel.value] && document.body.classList.contains('lead-panel-open')) head.style.setProperty('--sui-lead-stage', colours[sel.value]);
        }, 800);
        setTimeout(fixInlineVh, 1500);
    }
    // Ctrl/Cmd + and − zoom the app instead of the browser, so the board fits the bar
    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
        if (e.key === '=' || e.key === '+') { e.preventDefault(); stepZoom(1); }
        else if (e.key === '-') { e.preventDefault(); stepZoom(-1); }
        else if (e.key === '0') { e.preventDefault(); applyZoom(1, true); }
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
