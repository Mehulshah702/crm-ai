{{--
    Pipeline board: WhatsApp-green card for leads that came in through WhatsApp Lite
    (see config walite.board_highlight). Works on both the kanban cards
    (.lead-mini-card) and the list view rows (.lv-row). Included from walite.partials.lead-panel.
--}}
<style>
    /* Steady green fill = "came in through WhatsApp". Kept separate from SetuCRM's
       pulsing left-border accent for an unread reply, so both can show at once. */
    .lead-mini-card.wl-wa-origin {
        background: color-mix(in srgb, #25d366 14%, var(--bs-body-bg));
        border-color: color-mix(in srgb, #25d366 50%, var(--bs-border-color));
    }
    .lead-mini-card.wl-wa-origin:hover {
        background: color-mix(in srgb, #25d366 20%, var(--bs-body-bg));
        border-color: #25d366;
    }
    .lv-row.wl-wa-origin > td { background: color-mix(in srgb, #25d366 10%, var(--bs-body-bg)); }
    .wl-origin-badge { display: inline-flex; align-items: center; gap: 3px; margin-right: 4px; padding: 0 6px; border-radius: 999px;
        font-size: 0.62rem; font-weight: 700; line-height: 1.5; color: #fff; background: #25d366; vertical-align: middle; white-space: nowrap; }
</style>
<script>
(function () {
    const URL_ = @json(route('walite.board.leads'));
    const BADGE = '<span class="wl-origin-badge" title="This lead came in through WhatsApp"><i class="fab fa-whatsapp"></i> WA</span>';
    let ids = new Set(), timer = null, inflight = false;

    function apply() {
        document.querySelectorAll('.lead-mini-card[data-lead-id]').forEach((el) => {
            const want = ids.has(el.getAttribute('data-lead-id'));
            const has = el.classList.contains('wl-wa-origin');
            if (want && !has) {
                el.classList.add('wl-wa-origin');
                const slot = el.querySelector('.lmc-lead-title > .d-inline-flex') || el.querySelector('.lmc-lead-title');
                if (slot && !slot.querySelector('.wl-origin-badge')) slot.insertAdjacentHTML('afterbegin', BADGE);
            } else if (!want && has) {
                el.classList.remove('wl-wa-origin');
                el.querySelectorAll('.wl-origin-badge').forEach((b) => b.remove());
            }
        });
        document.querySelectorAll('.lv-row[data-lead-id]').forEach((el) => {
            const want = ids.has(el.getAttribute('data-lead-id'));
            el.classList.toggle('wl-wa-origin', want);
            const cell = el.querySelector('.lv-lead-title');
            const badge = cell && cell.querySelector('.wl-origin-badge');
            if (want && cell && !badge) cell.insertAdjacentHTML('afterbegin', BADGE);
            if (!want && badge) badge.remove();
        });
    }

    async function sync() {
        if (inflight) return;
        inflight = true;
        try {
            const res = await fetch(URL_, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (res.ok) {
                const data = await res.json();
                ids = new Set((data.lead_ids || []).map(String));
                apply();
            }
        } catch (e) { /* board works without it */ }
        inflight = false;
    }

    // Cards are re-rendered by AJAX (filters, "load more", drag between stages):
    // re-apply right away, and re-check the server shortly after, because a card
    // dragged out of its entry stage should lose the colour.
    let debounce = null;
    const observer = new MutationObserver((mutations) => {
        const touched = mutations.some((m) => [...m.addedNodes].some((n) => n.nodeType === 1 &&
            (n.matches('.lead-mini-card, .lv-row') || n.querySelector('.lead-mini-card, .lv-row'))));
        if (!touched) return;
        apply();
        clearTimeout(debounce);
        debounce = setTimeout(sync, 800);
    });

    document.addEventListener('DOMContentLoaded', () => {
        sync();
        observer.observe(document.body, { childList: true, subtree: true });
        timer = setInterval(() => { if (!document.hidden) sync(); }, 30000);
    });
    window.syncWaLiteBoard = sync;
})();
</script>
