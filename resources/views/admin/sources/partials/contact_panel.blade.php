{{-- CSS for Contact Panel --}}
@push('css')
<style>
    #contactDetailView {
        position: fixed;
        top: 0;
        right: 0;
        width: 400px;
        height: 100vh;
        background: var(--bs-body-bg);
        border-left: 1px solid var(--bs-border-color);
        box-shadow: -5px 0 25px rgba(0,0,0,0.1);
        z-index: 1090;
        display: none;
        flex-direction: column;
        transform: translateX(100%);
        transition: transform 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.05);
    }

    #contactDetailView.is-open {
        display: flex;
        transform: translateX(0);
    }

    .cp-header {
        background: var(--bs-primary);
        color: #fff;
        padding: 1rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .cp-title {
        font-size: 1rem;
        font-weight: 600;
        margin: 0;
    }

    .cp-close-btn {
        background: rgba(255,255,255,0.1);
        border: 1px solid rgba(255,255,255,0.2);
        color: #fff;
        width: 30px;
        height: 30px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s;
    }

    .cp-close-btn:hover {
        background: rgba(231, 76, 60, 0.3);
        border-color: rgba(231, 76, 60, 0.5);
    }

    .cp-body {
        flex: 1;
        overflow-y: auto;
        padding: 1.5rem;
    }

    .cp-section-title {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--bs-secondary-color);
        letter-spacing: 0.05em;
        margin-bottom: 1rem;
        border-bottom: 1px solid var(--bs-border-color);
        padding-bottom: 0.5rem;
    }

    .cp-info-row {
        display: flex;
        margin-bottom: 0.8rem;
        font-size: 0.85rem;
    }

    .cp-info-label {
        width: 120px;
        color: var(--bs-secondary-color);
        flex-shrink: 0;
    }

    .cp-info-value {
        color: var(--bs-body-color);
        font-weight: 500;
    }

    .cp-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0,0,0,0.3);
        z-index: 1089;
        display: none;
    }

    .cp-overlay.is-open {
        display: block;
    }

    .cp-badge {
        font-size: 0.7rem;
        padding: 2px 8px;
        border-radius: 4px;
        background: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-primary);
        font-weight: 600;
    }


</style>
@endpush

{{-- Overlay --}}
<div class="cp-overlay" id="contactPanelOverlay"></div>

{{-- Contact Detail Panel --}}
<div id="contactDetailView">
    <div class="cp-header">
        <h6 class="cp-title text-white" id="cpContactName">Contact Details</h6>
        <button type="button" class="cp-close-btn" id="contactPanelClose">
            <i class="fi fi-rr-cross"></i>
        </button>
    </div>
    <div class="cp-body">
        <div class="cp-section">
            <h6 class="cp-section-title">Basic Information</h6>
            <div class="cp-info-row">
                <span class="cp-info-label">Full Name:</span>
                <span class="cp-info-value" id="cpDetailName">-</span>
            </div>
            <div id="cpPhoneContainer">
                {{-- Phones will be injected here --}}
            </div>
            <div id="cpEmailContainer">
                {{-- Emails will be injected here --}}
            </div>
        </div>

        <div class="cp-section mt-4">
            <h6 class="cp-section-title">Source & Stage</h6>
            <div class="cp-info-row">
                <span class="cp-info-label">Source:</span>
                <span class="cp-info-value"><span class="cp-badge" id="cpDetailSource">-</span></span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Current Stage:</span>
                <span class="cp-info-value" id="cpDetailStage">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Received At:</span>
                <span class="cp-info-value" id="cpDetailDate">-</span>
            </div>
        </div>

        <div class="cp-section mt-4">
            <h6 class="cp-section-title">Identity & Location</h6>
            <div class="cp-info-row">
                <span class="cp-info-label">PAN No:</span>
                <span class="cp-info-value" id="cpDetailPan">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Aadhaar No:</span>
                <span class="cp-info-value" id="cpDetailAadhaar">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Address:</span>
                <span class="cp-info-value" id="cpDetailAddress">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">City:</span>
                <span class="cp-info-value" id="cpDetailCity">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Taluka:</span>
                <span class="cp-info-value" id="cpDetailTaluka">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">District:</span>
                <span class="cp-info-value" id="cpDetailDistrict">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">State:</span>
                <span class="cp-info-value" id="cpDetailState">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Country:</span>
                <span class="cp-info-value" id="cpDetailCountry">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Zip Code:</span>
                <span class="cp-info-value" id="cpDetailZip">-</span>
            </div>
        </div>

        <div class="cp-section mt-4">
            <h6 class="cp-section-title">Logistics & Others</h6>
            <div class="cp-info-row">
                <span class="cp-info-label">Transport:</span>
                <span class="cp-info-value" id="cpDetailTransport">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Branding:</span>
                <span class="cp-info-value" id="cpDetailBranding">-</span>
            </div>
            <div class="cp-info-row">
                <span class="cp-info-label">Destination:</span>
                <span class="cp-info-value" id="cpDetailDestination">-</span>
            </div>
        </div>

        <div class="cp-section mt-4" id="cpMetaDetailSection" style="display:none;">
            <h6 class="cp-section-title d-flex align-items-center gap-2">
                Meta Detail
            </h6>
            <div id="cpMetaDetailList">
                {{-- injected by JS --}}
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    $(document).ready(function() {
        function openContactPanel(contactId) {
            // Show loading or clear old data
            $('#cpDetailName').text('Loading...');
            $('#cpPhoneContainer').empty();
            $('#cpEmailContainer').empty();

            $('#contactDetailView').addClass('is-open');
            $('#contactPanelOverlay').addClass('is-open');

            $.get('{{ url("datasource/contacts") }}/' + contactId, function(res) {
                if (res.success) {
                    var c = res.contact;
                    $('#cpDetailName').text(c.name || '-');
                    $('#cpDetailSource').text(c.source ? c.source.name : '-');
                    $('#cpDetailStage').text(c.datasource_stage ? c.datasource_stage.name : '-');

                    var dateStr = '-';
                    if (c.created_at) {
                        var d = new Date(c.created_at);
                        dateStr = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) +
                                  ', ' + d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
                    }
                    $('#cpDetailDate').text(dateStr);

                    $('#cpDetailPan').text(c.pan_no || '-');
                    $('#cpDetailAadhaar').text(c.adhaar_no || '-');
                    $('#cpDetailAddress').text(c.address || '-');
                    $('#cpDetailCity').text(c.city || '-');
                    $('#cpDetailTaluka').text(c.taluka || '-');
                    $('#cpDetailDistrict').text(c.district || '-');
                    $('#cpDetailState').text(c.state || '-');
                    $('#cpDetailCountry').text(c.country || '-');
                    $('#cpDetailZip').text(c.zip_code || '-');

                    $('#cpDetailTransport').text(c.transport ? c.transport.name : '-');
                    $('#cpDetailBranding').text(c.brandings && c.brandings.length ? c.brandings.map(function(b){ return b.name; }).join(', ') : '-');
                    $('#cpDetailDestination').text(c.destination || '-');

                    // Phones
                    if (c.phones && c.phones.length) {
                        c.phones.forEach(function(p) {
                            $('#cpPhoneContainer').append(`
                                <div class="cp-info-row">
                                    <span class="cp-info-label">${p.type || 'Phone'}:</span>
                                    <span class="cp-info-value">${p.phone}</span>
                                </div>
                            `);
                        });
                    }

                    // Emails
                    if (c.emails && c.emails.length) {
                        c.emails.forEach(function(e) {
                            $('#cpEmailContainer').append(`
                                <div class="cp-info-row">
                                    <span class="cp-info-label">${e.type || 'Email'}:</span>
                                    <span class="cp-info-value">${e.email}</span>
                                </div>
                            `);
                        });
                    }

                    // Meta Detail
                    $('#cpMetaDetailSection').hide();
                    $('#cpMetaDetailList').empty();
                    if (c.meta_detail && typeof c.meta_detail === 'object' && Object.keys(c.meta_detail).length > 0) {
                        $('#cpMetaDetailSection').show();
                        Object.entries(c.meta_detail).forEach(function([key, value]) {
                            var displayValue = (value !== null && value !== undefined) ? String(value) : '-';
                            if (typeof value === 'object') {
                                displayValue = JSON.stringify(value);
                            }
                            // Format key: replace underscores/hyphens with spaces and title-case
                            var displayKey = key.replace(/[_\-]/g, ' ').replace(/\b\w/g, function(c) { return c.toUpperCase(); });
                            $('#cpMetaDetailList').append(`
                                <div class="cp-info-row">
                                    <span class="cp-info-label">${displayKey}:</span>
                                    <span class="cp-info-value">${displayValue}</span>
                                </div>
                            `);
                        });
                    }
                }
            });
        }

        function closeContactPanel() {
            $('#contactDetailView').removeClass('is-open');
            $('#contactPanelOverlay').removeClass('is-open');
        }

        $(document).on('click', '.contact-card', function(e) {
            // Don't trigger if clicking on the convert button
            if ($(e.target).closest('.convert-to-lead-btn').length) return;

            var contactId = $(this).data('contact-id');
            if (contactId) {
                // Full lead panel (timeline, notes, WhatsApp…); the read-only
                // contact panel stays as a fallback.
                if (window.openDsLead) window.openDsLead(contactId); else openContactPanel(contactId);
            }
        });

        // Also for list view
        $(document).on('click', '.src-name-cell', function(e) {
            var contactId = $(this).closest('tr').data('id');
            if (contactId) {
                if (window.openDsLead) window.openDsLead(contactId); else openContactPanel(contactId);
            }
        });

        $('#contactPanelClose, #contactPanelOverlay').on('click', closeContactPanel);
    });
</script>
@endpush
