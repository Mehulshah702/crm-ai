/* SetuCRM v5: Customize menu. Built from the menu itself, so every section and item that exists can be moved or hidden. */
(function () {
    'use strict';
    const L = window.SETU_MENU;
    if (!L) return;
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toast = (m, icon) => { if (window.Swal) Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: m, timer: 2600, showConfirmButton: false }); };

    /* what the menu holds right now (in its server order, before hiding) */
    function readMenu() {
        const secs = [];
        document.querySelectorAll('#appMenubarTabs [data-menu-sec]').forEach((li) => {
            const key = li.dataset.menuSec;
            const pane = document.querySelector('#appMenubarTabsContent [data-menu-sec="' + key + '"]');
            const items = [];
            let group = '';
            if (pane) pane.querySelectorAll('.side-menubar > li').forEach((it) => {
                if (it.classList.contains('menu-heading')) { group = (it.textContent || '').trim(); return; }
                if (!it.dataset.menuItem || it.dataset.menuMoved) return;
                const label = (it.querySelector('.menu-label') || it).textContent.trim();
                items.push({ key: it.dataset.menuItem, label, group, fixed: !!it.dataset.menuFixed });
            });
            secs.push({ key, label: li.dataset.bsTitle || li.getAttribute('data-bs-original-title') || key, fixed: !!li.dataset.menuFixed, items });
        });
        return secs;
    }

    let el = null, state = null;
    function open() {
        const all = readMenu();
        document.querySelectorAll('#appMenubarTabsContent [data-menu-moved]').forEach((it) => {
            const home = all.find((s) => s.key === it.dataset.menuHome);
            if (home) home.items.push({ key: it.dataset.menuItem, label: (it.querySelector('.menu-label') || it).textContent.trim(), group: 'Moved to ' + (all.find((s) => s.key === it.dataset.menuMoved) || {}).label, fixed: false });
        });
        const order = (L.order || []).filter((k) => all.some((s) => s.key === k));
        all.forEach((s) => { if (!order.includes(s.key)) order.push(s.key); });
        state = { order: order.filter((k) => k !== 'settings').concat(all.some((s) => s.key === 'settings') ? ['settings'] : []),
            hidden_secs: new Set(L.hidden_secs || []), hidden_items: new Set(L.hidden_items || []), secs: Object.fromEntries(all.map((s) => [s.key, s])),
            scope: 'me', open: null, pins: [...(L.pins || [])], moves: Object.assign({}, L.moves || {}) };
        if (!el) {
            el = document.createElement('div');
            el.className = 'sm-sheet'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-labelledby', 'smTitle');
            document.body.appendChild(el);
            el.addEventListener('click', onClick);
            el.addEventListener('change', onChange);
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && el && !el.hidden) close(); });
        }
        render();
        el.hidden = false;
        document.body.classList.add('sm-open');
        setTimeout(() => { const f = el.querySelector('.sm-sec button'); if (f) f.focus(); }, 30);
    }
    function close() { el.hidden = true; document.body.classList.remove('sm-open'); }

    function render() {
        const src = { me: 'your own menu', company: 'the company menu', default: 'the standard menu' }[L.source] || '';
        el.innerHTML = `<div class="sm-in">
            <div class="sm-head"><button type="button" class="sm-back" data-close><i class="fi fi-rr-arrow-left"></i> Back</button>
                <h4 id="smTitle">Customize menu</h4><button type="button" class="btn-close" data-close aria-label="Close"></button></div>
            <p class="sm-muted">Move sections up or down, hide the ones you don't use, and open a section to hide single items. You are using ${esc(src)}.
                Hidden things are only out of the menu: pages and permissions don't change.</p>
            ${L.can_company ? `<div class="sm-scope" role="radiogroup" aria-label="Who this menu is for">
                <label><input type="radio" name="smScope" value="me" ${state.scope === 'me' ? 'checked' : ''}> Just me</label>
                <label><input type="radio" name="smScope" value="company" ${state.scope === 'company' ? 'checked' : ''}> Company default (everyone who has not made their own)</label>
                ${state.scope === 'company' ? '<label class="sm-every"><input type="checkbox" id="smEvery"> Also replace menus people made themselves</label>' : ''}</div>` : ''}
            <ol class="sm-list">${state.order.map((k, i) => secRow(state.secs[k], i)).join('')}</ol>
            ${extras()}
            <p class="sm-muted sm-tip">Tip: you can also drag any item from the side panel onto the left menu to add it there, or onto a section icon to move it into that section.</p>
            <div class="sm-foot">
                <button type="button" class="btn btn-light border" data-reset>${state.scope === 'company' ? 'Standard menu for the company' : 'Use the company menu'}</button>
                <span class="ms-auto"></span>
                <button type="button" class="btn btn-light border" data-close>Cancel</button>
                <button type="button" class="btn btn-primary" data-save>Save menu</button>
            </div></div>`;
    }
    function label(k) { const it = document.querySelector('#appMenubarTabsContent [data-menu-item="' + k + '"] .menu-label'); return it ? it.textContent.trim() : k; }
    function extras() {
        const pins = state.pins, moves = Object.keys(state.moves);
        if (!pins.length && !moves.length) return '';
        return `<div class="sm-extra"><h6>Your changes by drag &amp; drop</h6>
            ${pins.map((k) => `<div class="sm-x"><span><b>${esc(label(k))}</b> is on the main menu</span><button type="button" class="btn btn-sm btn-light border" data-unpin="${esc(k)}">Remove from main menu</button></div>`).join('')}
            ${moves.map((k) => `<div class="sm-x"><span><b>${esc(label(k))}</b> moved to ${esc((state.secs[state.moves[k]] || {}).label || state.moves[k])}</span><button type="button" class="btn btn-sm btn-light border" data-unmove="${esc(k)}">Put back</button></div>`).join('')}
            <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-unall>Put everything back where it was</button></div>`;
    }
    function secRow(s, i) {
        if (!s) return '';
        const hidden = state.hidden_secs.has(s.key);
        const last = state.order.length - (state.order.includes('settings') ? 2 : 1);
        const isOpen = state.open === s.key;
        let groups = '';
        if (isOpen) {
            let g = null;
            groups = s.items.map((it) => {
                const head = it.group !== g ? `<li class="sm-group">${esc(g = it.group)}</li>` : '';
                return head + `<li class="sm-item"><label><input type="checkbox" data-item="${esc(it.key)}" ${state.hidden_items.has(it.key) ? '' : 'checked'} ${it.fixed ? 'disabled' : ''}> ${esc(it.label)}${it.fixed ? ' <small>always shown</small>' : ''}</label></li>`;
            }).join('') || '<li class="sm-muted">Nothing to choose here.</li>';
        }
        return `<li class="sm-sec ${hidden ? 'is-off' : ''}" data-sec="${s.key}">
            <div class="sm-row">
                <span class="sm-move">${s.key === 'settings' ? '' : `<button type="button" data-up="${i}" ${i === 0 ? 'disabled' : ''} aria-label="Move ${esc(s.label)} up">▲</button><button type="button" data-down="${i}" ${i >= last ? 'disabled' : ''} aria-label="Move ${esc(s.label)} down">▼</button>`}</span>
                <button type="button" class="sm-name" data-toggle-open="${s.key}" aria-expanded="${isOpen}"><b>${esc(s.label)}</b><small>${s.items.length} items${s.items.filter((x) => state.hidden_items.has(x.key)).length ? ' · ' + s.items.filter((x) => state.hidden_items.has(x.key)).length + ' hidden' : ''}</small><i class="fi fi-rr-angle-small-${isOpen ? 'up' : 'down'}"></i></button>
                <label class="form-check form-switch m-0" title="${s.fixed ? 'Settings always stays in the menu' : 'Show in the menu'}"><input class="form-check-input" type="checkbox" role="switch" data-sec-show="${s.key}" ${hidden ? '' : 'checked'} ${s.fixed ? 'disabled' : ''} aria-label="Show ${esc(s.label)}"></label>
            </div>
            ${isOpen ? `<ul class="sm-items">${groups}</ul>` : ''}</li>`;
    }

    async function onClick(e) {
        if (e.target === el || e.target.closest('[data-close]')) { close(); return; }
        const up = e.target.closest('[data-up]'), down = e.target.closest('[data-down]');
        if (up || down) {
            const i = +(up || down).dataset[up ? 'up' : 'down'], j = up ? i - 1 : i + 1;
            [state.order[i], state.order[j]] = [state.order[j], state.order[i]];
            render(); const b = el.querySelector(`[data-${up ? 'up' : 'down'}="${j}"]`); if (b && !b.disabled) b.focus();
            return;
        }
        const up2 = e.target.closest('[data-unpin]'), mv = e.target.closest('[data-unmove]'), all2 = e.target.closest('[data-unall]');
        if (up2) { state.pins = state.pins.filter((k) => k !== up2.dataset.unpin); render(); return; }
        if (mv) { delete state.moves[mv.dataset.unmove]; render(); return; }
        if (all2) { state.pins = []; state.moves = {}; render(); return; }
        const t = e.target.closest('[data-toggle-open]');
        if (t) { state.open = state.open === t.dataset.toggleOpen ? null : t.dataset.toggleOpen; render(); return; }
        if (e.target.closest('[data-save]') || e.target.closest('[data-reset]')) {
            const reset = !!e.target.closest('[data-reset]');
            const every = !!(el.querySelector('#smEvery') || {}).checked;
            try {
                const r = await fetch(L.save_url, { method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ scope: state.scope, reset, everyone: every,
                        layout: { order: mergedOrder(), hidden_secs: [...state.hidden_secs], hidden_items: [...state.hidden_items], pins: state.pins, moves: state.moves } }) });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || 'Could not save the menu.');
                toast(d.message); setTimeout(() => location.reload(), 700);
            } catch (err) { toast(err.message, 'error'); }
        }
    }
    // the sections in the new order, with the main-menu shortcuts kept where they were
    function mergedOrder() {
        const secs = state.order.slice(), out = [];
        (L.order || []).forEach((k) => {
            if (k.indexOf('pin:') === 0) { if (state.pins.includes(k.slice(4))) out.push(k); }
            else if (secs.length) out.push(secs.shift());
        });
        return out.concat(secs, state.pins.filter((k) => !out.includes('pin:' + k)).map((k) => 'pin:' + k));
    }
    function onChange(e) {
        const sec = e.target.closest('[data-sec-show]'), item = e.target.closest('[data-item]'), sc = e.target.closest('input[name=smScope]');
        if (sec) { sec.checked ? state.hidden_secs.delete(sec.dataset.secShow) : state.hidden_secs.add(sec.dataset.secShow); sec.closest('.sm-sec').classList.toggle('is-off', !sec.checked); }
        if (item) { item.checked ? state.hidden_items.delete(item.dataset.item) : state.hidden_items.add(item.dataset.item); }
        if (sc) { state.scope = sc.value; render(); }
    }

    document.addEventListener('click', (e) => { const b = e.target.closest('[data-setu-menu-edit]'); if (b) { e.preventDefault(); open(); } });
    window.SetuMenu = { open };
    if (new URLSearchParams(location.search).get('customize_menu')) open();
})();

/* ===================== drag & drop: put any item on the main menu or in another section, and back ===================== */
(function () {
    'use strict';
    const L = window.SETU_MENU;
    const rail = document.getElementById('appMenubarTabs');
    const content = document.getElementById('appMenubarTabsContent');
    if (!L || !rail || !content) return;
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const toast = (m, icon) => { if (window.Swal) Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: m, timer: 2200, showConfirmButton: false }); };
    const secName = (k) => { const n = rail.querySelector('[data-menu-sec="' + k + '"]'); return n ? (n.getAttribute('data-bs-title') || n.getAttribute('data-bs-original-title') || k) : k; };

    function current() {
        const order = [...rail.querySelectorAll(':scope > [data-menu-sec], :scope > [data-menu-pin]')].map((n) => n.dataset.menuSec || 'pin:' + n.dataset.menuPin);
        return { order, hidden_secs: L.hidden_secs || [], hidden_items: L.hidden_items || [], pins: [...(L.pins || [])], moves: Object.assign({}, L.moves || {}) };
    }
    async function save(layout, msg) {
        try {
            const r = await fetch(L.save_url, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ scope: 'me', layout }) });
            if (!r.ok) throw new Error((await r.json().catch(() => ({}))).message || 'Could not save the menu.');
            toast(msg); setTimeout(() => location.reload(), 600);
        } catch (e) { toast(e.message, 'error'); }
    }

    /* what can be dragged */
    content.querySelectorAll('.menu-item[data-menu-item]').forEach((li) => {
        if (li.dataset.menuFixed) return;
        li.draggable = true;
        li.querySelector('a') && li.querySelector('a').setAttribute('draggable', 'false');
        li.title = 'Drag to the left menu to add it there, or onto a section icon to move it';
        if (li.dataset.menuMoved) {
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'sm-undo'; b.title = 'Back to ' + secName(li.dataset.menuHome); b.setAttribute('aria-label', b.title); b.textContent = '↩';
            b.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); const l = current(); delete l.moves[li.dataset.menuItem]; save(l, 'Back in ' + secName(li.dataset.menuHome) + '.'); });
            li.appendChild(b);
        }
    });
    rail.querySelectorAll(':scope > [data-menu-sec]:not([data-menu-fixed]), :scope > [data-menu-pin]').forEach((n) => { n.draggable = true; });
    rail.querySelectorAll(':scope > [data-menu-pin]').forEach((p) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'sm-unpin'; b.title = 'Remove from the main menu'; b.setAttribute('aria-label', b.title); b.textContent = '×';
        b.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); const l = current(); l.pins = l.pins.filter((k) => k !== p.dataset.menuPin); l.order = l.order.filter((k) => k !== 'pin:' + p.dataset.menuPin); save(l, 'Removed from the main menu.'); });
        p.appendChild(b);
    });

    /* the "+ Main menu" target that appears while dragging */
    const drop = document.createElement('li');
    drop.className = 'sm-drop'; drop.hidden = true; drop.innerHTML = '<span>+</span>';
    drop.setAttribute('data-bs-title', 'Main menu');
    rail.insertBefore(drop, rail.querySelector('.nav-item-hr'));

    let drag = null;   // {kind: 'item'|'pin'|'sec', key}
    document.addEventListener('dragstart', (e) => {
        const it = e.target.closest && e.target.closest('#appMenubarTabsContent .menu-item[draggable="true"]');
        const pin = e.target.closest && e.target.closest('#appMenubarTabs > [data-menu-pin]');
        const sec = e.target.closest && e.target.closest('#appMenubarTabs > [data-menu-sec][draggable="true"]');
        if (it) drag = { kind: 'item', key: it.dataset.menuItem, home: it.dataset.menuHome };
        else if (pin) drag = { kind: 'pin', key: pin.dataset.menuPin };
        else if (sec) drag = { kind: 'sec', key: sec.dataset.menuSec };
        else return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', drag.key);
        document.body.classList.add('sm-dragging', 'sm-drag-' + drag.kind);
        drop.hidden = drag.kind !== 'item';
        if (window.bootstrap) document.querySelectorAll('.tooltip').forEach((t) => t.remove());
    });
    document.addEventListener('dragend', () => { drag = null; drop.hidden = true; document.body.classList.remove('sm-dragging', 'sm-drag-item', 'sm-drag-pin', 'sm-drag-sec'); clearMarks(); });
    const clearMarks = () => document.querySelectorAll('.sm-over, .sm-before').forEach((n) => n.classList.remove('sm-over', 'sm-before'));

    function railTarget(e) {
        const li = e.target.closest('#appMenubarTabs > li');
        if (!li || li.classList.contains('nav-item-hr')) return null;
        return li;
    }
    rail.addEventListener('dragover', (e) => {
        if (!drag) return;
        const li = railTarget(e);
        e.preventDefault(); clearMarks();
        if (!li) { if (drag.kind === 'item') drop.classList.add('sm-over'); return; }
        if (li === drop) { drop.classList.add('sm-over'); return; }
        if (drag.kind === 'item' && li.dataset.menuSec) li.classList.add('sm-over');            // move into that section
        else if (drag.kind === 'item') li.classList.add('sm-before');                             // put on the main menu here
        else if (li.dataset.menuSec !== 'settings') li.classList.add('sm-before');                 // reorder the main menu
    });
    rail.addEventListener('dragleave', (e) => { if (!rail.contains(e.relatedTarget)) clearMarks(); });
    rail.addEventListener('drop', (e) => {
        if (!drag) return;
        e.preventDefault();
        const li = railTarget(e);
        const l = current();
        if (drag.kind === 'item') {
            if (li && li.dataset.menuSec && li !== drop) {                       // into another section
                if (li.dataset.menuSec === drag.home) delete l.moves[drag.key]; else l.moves[drag.key] = li.dataset.menuSec;
                return save(l, 'Moved to ' + secName(li.dataset.menuSec) + '.');
            }
            if (!l.pins.includes(drag.key)) l.pins.push(drag.key);              // onto the main menu
            l.order = l.order.filter((k) => k !== 'pin:' + drag.key);
            const at = li && li !== drop ? l.order.indexOf(li.dataset.menuSec || 'pin:' + li.dataset.menuPin) : -1;
            l.order.splice(at >= 0 ? at : l.order.indexOf('settings') >= 0 ? l.order.indexOf('settings') : l.order.length, 0, 'pin:' + drag.key);
            return save(l, 'Added to the main menu.');
        }
        if (!li || li === drop || li.dataset.menuSec === 'settings') return;
        const me = drag.kind === 'pin' ? 'pin:' + drag.key : drag.key;
        const target = li.dataset.menuSec || 'pin:' + li.dataset.menuPin;
        if (me === target) return;
        l.order = l.order.filter((k) => k !== me);
        l.order.splice(l.order.indexOf(target), 0, me);
        save(l, 'Menu order saved.');
    });
    // a main-menu shortcut dragged back into the side panel goes back to its place
    const panel = document.querySelector('.app-tab-content');
    if (panel) {
        panel.addEventListener('dragover', (e) => { if (drag && drag.kind === 'pin') { e.preventDefault(); panel.classList.add('sm-over'); } });
        panel.addEventListener('dragleave', (e) => { if (!panel.contains(e.relatedTarget)) panel.classList.remove('sm-over'); });
        panel.addEventListener('drop', (e) => {
            panel.classList.remove('sm-over');
            if (!drag || drag.kind !== 'pin') return;
            e.preventDefault();
            const l = current(); l.pins = l.pins.filter((k) => k !== drag.key); l.order = l.order.filter((k) => k !== 'pin:' + drag.key);
            save(l, 'Back in its section only.');
        });
    }
})();
