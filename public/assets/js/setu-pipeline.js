/*
 * SetuCRM v2 — pipeline tools (all UI styles)
 *  1. Advanced search panel (Kommo-style) + filter chips + saved searches
 *  2. Board "Card fields" settings
 *  3. Lead card: instant tags (create new inline), stage bar, contact quick actions
 * Depends on jQuery + select2 + Bootstrap (loaded by SetuCRM before this file).
 */
(function () {
    'use strict';
    const $ = window.jQuery;
    if (!$) return;
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const store = {
        get(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } },
        set(k, v) { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } },
    };
    const debounce = (fn, ms) => { let t; return function () { clearTimeout(t); const a = arguments; t = setTimeout(() => fn.apply(this, a), ms); }; };
    const api = (url, method, body) => fetch(url, {
        method: method || 'GET', credentials: 'same-origin',
        headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body ? { 'Content-Type': 'application/json' } : {}),
        body: body ? JSON.stringify(body) : undefined,
    }).then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || 'Request failed'); return d; });

    /* ==================================================================
       1. Advanced search
       ================================================================== */
    const Search = (function () {
        const panel = document.getElementById('suiSearch');
        if (!panel) return { params: () => ({}) };
        document.body.appendChild(panel);   // fixed-position overlay: keep it clear of transformed page containers
        const form = document.getElementById('sxForm');
        const input = document.getElementById('pipelineSearchInput');
        const pid = panel.dataset.pipeline;
        const KEY = 'setu_sx_' + pid;
        const MULTI_SELECTS = ['x_users', 'x_tags', 'x_sources', 'x_contact_types'];
        const LABELS = {
            x_preset: 'Quick filter', x_created: 'Created', x_updated: 'Updated', x_stages: 'Stage', x_users: 'Responsible',
            x_tasks: 'Tasks', x_tags: 'Tags', x_no_tags: 'Tags', x_value_min: 'Sale from', x_value_max: 'Sale up to',
            x_priority: 'Priority', x_status: 'Status', x_sources: 'Source', x_contact_types: 'Contact type',
            x_contact: 'Contact', x_phone: 'Phone', x_email: 'Email', x_company: 'Company', x_city: 'City',
            x_state: 'State', x_district: 'District', x_zip: 'Zip',
        };
        let applied = {};
        let preset = '';
        let tagMode = 'any';
        let ready = false;

        /* ---- form <-> object ---- */
        function read() {
            const o = {};
            form.querySelectorAll('input[name], select[name]').forEach((el) => {
                if (el.type === 'checkbox') { if (el.checked) o[el.name] = el.value; return; }
                if (el.multiple) { const v = $(el).val() || []; if (v.length) o[el.name] = v; return; }
                const v = (el.value || '').trim();
                if (v !== '') o[el.name] = v;
            });
            form.querySelectorAll('[data-multi]').forEach((box) => {
                const v = [...box.querySelectorAll('.sx-chip.is-on')].map((b) => b.dataset.value);
                if (v.length) o[box.dataset.multi] = v;
            });
            ['created', 'updated'].forEach((k) => {
                if (o['x_' + k] !== 'custom') { delete o['x_' + k + '_from']; delete o['x_' + k + '_to']; }
                else if (!o['x_' + k + '_from'] && !o['x_' + k + '_to']) delete o['x_' + k];
                if (o['x_' + k] === 'custom') delete o['x_' + k];    // server reads from/to directly
            });
            if (o.x_tags && tagMode === 'all') o.x_tag_mode = 'all';
            if (preset) o.x_preset = preset;
            return o;
        }
        function write(o) {
            o = o || {};
            form.reset();
            form.querySelectorAll('select[multiple]').forEach((el) => $(el).val(o[el.name] || []).trigger('change.select2'));
            form.querySelectorAll('input[name]:not([type=checkbox]), select[name]:not([multiple])').forEach((el) => { if (o[el.name] != null) el.value = o[el.name]; });
            form.querySelectorAll('input[type=checkbox][name]').forEach((el) => { el.checked = o[el.name] === el.value; });
            form.querySelectorAll('[data-multi]').forEach((box) => {
                const v = (o[box.dataset.multi] || []).map(String);
                box.querySelectorAll('.sx-chip').forEach((b) => b.classList.toggle('is-on', v.includes(b.dataset.value)));
            });
            ['created', 'updated'].forEach((k) => {
                const sel = form.querySelector('[name="x_' + k + '"]');
                if (o['x_' + k + '_from'] || o['x_' + k + '_to']) sel.value = 'custom';
                form.querySelector('[data-range="' + k + '"]').hidden = sel.value !== 'custom';
            });
            tagMode = o.x_tag_mode === 'all' ? 'all' : 'any';
            panel.querySelectorAll('[data-tagmode]').forEach((b) => b.classList.toggle('is-on', b.dataset.tagmode === tagMode));
            preset = o.x_preset || '';
            paintPresets();
        }
        function paintPresets() {
            panel.querySelectorAll('.sx-preset').forEach((b) => b.classList.toggle('is-on', b.dataset.preset === preset && (preset !== '' || !Object.keys(applied).length)));
        }

        /* ---- open / close ---- */
        function place() {
            const anchor = (input && input.closest('.search-sm')) || input;
            if (!anchor) return;
            // screen pixels → page pixels when the app is zoomed (setu-v3.js)
            const z = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
            const r = anchor.getBoundingClientRect();
            const vw = window.innerWidth / z;
            const head = document.querySelector('.app-header');
            const minLeft = head ? head.getBoundingClientRect().left / z : 16;   // never under the sidebar
            const w = Math.min(880, vw - minLeft - 16);
            panel.style.width = w + 'px';
            panel.style.top = Math.round(r.bottom / z + 8) + 'px';
            panel.style.left = Math.round(Math.max(minLeft, Math.min(r.left / z, vw - w - 16))) + 'px';
        }
        function initOnce() {
            if (ready) return;
            ready = true;
            if ($.fn.select2) {
                form.querySelectorAll('.sx-select2').forEach((el) => {
                    $(el).select2({
                        width: '100%', placeholder: el.dataset.placeholder || 'Any', closeOnSelect: false, dropdownParent: $(panel),
                        templateResult: (o) => (o.element && o.element.dataset.color ? $('<span><i class="sx-dot" style="background:' + esc(o.element.dataset.color) + '"></i>' + esc(o.text) + '</span>') : o.text),
                    }).on('change', previewCount);
                });
            }
            loadSaved();
        }
        function open() {
            initOnce();
            write(applied);
            panel.hidden = false;
            place();
            document.body.classList.add('sx-open');
            previewCount();
        }
        function close() { panel.hidden = true; document.body.classList.remove('sx-open'); }
        const isOpen = () => !panel.hidden;

        /* ---- result count ---- */
        function fullParams(p) {
            const base = window.plLeadQueryParams ? window.plLeadQueryParams() : { q: input ? input.value.trim() : '' };
            Object.keys(base).forEach((k) => { if (k.startsWith('x_')) delete base[k]; });
            return Object.assign(base, p);
        }
        function count(p) {
            return $.ajax({ url: panel.dataset.idsUrl, data: fullParams(p), traditional: false }).then((r) => (r && r.ids ? r.ids.length : 0));
        }
        const previewCount = debounce(() => {
            const el = document.getElementById('sxCount');
            el.textContent = 'Counting…';
            count(read()).then((n) => { el.textContent = n === 1 ? '1 lead matches' : n + ' leads match'; }, () => { el.textContent = ''; });
        }, 350);

        /* ---- apply ---- */
        function apply(p, opts) {
            applied = p || {};
            store.set(KEY, Object.keys(applied).length ? applied : null);
            renderChips();
            if (!(opts && opts.silent) && window.plRunSearch) window.plRunSearch();
            document.dispatchEvent(new CustomEvent('setu:search-applied'));
            close();
        }
        function renderChips() {
            const bar = document.getElementById('sxChipbar');
            const list = document.getElementById('sxChipList');
            const keys = Object.keys(applied).filter((k) => LABELS[k] && !k.endsWith('_from') && !k.endsWith('_to'));
            ['created', 'updated'].forEach((k) => { if (applied['x_' + k + '_from'] || applied['x_' + k + '_to']) keys.push('x_' + k + '_range'); });
            list.innerHTML = keys.map((k) => '<span class="sx-tag">' + esc(chipText(k)) + '<button type="button" data-drop="' + k + '" aria-label="Remove filter">×</button></span>').join('');
            bar.hidden = !keys.length;
            if (input) input.closest('.search-sm').classList.toggle('sx-has-filters', !!keys.length);
            const toggle = document.getElementById('plFilterToggle');
            if (toggle) toggle.classList.toggle('sx-active', !!keys.length);
            if (keys.length) {
                const c = document.getElementById('sxChipCount');
                c.textContent = '…';
                count(applied).then((n) => { c.textContent = n + (n === 1 ? ' lead' : ' leads'); });
            }
            paintPresets();
        }
        function optionText(name, values) {
            const el = form.querySelector('[name="' + name + '"]');
            if (el && el.tagName === 'SELECT') return values.map((v) => { const o = el.querySelector('option[value="' + CSS.escape(String(v)) + '"]'); return o ? o.textContent.trim() : v; }).join(', ');
            const box = form.querySelector('[data-multi="' + name + '"]');
            if (box) return values.map((v) => { const b = box.querySelector('[data-value="' + CSS.escape(String(v)) + '"]'); return b ? b.textContent.trim() : v; }).join(', ');
            return values.join(', ');
        }
        function chipText(k) {
            if (k === 'x_preset') { const b = panel.querySelector('.sx-preset[data-preset="' + applied.x_preset + '"]'); return b ? b.textContent.trim() : applied.x_preset; }
            if (k === 'x_no_tags') return 'Without tags';
            if (k.endsWith('_range')) {
                const base = k.replace('_range', '');
                return LABELS[base] + ': ' + (applied[base + '_from'] || '…') + ' → ' + (applied[base + '_to'] || '…');
            }
            const v = applied[k];
            if (k === 'x_created' || k === 'x_updated' || k === 'x_tasks') return LABELS[k] + ': ' + optionText(k, [v]);
            if (k === 'x_tags') return 'Tags (' + (applied.x_tag_mode === 'all' ? 'all' : 'any') + '): ' + optionText(k, v);
            if (Array.isArray(v)) return LABELS[k] + ': ' + optionText(k, v);
            if (k === 'x_value_min' || k === 'x_value_max') return LABELS[k] + ' ₹' + Number(v).toLocaleString('en-IN');
            return LABELS[k] + ': ' + v;
        }
        function drop(k) {
            const p = Object.assign({}, applied);
            if (k.endsWith('_range')) { const b = k.replace('_range', ''); delete p[b + '_from']; delete p[b + '_to']; }
            else delete p[k];
            if (k === 'x_tags') delete p.x_tag_mode;
            if (k === 'x_preset') preset = '';
            apply(p);
        }

        /* ---- saved searches ---- */
        let saved = [];
        function loadSaved() {
            api(panel.dataset.searchesUrl).then((d) => { saved = d.searches || []; paintSaved(); }).catch(() => {});
        }
        function paintSaved() {
            const box = document.getElementById('sxSaved');
            const mine = saved.filter((s) => !s.pipeline_id || String(s.pipeline_id) === String(pid));
            box.innerHTML = mine.length
                ? mine.map((s) => '<div class="sx-saved-row"><button type="button" class="sx-preset" data-saved="' + s.id + '">' + esc(s.name) + '</button><button type="button" class="sx-saved-del" data-del="' + s.id + '" title="Delete saved search" aria-label="Delete ' + esc(s.name) + '">×</button></div>').join('')
                : '<span class="sx-empty">None yet. Set filters and press <b>Save search</b>.</span>';
        }
        async function saveCurrent() {
            const params = read();
            if (!Object.keys(params).length) { previewNote('Set at least one filter first.'); return; }
            let name = null;
            if (window.Swal) {
                const r = await Swal.fire({ title: 'Save search', input: 'text', inputPlaceholder: 'e.g. Hot leads in Gujarat', inputAttributes: { maxlength: 60 },
                    showCancelButton: true, confirmButtonText: 'Save', inputValidator: (v) => (!v || !v.trim() ? 'Give it a name' : undefined) });
                if (!r.isConfirmed) return;
                name = r.value.trim();
            } else { name = (prompt('Name this search') || '').trim(); if (!name) return; }
            const scope = window.Swal ? (await Swal.fire({ title: 'Where should it appear?', showDenyButton: true, confirmButtonText: 'Only this pipeline', denyButtonText: 'All pipelines' })) : { isConfirmed: true };
            if (scope.isDismissed) return;
            await api(panel.dataset.searchesUrl, 'POST', { name, params, pipeline_id: scope.isConfirmed ? Number(pid) : null });
            loadSaved();
            apply(params);
        }
        function previewNote(t) { document.getElementById('sxCount').textContent = t; }

        /* ---- events ---- */
        if (input) {
            input.setAttribute('autocomplete', 'off');
            input.addEventListener('focus', open);
            input.addEventListener('click', () => { if (!isOpen()) open(); });
            input.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); if (e.key === 'Enter') { e.preventDefault(); apply(read()); } });
        }
        document.addEventListener('mousedown', (e) => {
            if (!isOpen()) return;
            if (panel.contains(e.target) || (input && input.closest('.search-sm').contains(e.target))) return;
            if (e.target.closest('.select2-container, .swal2-container')) return;
            close();
        });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && isOpen()) close(); });
        window.addEventListener('resize', () => { if (isOpen()) place(); });

        panel.addEventListener('click', (e) => {
            const chip = e.target.closest('.sx-chip');
            if (chip) { chip.classList.toggle('is-on'); previewCount(); return; }
            const pr = e.target.closest('.sx-preset[data-preset]');
            if (pr) {
                if (pr.dataset.preset === '') { preset = ''; write({}); apply({}); return; }
                preset = preset === pr.dataset.preset ? '' : pr.dataset.preset;
                apply(read());
                return;
            }
            const sv = e.target.closest('[data-saved]');
            if (sv) { const s = saved.find((x) => String(x.id) === sv.dataset.saved); if (s) { write(s.params); apply(s.params); } return; }
            const del = e.target.closest('[data-del]');
            if (del) {
                const s = saved.find((x) => String(x.id) === del.dataset.del);
                if (s && confirm('Delete the saved search "' + s.name + '"?')) api(panel.dataset.searchesUrl + '/' + s.id, 'DELETE').then(loadSaved);
                return;
            }
            const tm = e.target.closest('[data-tagmode]');
            if (tm) { tagMode = tm.dataset.tagmode; panel.querySelectorAll('[data-tagmode]').forEach((b) => b.classList.toggle('is-on', b === tm)); previewCount(); }
        });
        form.addEventListener('input', previewCount);
        form.addEventListener('change', (e) => {
            const d = e.target.dataset.date;
            if (d) form.querySelector('[data-range="' + d + '"]').hidden = e.target.value !== 'custom';
            previewCount();
        });
        form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); apply(read()); } });
        document.getElementById('sxApply').addEventListener('click', () => apply(read()));
        document.getElementById('sxReset').addEventListener('click', () => { preset = ''; write({}); previewCount(); });
        document.getElementById('sxSave').addEventListener('click', saveCurrent);
        document.getElementById('sxMore').addEventListener('click', () => {
            close();
            const t = document.getElementById('plFilterToggle');
            if (t && !$('#plFilterPanel').is(':visible')) { t.dataset.passthrough = '1'; t.click(); delete t.dataset.passthrough; }
        });
        document.getElementById('sxChipbar').addEventListener('click', (e) => {
            const d = e.target.closest('[data-drop]');
            if (d) drop(d.dataset.drop);
            if (e.target.closest('#sxClearAll')) { preset = ''; apply({}); }
            const bc = e.target.closest('#sxBroadcast');
            if (bc) { e.preventDefault(); location.href = bc.dataset.href + '&filters=' + encodeURIComponent(JSON.stringify(fullParams(applied))); }
        });

        // Restore the last search for this pipeline (Kommo keeps your filter).
        const last = store.get(KEY);
        if (last && Object.keys(last).length) {
            applied = last;
            preset = last.x_preset || '';
            window.addEventListener('load', () => setTimeout(() => apply(last), 50));
        }

        return { params: () => Object.assign({}, applied), open, apply };
    })();
    window.SetuSearch = Search;

    /* ==================================================================
       2. Card fields
       ================================================================== */
    (function cardFields() {
        const panel = document.getElementById('suiSearch');
        const modalEl = document.getElementById('suiCardModal');
        if (!panel || !modalEl || panel.dataset.canCards !== '1') return;

        // Menu item in the pipeline "…" menu.
        const anchor = document.querySelector('[data-bs-target="#managePipelineModal"], [data-bs-target="#pipelineCustomizeColumnsModal"]');
        const menu = anchor && anchor.closest('.dropdown-menu');
        if (menu && !menu.querySelector('[data-bs-target="#suiCardModal"]')) {
            const li = document.createElement('li');
            li.innerHTML = '<a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#suiCardModal"><i class="fi fi-rr-id-badge" style="color: var(--bs-primary);"></i> Card fields</a>';
            menu.insertBefore(li, menu.children[1] || null);
        }

        const SAMPLE = {
            priority: '<span class="badge badge-sm-priority" style="background:rgba(243,156,18,.1);color:#d68910;border-color:rgba(243,156,18,.2)">Med</span>',
            tags: '<div class="lmc-tags mb-1"><span class="lead-tag-badge" style="background:#3D8AF71a;color:#3D8AF7;border:1px solid #3D8AF733">Dealer</span> <span class="lead-tag-badge" style="background:#2FB67C1a;color:#2FB67C;border:1px solid #2FB67C33">Gujarat</span></div>',
            contact: '<div class="lmc-contact">Ramesh Patel, <span style="font-weight:400">Patel Agro</span></div>',
            phone: '<div class="lmc-contact lmc-phone"><small class="text-muted">+91 98250 12345</small></div>',
            email: '<div class="lmc-line"><i class="fi fi-rr-envelope"></i>ramesh@patelagro.in</div>',
            value: '<div class="lmc-line lmc-sale">₹45,000</div>',
            responsible: '<div class="lmc-line"><i class="fi fi-rr-user"></i>Employee 1</div>',
            source: '<div class="lmc-line"><i class="fi fi-rr-bullseye-arrow"></i>Facebook</div>',
            city: '<div class="lmc-line"><i class="fi fi-rr-marker"></i>Rajkot, Gujarat</div>',
        };
        let data = null;
        let state = { 0: [] };
        let scope = '0';
        const list = document.getElementById('cfList');
        const scopeSel = document.getElementById('cfScope');
        const inherit = document.getElementById('cfInherit');
        const status = document.getElementById('cfStatus');

        modalEl.addEventListener('show.bs.modal', () => {
            status.textContent = 'Loading…';
            api(modalEl.closest('body').querySelector('#suiSearch').dataset.cardUrl).then((d) => {
                data = d;
                state = { 0: d.default.slice() };
                Object.keys(d.overrides || {}).forEach((k) => { state[k] = d.overrides[k].slice(); });
                scopeSel.innerHTML = '<option value="0">All stages (default)</option>' + d.stages.map((s) => '<option value="' + s.id + '">' + esc(s.name) + (state[s.id] ? ' — custom' : '') + '</option>').join('');
                scope = '0'; scopeSel.value = '0';
                paint(); status.textContent = '';
            }).catch((e) => { status.textContent = e.message; });
        });
        scopeSel.addEventListener('change', () => { scope = scopeSel.value; paint(); });
        inherit.addEventListener('change', () => {
            if (inherit.checked) delete state[scope]; else state[scope] = (state[0] || []).slice();
            paint();
        });
        function current() { return state[scope] || state[0] || []; }
        function paint() {
            const isStage = scope !== '0';
            document.getElementById('cfInheritWrap').hidden = !isStage;
            inherit.checked = isStage && !state[scope];
            const locked = isStage && !state[scope];
            const on = current();
            const order = on.concat(Object.keys(data.fields).filter((k) => !on.includes(k)));
            list.innerHTML = order.map((k) => '<li class="cf-item' + (on.includes(k) ? ' is-on' : '') + '" draggable="' + (!locked) + '" data-key="' + k + '">'
                + '<span class="cf-grip" aria-hidden="true">⋮⋮</span>'
                + '<label><input type="checkbox" ' + (on.includes(k) ? 'checked' : '') + (locked ? ' disabled' : '') + '> ' + esc(data.fields[k]) + '</label></li>').join('');
            list.classList.toggle('is-locked', locked);
            preview();
        }
        function collect() {
            if (scope !== '0' && !state[scope]) return;
            state[scope] = [...list.querySelectorAll('.cf-item')].filter((li) => li.querySelector('input').checked).map((li) => li.dataset.key);
        }
        function preview() {
            const f = current();
            const has = (k) => f.includes(k);
            let html = '<div class="lmc-lead-title d-flex justify-content-between align-items-center"><span>Patel Agro — 50 kg order</span>' + (has('priority') ? SAMPLE.priority : '') + '</div>';
            f.forEach((k) => { if (SAMPLE[k] && k !== 'priority') html += SAMPLE[k]; });
            if (has('created') || has('updated') || has('task')) {
                html += '<div class="lmc-footer"><span class="lmc-value">' + (has('created') ? '30.10.2026, 11:56 AM' : has('updated') ? 'Updated 30.10.2026' : '') + '</span>'
                    + (has('task') ? '<span class="lmc-tasks lmc-task-today">Today 4:00 PM</span>' : '') + '</div>';
            }
            document.getElementById('cfPreview').innerHTML = html;
        }
        list.addEventListener('change', () => { collect(); paint(); });
        let dragEl = null;
        list.addEventListener('dragstart', (e) => { dragEl = e.target.closest('.cf-item'); if (dragEl) dragEl.classList.add('is-drag'); });
        list.addEventListener('dragend', () => { if (dragEl) dragEl.classList.remove('is-drag'); dragEl = null; collect(); paint(); });
        list.addEventListener('dragover', (e) => {
            e.preventDefault();
            const over = e.target.closest('.cf-item');
            if (!dragEl || !over || over === dragEl) return;
            const r = over.getBoundingClientRect();
            list.insertBefore(dragEl, e.clientY < r.top + r.height / 2 ? over : over.nextSibling);
        });
        document.getElementById('cfSave').addEventListener('click', () => {
            collect();
            const overrides = {};
            Object.keys(state).forEach((k) => { if (k !== '0') overrides[k] = state[k]; });
            status.textContent = 'Saving…';
            api(document.getElementById('suiSearch').dataset.cardUrl, 'POST', { default: state[0] || [], overrides }).then(() => {
                status.textContent = 'Saved.';
                if (window.plRunSearch) window.plRunSearch();
                setTimeout(() => window.bootstrap && bootstrap.Modal.getOrCreateInstance(modalEl).hide(), 400);
            }).catch((e) => { status.textContent = e.message; });
        });
    })();

    /* ==================================================================
       3. Lead card (left side of the open lead)
       ================================================================== */
    const LeadCard = (function () {
        const pane = document.getElementById('leadLeftPane');
        if (!pane) return null;
        const leadId = () => (window._currentLeadId ? String(window._currentLeadId) : null);
        const tagsUrl = (id) => (window.SETU_UI_BASE || '') + '/ui/leads/' + id + '/tags';

        /* ---- tags: instant save, create new inline ---- */
        let pending = null;   // tags chosen on a lead that isn't saved yet
        function tagColours() {
            const m = {};
            document.querySelectorAll('#suiSearch select[name="x_tags"] option').forEach((o) => { m[o.textContent.trim().toLowerCase()] = o.dataset.color; });
            return m;
        }
        let colours = null;
        function initTags() {
            const sel = document.getElementById('leadTagsInput');
            if (!sel || !$.fn.select2) return;
            // SetuCRM re-creates this select2 each time a lead opens; put ours back when that happens.
            const inst = $(sel).data('select2');
            if (inst && inst.options.get('tags') === true) return;
            colours = colours || tagColours();
            const val = $(sel).val();
            if (inst) $(sel).select2('destroy');
            const chip = (o) => {
                const c = colours[(o.text || '').toLowerCase()] || '#3D8AF7';
                return $('<span class="sx-tagchip"><i class="sx-dot" style="background:' + esc(c) + '"></i>' + esc(o.text) + '</span>');
            };
            $(sel).find('option[value=""]').remove();
            $(sel).select2({
                tags: true, placeholder: '#  Add tags', tokenSeparators: [','], width: '100%',
                dropdownParent: $('#leadDetailView').length ? $('#leadDetailView') : $(document.body),
                createTag: (p) => { const t = $.trim(p.term).replace(/^#/, ''); return t ? { id: t, text: t, newTag: true } : null; },
                templateResult: (o) => (o.newTag ? $('<span>Create tag <b>' + esc(o.text) + '</b></span>') : (o.id ? chip(o) : o.text)),
                templateSelection: (o) => chip(o),
            }).val(val).trigger('change.select2');
            $(sel).off('.sx').on('select2:select.sx select2:unselect.sx', () => save($(sel).val() || []));
            $(sel).closest('.lead-tags-bar-wrap').addClass('sx-tagbar');
        }
        function save(names) {
            const id = leadId();
            if (!id) { pending = names; return; }
            api(tagsUrl(id), 'POST', { tags: names }).then((d) => {
                (d.tags || []).forEach((t) => { colours[t.name.toLowerCase()] = t.color; });
                // keep the search panel's tag list in step with new tags
                const opts = document.querySelector('#suiSearch select[name="x_tags"]');
                (d.tags || []).forEach((t) => {
                    if (opts && !opts.querySelector('option[value="' + t.id + '"]')) { const o = new Option(t.name, t.id); o.dataset.color = t.color; opts.appendChild(o); }
                });
                paintBoardCardTags(id, d.tags || []);
                if (d.created && d.created.length) toast('New tag' + (d.created.length > 1 ? 's' : '') + ' created: ' + d.created.join(', '));
            }).catch((e) => toast('Tags not saved: ' + e.message, true));
        }
        function paintBoardCardTags(id, tags) {
            document.querySelectorAll('.lead-mini-card[data-lead-id="' + id + '"]').forEach((card) => {
                let box = card.querySelector('.lmc-tags');
                if (!tags.length) { if (box) box.remove(); return; }
                if (!box) { box = document.createElement('div'); box.className = 'lmc-tags mb-1'; card.querySelector('.lmc-lead-title').after(box); }
                box.innerHTML = tags.map((t) => { const c = t.color || '#3D8AF7'; return '<span class="lead-tag-badge" style="background-color:' + c + '1a;color:' + c + ';border:1px solid ' + c + '33">' + esc(t.name) + '</span>'; }).join(' ');
            });
        }

        /* ---- stage bar ---- */
        let bar = null;
        function buildBar() {
            const sel = document.getElementById('leadStageSelect');
            const head = document.getElementById('leadPaneHeader');
            if (!sel || !head || bar) return;
            bar = document.createElement('div');
            bar.className = 'lc-stagebar';
            bar.innerHTML = '<div class="lc-stage-segs" role="list"></div><div class="lc-stage-meta"><span class="lc-stage-name"></span><span class="lc-stage-pipe"></span></div>';
            head.appendChild(bar);
            bar.addEventListener('click', (e) => {
                const seg = e.target.closest('.lc-seg');
                if (!seg || !leadId() || seg.classList.contains('is-current')) return;
                moveTo(seg.dataset.stage, seg.title);
            });
            $(sel).on('change', paintBar);
        }
        function paintBar() {
            const sel = document.getElementById('leadStageSelect');
            if (!bar || !sel) return;
            const opts = [...sel.options].filter((o) => o.value);
            const idx = opts.findIndex((o) => o.value === sel.value);
            bar.querySelector('.lc-stage-segs').innerHTML = opts.map((o, i) =>
                '<button type="button" role="listitem" class="lc-seg' + (i < idx ? ' is-done' : '') + (i === idx ? ' is-current' : '') + '" data-stage="' + esc(o.value) + '" title="' + esc(o.textContent.trim()) + '" aria-label="Move to ' + esc(o.textContent.trim()) + '"></button>').join('');
            bar.querySelector('.lc-stage-name').textContent = idx >= 0 ? opts[idx].textContent.trim() : '';
            const pipeName = (document.querySelector('.app-side-brands .active, .menu-link.active') || {}).textContent;
            bar.querySelector('.lc-stage-pipe').textContent = leadId() ? '#' + String(leadId()).padStart(5, '0') + (pipeName ? ' · ' + pipeName.trim() : '') : 'New lead';
            bar.hidden = !opts.length;
        }
        function moveTo(stageId, name) {
            const id = leadId();
            const sel = document.getElementById('leadStageSelect');
            const from = sel.value;
            $(sel).val(stageId).trigger('change');
            $.ajax({ url: (window.SETU_UI_BASE || '') + '/leads/' + id + '/stage', type: 'PATCH', data: { _token: csrf(), stage_id: stageId } })
                .done(() => {
                    toast('Moved to ' + name);
                    const card = document.querySelector('.lead-mini-card[data-lead-id="' + id + '"]');
                    const col = document.querySelector('.kanban-cards[data-stage-id="' + stageId + '"], [data-stage-id="' + stageId + '"].kanban-column-body, .kanban-column[data-stage-id="' + stageId + '"] .kanban-cards');
                    if (card && col) {
                        card.dataset.stageId = stageId;
                        col.prepend(card);
                        if (window.adjustStageTotal) { window.adjustStageTotal(from, -1); window.adjustStageTotal(stageId, 1); }
                    }
                })
                .fail(() => { $(sel).val(from).trigger('change'); toast('Could not move the lead. Try again.', true); });
        }

        /* ---- contact quick actions (call / WhatsApp / email / copy) ---- */
        function actions() {
            pane.querySelectorAll('#phoneRows .lf-row, #companyPhoneRows .lf-row').forEach((row) => decorate(row, 'phone'));
            pane.querySelectorAll('#emailRows .lf-row, #companyEmailRows .lf-row').forEach((row) => decorate(row, 'email'));
        }
        function decorate(row, kind) {
            const input = row.querySelector('input');
            if (!input) return;
            let box = row.querySelector('.lc-actions');
            const v = input.value.trim();
            if (!v) { if (box) box.hidden = true; return; }
            if (!box) {
                box = document.createElement('span');
                box.className = 'lc-actions';
                box.innerHTML = kind === 'phone'
                    ? '<a class="lc-act" data-act="call" title="Call"><i class="fi fi-rr-phone-call"></i></a><a class="lc-act lc-wa" data-act="wa" title="WhatsApp"><i class="fab fa-whatsapp"></i></a><a class="lc-act" data-act="copy" title="Copy"><i class="fi fi-rr-copy"></i></a>'
                    : '<a class="lc-act" data-act="mail" title="Write email"><i class="fi fi-rr-envelope"></i></a><a class="lc-act" data-act="copy" title="Copy"><i class="fi fi-rr-copy"></i></a>';
                (row.querySelector('.lf-value') || row).appendChild(box);
            }
            box.hidden = false;
            box.dataset.value = v;
        }
        pane.addEventListener('click', (e) => {
            const a = e.target.closest('.lc-act');
            if (!a) return;
            e.preventDefault();
            const v = a.parentElement.dataset.value || '';
            if (a.dataset.act === 'call') window.location.href = 'tel:' + v.replace(/[^\d+]/g, '');
            if (a.dataset.act === 'copy') { navigator.clipboard && navigator.clipboard.writeText(v); toast('Copied ' + v); }
            if (a.dataset.act === 'mail') { if (window.LeadMailComposer) window.LeadMailComposer.open({ to: v }); else window.location.href = 'mailto:' + v; }
            if (a.dataset.act === 'wa') {
                const opt = document.querySelector('#noteTypeDropdown .note-type-option[data-type="whatsapp"]');
                if (opt) { opt.click(); const ta = document.getElementById('noteTextarea'); if (ta) ta.focus(); }
                else window.open('https://wa.me/' + v.replace(/\D/g, ''), '_blank', 'noopener');
            }
        });
        const refreshActions = debounce(actions, 120);
        pane.addEventListener('input', (e) => { if (e.target.closest('#phoneRows, #emailRows, #companyPhoneRows, #companyEmailRows')) refreshActions(); });

        /* ---- watch for lead switches (the panel is reused for every lead) ---- */
        let last = null;
        function onLead() {
            initTags();
            const now = leadId();
            if (now === last) return;
            const wasNew = last === null && now && pending;
            last = now;
            if (wasNew) { save(pending); pending = null; }
            if (!now) pending = null;
            paintBar();
            setTimeout(actions, 300);   // phone/email rows are filled after the lead loads
        }

        function init() {
            initTags();
            buildBar();
            paintBar();
            setInterval(onLead, 500);
            new MutationObserver(refreshActions).observe(pane, { childList: true, subtree: true });
        }
        return { init };
    })();

    function toast(msg, isError) {
        let t = document.getElementById('sxToast');
        if (!t) { t = document.createElement('div'); t.id = 'sxToast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
        t.textContent = msg;
        t.className = 'sx-toast is-show' + (isError ? ' is-error' : '');
        clearTimeout(t._h);
        t._h = setTimeout(() => { t.className = 'sx-toast'; }, 2600);
    }

    // Run after SetuCRM's own page scripts (they set up select2 on DOMContentLoaded).
    window.addEventListener('load', () => setTimeout(() => { if (LeadCard) LeadCard.init(); }, 0));
})();
