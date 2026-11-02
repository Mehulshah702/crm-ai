{{--
    WhatsApp panel for a lead. Put this where the lead's tabs/timeline are rendered:
        @include('walite.partials.lead-chat', ['leadId' => $lead->id])
    It loads itself over AJAX, so it also works inside a modal or a tab that opens later.
--}}
@include('walite.partials.assets')
@php($wlId = 'wl-lead-'.$leadId.'-'.\Illuminate\Support\Str::random(4))
<div class="card mb-3 wl-wrap" id="{{ $wlId }}">
    <div class="card-header d-flex flex-wrap align-items-center gap-2 py-2">
        <span class="fw-semibold"><i class="fa-brands fa-whatsapp text-success"></i> WhatsApp</span>
        <span class="small text-muted" data-phone></span>
        <div class="ms-auto d-flex align-items-center gap-2">
            <label class="small text-muted mb-0" for="{{ $wlId }}-acc">Send from</label>
            <select class="form-select form-select-sm" style="width:auto" id="{{ $wlId }}-acc" data-account></select>
        </div>
    </div>
    <div data-box style="height: 420px; display:flex; flex-direction:column;"></div>
</div>
<script>
(function () {
    const card = document.getElementById(@json($wlId));
    const box = card.querySelector('[data-box]');
    const select = card.querySelector('[data-account]');
    const phone = card.querySelector('[data-phone]');
    let accounts = [];
    let filled = false;

    const thread = new WaLite.Thread(box, {
        fetchUrl: @json(route('walite.lead.messages', ['leadId' => $leadId])),
        sendUrl: @json(route('walite.lead.send', ['leadId' => $leadId])),
        pollMs: {{ (int) config('walite.poll_ms', 5000) }},
        showAccount: true,
        sendExtra: () => ({ account_id: select.value }),
        canSend: () => {
            if (!select.value) return 'You have no WhatsApp account to send from. Ask your admin to set one up under WhatsApp Lite.';
            const acc = accounts.find((a) => String(a.id) === select.value);
            return acc && !acc.connected ? `"${acc.name}" is not connected (${acc.label}). Reconnect it under WhatsApp Lite → Accounts.` : true;
        },
        onData: (data) => {
            accounts = data.accounts || accounts;
            if (data.phone) phone.textContent = '+' + String(data.phone).replace(/^\+/, '');
            if (!filled && data.accounts) {
                select.innerHTML = accounts.length
                    ? accounts.map((a) => `<option value="${a.id}">${WaLite.esc(a.name)}${a.connected ? '' : ' (' + WaLite.esc(a.label) + ')'}</option>`).join('')
                    : '<option value="">No account</option>';
                if (data.default_account_id) select.value = data.default_account_id;
                filled = true;
            }
        },
    });
    box.firstElementChild.style.flex = '1';
})();
</script>
