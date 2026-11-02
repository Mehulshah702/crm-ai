/* SetuCRM v5: small notifications with a short tone.
   - every toast in the CRM (Swal toasts too) shows as a compact card, bottom right, for ~3 s
   - a soft two-note chime plays (error: one low note); new bell notifications get a toast + chime
   - sound on/off is in the profile menu (kept per browser) */
(function () {
    'use strict';
    const KEY = 'setu.sound';
    let soundOn = true;
    try { soundOn = localStorage.getItem(KEY) !== 'off'; } catch (e) { /* private mode */ }

    let ctx = null;
    function tone(kind) {
        if (!soundOn) return;
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
            if (ctx.state === 'suspended') ctx.resume();
            const notes = kind === 'error' ? [[330, 0, .22]] : kind === 'warning' ? [[523, 0, .14], [440, .12, .18]] : [[880, 0, .12], [1320, .1, .2]];
            notes.forEach(([f, at, len]) => {
                const o = ctx.createOscillator(), g = ctx.createGain();
                o.type = 'sine'; o.frequency.value = f;
                const t = ctx.currentTime + at;
                g.gain.setValueAtTime(0.0001, t);
                g.gain.exponentialRampToValueAtTime(0.12, t + 0.015);
                g.gain.exponentialRampToValueAtTime(0.0001, t + len);
                o.connect(g); g.connect(ctx.destination);
                o.start(t); o.stop(t + len + 0.02);
            });
        } catch (e) { /* no audio */ }
    }

    let box = null;
    const ICON = { success: '✓', error: '!', warning: '!', info: 'i', question: '?' };
    function toast(msg, kind, opts) {
        kind = kind || 'success';
        opts = opts || {};
        if (!box) {
            box = document.createElement('div');
            box.className = 'st-box'; box.setAttribute('aria-live', 'polite'); box.setAttribute('role', 'status');
            document.body.appendChild(box);
        }
        const el = document.createElement('div');
        el.className = 'st-toast is-' + kind;
        const text = String(msg == null ? '' : msg).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        el.innerHTML = '<span class="st-ic" aria-hidden="true"></span><span class="st-msg"></span><button type="button" class="st-x" aria-label="Close">×</button>';
        el.querySelector('.st-ic').textContent = ICON[kind] || 'i';
        el.querySelector('.st-msg').textContent = text;
        if (opts.href) { el.classList.add('is-link'); el.addEventListener('click', (e) => { if (!e.target.closest('.st-x')) location.href = opts.href; }); }
        const close = () => { el.classList.add('is-out'); setTimeout(() => el.remove(), 200); };
        el.querySelector('.st-x').addEventListener('click', (e) => { e.stopPropagation(); close(); });
        box.appendChild(el);
        while (box.children.length > 4) box.firstChild.remove();
        if (opts.sound !== false) tone(kind);
        let t = setTimeout(close, opts.timer || (kind === 'error' ? 5000 : 3200));
        el.addEventListener('mouseenter', () => clearTimeout(t));
        el.addEventListener('mouseleave', () => { t = setTimeout(close, 1500); });
        return el;
    }
    window.SetuToast = toast;
    window.SetuToast.tone = tone;
    window.SetuToast.sound = (on) => { soundOn = !!on; try { localStorage.setItem(KEY, on ? 'on' : 'off'); } catch (e) {} };

    // every Swal toast in the CRM becomes a small one
    function hookSwal() {
        if (!window.Swal || window.Swal.__setu) return !!window.Swal;
        const orig = window.Swal.fire.bind(window.Swal);
        window.Swal.fire = function (a, b, c) {
            const o = typeof a === 'object' && a ? a : null;
            if (o && o.toast) {
                toast(o.title || o.text || o.html || '', o.icon || 'success', { timer: o.timer });
                return Promise.resolve({ isConfirmed: false, isDismissed: true });
            }
            return orig(a, b, c);
        };
        window.Swal.__setu = true;
        return true;
    }
    if (!hookSwal()) { let n = 0; const i = setInterval(() => { if (hookSwal() || ++n > 40) clearInterval(i); }, 250); }

    // new notifications (bell badge goes up) → small toast + chime
    function watchBell() {
        const badge = document.getElementById('notifBadge');
        if (!badge) return;
        let last = parseInt(badge.textContent, 10) || 0;
        new MutationObserver(() => {
            const n = badge.classList.contains('d-none') ? 0 : (parseInt(badge.textContent, 10) || 0);
            if (n > last) {
                const first = document.querySelector('#notifBellWrap .dropdown-menu [data-notification-id], #notifBellWrap .dropdown-menu a.dropdown-item, #notifBellWrap .dropdown-menu .notif-item');
                const title = first ? first.textContent.replace(/\s+/g, ' ').trim().slice(0, 120) : '';
                toast(n - last === 1 ? (title || 'New notification') : (n - last) + ' new notifications', 'info', first && first.getAttribute('href') ? { href: first.getAttribute('href') } : {});
            }
            last = n;
        }).observe(badge, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    }

    // profile menu: sound on / off
    function soundItem() {
        const anchor = document.querySelector('.app-header [data-setu-menu-edit]');
        if (!anchor || document.getElementById('stSoundItem')) return;
        const li = document.createElement('li');
        li.innerHTML = '<a class="dropdown-item d-flex align-items-center gap-2" href="#" id="stSoundItem"><i class="fi fi-rr-bell scale-1x"></i> <span></span></a>';
        const label = () => { li.querySelector('span').textContent = 'Notification sound: ' + (soundOn ? 'On' : 'Off'); };
        label();
        li.querySelector('a').addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); window.SetuToast.sound(!soundOn); label(); toast('Notification sound ' + (soundOn ? 'on' : 'off'), 'info'); });
        anchor.closest('li').after(li);
    }

    function boot() { watchBell(); soundItem(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
