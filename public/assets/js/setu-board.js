/* SetuCRM v5: minimize and open pipeline stages. Each person's choice is kept per pipeline (all devices). */
(function () {
    'use strict';
    const B = window.SETU_BOARD;
    if (!B || !B.url) return;
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function boot() {
        const board = document.getElementById('kanbanBoard');
        if (!board) return;
        const pid = String(board.dataset.pipelineId || new URLSearchParams(location.search).get('pipeline_id') || '');
        if (!pid) return;
        let closed = new Set(((B.collapsed || {})[pid] || []).map(String));
        const cols = () => [...board.querySelectorAll('.kanban-col')].filter((c) => c.querySelector('.kanban-card-header[data-stage-id]'));
        const sid = (c) => c.querySelector('.kanban-card-header[data-stage-id]').dataset.stageId;
        const count = (c) => { const b = c.querySelector('.lead-count-badge'); return b ? parseInt(b.textContent, 10) || 0 : 0; };
        const name = (c) => (c.querySelector('.kanban-col-title') || {}).textContent || 'Stage';

        let t = null;
        function persist() {
            clearTimeout(t);
            t = setTimeout(() => {
                fetch(B.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ pipeline_id: pid, stages: [...closed] }) }).catch(() => {});
            }, 400);
        }
        function paint() {
            cols().forEach((c) => {
                const on = closed.has(sid(c));
                c.classList.toggle('sb-min', on);
                c.classList.remove('sb-peek');
                const strip = c.querySelector('.sb-strip');
                if (strip) {
                    strip.querySelector('.sb-strip-n').textContent = count(c);
                    strip.title = 'Open ' + name(c).trim() + ' (' + count(c) + ' leads)';
                }
                const btn = c.querySelector('.sb-toggle');
                if (btn) { btn.setAttribute('aria-expanded', String(!on)); btn.title = on ? 'Open stage' : 'Minimize stage'; }
            });
            const n = cols().filter((c) => closed.has(sid(c))).length;
            const tb = document.getElementById('sbStagesBtn');
            if (tb) tb.querySelector('.sb-n').textContent = n ? n + ' minimized' : 'Stages';
        }
        function set(stageId, min, save = true) {
            min ? closed.add(String(stageId)) : closed.delete(String(stageId));
            paint();
            if (save) persist();
        }

        // per column: a minimize button and the narrow strip shown when minimized
        cols().forEach((c) => {
            const head = c.querySelector('.kanban-card-header');
            const tt = head.querySelector('.kanban-col-title'); if (tt && !tt.title) tt.title = name(c).trim();
            const acts = head.querySelector('.kanban-col-actions') || head;
            if (!acts.querySelector('.sb-toggle')) {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'sb-toggle'; b.setAttribute('aria-label', 'Minimize ' + name(c).trim());
                b.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                b.addEventListener('click', (e) => { e.stopPropagation(); set(sid(c), !closed.has(sid(c))); });
                acts.insertBefore(b, acts.firstChild);
            }
            if (!c.querySelector('.sb-strip')) {
                const s = document.createElement('button');
                s.type = 'button'; s.className = 'sb-strip';
                s.innerHTML = '<span class="sb-strip-n"></span><span class="sb-strip-name">' + esc(name(c).trim()) + '</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                s.addEventListener('click', () => set(sid(c), false));
                (c.querySelector('.kanban-card') || c).appendChild(s);
            }
            // a card dragged over a minimized stage opens it for the drop (stays minimized afterwards)
            c.addEventListener('dragenter', () => { if (closed.has(sid(c))) c.classList.add('sb-peek'); });
            c.addEventListener('pointerenter', () => { if (closed.has(sid(c)) && document.querySelector('.sortable-drag, .sortable-fallback, .sortable-chosen')) c.classList.add('sb-peek'); });
            c.addEventListener('pointerleave', () => { if (!document.querySelector('.sortable-chosen')) c.classList.remove('sb-peek'); });
        });
        document.addEventListener('pointerup', () => setTimeout(() => board.querySelectorAll('.sb-peek').forEach((c) => c.classList.remove('sb-peek')), 300));
        document.addEventListener('dragend', () => setTimeout(() => board.querySelectorAll('.sb-peek').forEach((c) => c.classList.remove('sb-peek')), 300));

        // "Stages" control in the board's top bar
        const head = document.getElementById('pipelinePageHead');
        if (head && !document.getElementById('sbStagesBtn')) {
            const wrap = document.createElement('div');
            wrap.className = 'dropdown sb-stages';
            wrap.innerHTML = `<button type="button" class="btn btn-sm sb-stages-btn" id="sbStagesBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Open or minimize stages">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="4" width="4" height="16" rx="1.2" stroke="currentColor" stroke-width="2"/><rect x="10" y="4" width="4" height="16" rx="1.2" stroke="currentColor" stroke-width="2"/><path d="M18 4v16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <span class="sb-n">Stages</span></button>
                <div class="dropdown-menu dropdown-menu-end sb-menu"></div>`;
            const target = head.querySelector('.k-more, [data-action="pipeline-more"], .btn-pipeline-more') || null;
            const bar = target ? target.parentElement : (head.querySelector('.d-flex.flex-wrap.gap-2:last-child, .k-actions, .ms-auto') || head);
            target ? bar.insertBefore(wrap, target) : bar.appendChild(wrap);
            const menu = wrap.querySelector('.sb-menu');
            const renderMenu = () => {
                menu.innerHTML = '<div class="sb-menu-head">Show on the board</div>'
                    + cols().map((c) => `<label class="sb-row"><input type="checkbox" data-sb="${sid(c)}" ${closed.has(sid(c)) ? '' : 'checked'}><span>${esc(name(c).trim())}</span><small>${count(c)}</small></label>`).join('')
                    + '<div class="sb-menu-foot"><button type="button" data-sb-all>Open all</button><button type="button" data-sb-empty>Minimize empty</button><button type="button" data-sb-none>Minimize all</button></div>';
            };
            wrap.addEventListener('show.bs.dropdown', renderMenu);
            menu.addEventListener('change', (e) => { const i = e.target.closest('[data-sb]'); if (i) set(i.dataset.sb, !i.checked); });
            menu.addEventListener('click', (e) => {
                if (e.target.closest('[data-sb-all]')) closed = new Set();
                else if (e.target.closest('[data-sb-empty]')) cols().forEach((c) => { if (!count(c)) closed.add(sid(c)); });
                else if (e.target.closest('[data-sb-none]')) cols().forEach((c) => closed.add(sid(c)));
                else return;
                paint(); persist(); renderMenu();
            });
        }
        paint();
        // counts change as leads move or load
        new MutationObserver(() => { clearTimeout(boot._p); boot._p = setTimeout(paint, 200); }).observe(board, { subtree: true, characterData: true, childList: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();

/* ===================== board toolbar: minimize / open it, and move its buttons up into the top bar ===================== */
(function () {
    'use strict';
    const B = window.SETU_BOARD;
    if (!B || !B.toolbar_url) return;
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const toast = (m, icon) => { if (window.Swal) Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: m, timer: 2000, showConfirmButton: false }); };

    function boot() {
        const head = document.getElementById('pipelinePageHead');
        const top = document.querySelector('.app-header .app-header-end');
        if (!head || !top) return;
        const T = Object.assign({ min: false, dock: [] }, B.toolbar || {});
        const CONTROLS = {
            pipe: ['.k-pipe', 'Pipeline switch'], view: ['.view-toggle-group', 'Board / list'], export: ['#suiExportBtn', 'Export'],
            filter: ['#plFilterToggle', 'Filter'], more: ['.btn-group:has(> .fi-rr-menu-dots), .btn-group:has(.fi-rr-menu-dots)', 'More'],
            counter: ['#kCounter', 'Lead count'], automate: ['.k-automate', 'Automate'], newlead: ['.k-newlead', 'New lead'], stages: ['.sb-stages', 'Stages'],
        };
        const els = {};
        // some buttons are added by the page style's own script a moment later, so look again for a few seconds
        function bind() {
            Object.entries(CONTROLS).forEach(([k, [sel]]) => {
                if (els[k]) return;
                let el = null;
                try { el = head.querySelector(sel); } catch (e) { el = null; }
                if (!el || el.dataset.tb) return;
                els[k] = el;
                el.dataset.tb = k;
                const ph = document.createElement('span'); ph.className = 'tb-ph'; ph.hidden = true; ph.dataset.tbPh = k;
                el.parentNode.insertBefore(ph, el);
                el.setAttribute('draggable', 'true');
                if (wanted.includes(k) && typeof toDock === 'function') toDock(k, false);
            });
        }
        const wanted = (T.dock || []).slice();

        // the place in the top bar
        const dock = document.createElement('div');
        dock.className = 'tb-dock'; dock.setAttribute('aria-label', 'Board buttons in the top bar');
        dock.innerHTML = '<span class="tb-dock-hint">Drop here</span>';
        top.insertBefore(dock, top.firstChild);
        const open = document.createElement('button');
        open.type = 'button'; open.className = 'tb-open'; open.title = 'Show the board toolbar';
        open.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg> Toolbar';
        open.addEventListener('click', () => setMin(false));
        dock.appendChild(open);

        // minimize button at the end of the toolbar
        const min = document.createElement('button');
        min.type = 'button'; min.className = 'tb-min'; min.title = 'Minimize the toolbar (drag its buttons to the top bar to keep them)';
        min.setAttribute('aria-label', 'Minimize the toolbar');
        min.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 15l6-6 6 6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        min.addEventListener('click', () => setMin(true));
        head.appendChild(min);

        let t = null;
        const persist = () => {
            clearTimeout(t);
            t = setTimeout(() => fetch(B.toolbar_url, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ min: T.min, dock: T.dock }) }).catch(() => {}), 300);
        };
        const relayout = () => setTimeout(() => window.dispatchEvent(new Event('resize')), 30);
        function setMin(v, save = true) {
            T.min = v;
            document.body.classList.toggle('tb-is-min', v);
            open.hidden = !v;
            relayout();
            if (save) persist();
        }
        function toDock(k, save = true) {
            const el = els[k]; if (!el) return;
            el.classList.add('tb-docked');
            dock.insertBefore(el, open);
            if (!el.querySelector('.tb-back')) {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'tb-back'; b.title = 'Back to the board toolbar'; b.setAttribute('aria-label', b.title); b.textContent = '↩';
                b.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); back(k); toast('Back in the board toolbar.'); });
                el.appendChild(b);
            }
            if (!T.dock.includes(k)) T.dock.push(k);
            dock.classList.add('has-items');
            relayout();
            if (save) persist();
        }
        function back(k, save = true) {
            const el = els[k], ph = head.querySelector('[data-tb-ph="' + k + '"]');
            if (!el || !ph) return;
            el.classList.remove('tb-docked');
            const b = el.querySelector(':scope > .tb-back'); if (b) b.remove();
            ph.parentNode.insertBefore(el, ph.nextSibling);
            T.dock = T.dock.filter((x) => x !== k);
            dock.classList.toggle('has-items', T.dock.length > 0);
            relayout();
            if (save) persist();
        }

        // drag & drop between the toolbar and the top bar
        let drag = null;
        document.addEventListener('dragstart', (e) => {
            const el = e.target.closest && e.target.closest('[data-tb]');
            if (!el || (!head.contains(el) && !dock.contains(el))) return;
            drag = el.dataset.tb;
            e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'tb:' + drag);
            document.body.classList.add('tb-dragging');
        });
        document.addEventListener('dragend', () => { drag = null; document.body.classList.remove('tb-dragging'); dock.classList.remove('tb-over'); head.classList.remove('tb-over'); });
        dock.addEventListener('dragover', (e) => { if (drag) { e.preventDefault(); dock.classList.add('tb-over'); } });
        dock.addEventListener('dragleave', (e) => { if (!dock.contains(e.relatedTarget)) dock.classList.remove('tb-over'); });
        dock.addEventListener('drop', (e) => { if (!drag) return; e.preventDefault(); toDock(drag); toast('Added to the top bar. ↩ puts it back.'); });
        head.addEventListener('dragover', (e) => { if (drag && T.dock.includes(drag)) { e.preventDefault(); head.classList.add('tb-over'); } });
        head.addEventListener('dragleave', (e) => { if (!head.contains(e.relatedTarget)) head.classList.remove('tb-over'); });
        head.addEventListener('drop', (e) => { if (!drag || !T.dock.includes(drag)) return; e.preventDefault(); back(drag); toast('Back in the board toolbar.'); });

        T.dock = [];
        bind();
        let tries = 0;
        const again = setInterval(() => { bind(); if (++tries > 12 || Object.keys(els).length === Object.keys(CONTROLS).length) clearInterval(again); }, 400);
        setMin(!!T.min, false);
        window.SetuToolbar = { setMin, toDock, back };
    }
    // after the stages control exists
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 0)); else setTimeout(boot, 0);
})();
