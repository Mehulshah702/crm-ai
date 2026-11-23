{{--
    Data Source contacts open in the same lead panel as every pipeline lead
    (timeline, notes, WhatsApp, reminders, orders, reports, calls, AI card,
    summary). The contact gets a real lead in the hidden Data Source mirror
    pipeline on first open — see App\Services\DataSourceLeads.
--}}
@push('css')
<style>
    #dsLeadOverlay {
        position: fixed;
        inset: 70px 0 0 0;
        z-index: 1040;
        background: var(--bs-body-bg);
        display: none;
        flex-direction: column;
        padding: .5rem .5rem 1.25rem;
    }
    #dsLeadOverlay.is-open { display: flex; }
    #dsLeadOverlay #leadDetailView { flex: 1; min-height: 0; }
    .ds-lead-notice {
        display: none; align-items: center; gap: .5rem; flex-wrap: wrap;
        background: var(--bs-warning-bg-subtle); color: var(--bs-warning-text-emphasis);
        border: 1px solid var(--bs-warning-border-subtle); border-radius: 8px;
        padding: .45rem .75rem; margin-bottom: .5rem; font-size: .82rem;
    }
    .ds-lead-notice.is-on { display: flex; }
    .ds-lead-notice a { font-weight: 600; }
</style>
@endpush

<div id="dsLeadOverlay" aria-hidden="true">
    <div class="ds-lead-notice" id="dsLeadNotice">
        <i class="fi fi-rr-info"></i><span id="dsLeadNoticeText"></span>
        <a href="#" id="dsLeadNoticeLink" style="display:none;">Open in its pipeline →</a>
    </div>
    @include('admin.pipeline.partials.lead_panel')
    @includeIf('walite.partials.lead-panel')
    @includeIf('leadmail.partials.lead-panel')
</div>

@push('scripts')
<script>
    (function() {
        var overlay = document.getElementById('dsLeadOverlay');

        function notice(text, link) {
            var box = document.getElementById('dsLeadNotice');
            document.getElementById('dsLeadNoticeText').textContent = text || '';
            var a = document.getElementById('dsLeadNoticeLink');
            a.style.display = link ? '' : 'none';
            if (link) a.href = link;
            box.classList.toggle('is-on', !!text);
        }

        function show(leadId, stageId, stageName) {
            overlay.classList.add('is-open');
            overlay.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            window.openLeadPanel(stageId, stageName || '', leadId);
        }

        /* Open a Data Source contact as a lead. */
        window.openDsLead = function(contactId) {
            notice('');
            jQuery.ajax({
                url: '{{ url('datasource/contacts') }}/' + contactId + '/lead',
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (!res.success) return;
                    if (res.notice) notice(res.notice, res.pipeline_url);
                    show(res.lead_id, res.stage_id, res.stage_name);
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not open this contact.';
                    if (typeof Swal !== 'undefined') Swal.fire({ icon: 'error', title: msg }); else alert(msg);
                }
            });
        };

        // Closing the lead panel closes the overlay too.
        var baseClose = window.closeLeadPanel;
        window.closeLeadPanel = function() {
            if (typeof baseClose === 'function') baseClose.apply(this, arguments);
            setTimeout(function() {
                overlay.classList.remove('is-open');
                overlay.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                notice('');
            }, 320);
        };

        // ?lead_id=… (e.g. after saving, or from a duplicate-lead link) reopens it.
        jQuery(function() {
            var params = new URLSearchParams(window.location.search);
            var leadId = params.get('lead_id');
            if (leadId) setTimeout(function() { show(leadId, null, ''); }, 400);
        });
    })();
</script>
@endpush
