<script src="{{ asset('assets/libs/global/global.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="{{ asset('assets/libs/sortable/Sortable.min.js') }}"></script>
<script src="{{ asset('assets/libs/chartjs/chart.js') }}"></script>
<script src="{{ asset('assets/libs/flatpickr/flatpickr.min.js') }}"></script>
<script src="{{ asset('assets/libs/apexcharts/apexcharts.min.js') }}"></script>
<script src="{{ asset('assets/libs/datatables/datatables.min.js') }}"></script>
<script src="{{ asset('assets/js/dashboard/sales.js') }}"></script>
<script src="{{ asset('assets/js/plugins/datatable.js') }}"></script>
<script src="{{ asset('assets/js/appSettings.js') }}"></script>
<script src="{{ asset('assets/js/main.js') }}"></script>
<script>window.SETU_UI_TOTALS_URL = @json(route('setu-ui.stage-totals'));</script>
<script>window.SETU_UI_EXPORT_URL = @json(route('setu-ui.leads.export'));</script>
<script>window.SETU_UI_BASE = @json(rtrim(url('/'), '/'));</script>
@auth<script>window.SETU_PERMS = {!! json_encode(\App\SetuPro\Services\Perm::forJs()) !!};</script>@endauth
<script src="{{ asset('assets/js/setu-toast.js') }}?v=1"></script>
<script src="{{ asset('assets/js/setu-pro.js') }}?v=4" defer></script>
<script src="{{ asset('assets/js/setu-groups.js') }}?v=6" defer></script>
<script src="{{ asset('assets/js/setu-menu.js') }}?v=2" defer></script>
<script src="{{ asset('assets/js/setu-board.js') }}?v=4" defer></script>
<script src="{{ asset('assets/js/setu-v3.js') }}?v=16" defer></script>
<script src="{{ asset('assets/js/setu-kommo.js') }}?v=16" defer></script>
<script src="{{ asset('assets/js/setu-pipeline.js') }}?v=16" defer></script>
<script src="{{ asset('assets/js/setu-ui.js') }}?v=16"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
@stack('scripts')

<style>
    .swal2-popup {
        border-radius: 15px !important;
        font-family: 'Instrument Sans', sans-serif !important;
        padding: 2rem !important;
    }
    .swal2-title {
        font-weight: 700 !important;
        color: #1a1a1a !important;
        font-size: 1.5rem !important;
    }
    .swal2-html-container {
        color: #666 !important;
        font-size: 1rem !important;
    }
    .swal2-styled.swal2-confirm {
        background-color: var(--bs-primary) !important;
        border-radius: 8px !important;
        padding: 10px 24px !important;
        font-weight: 600 !important;
        box-shadow: 0 4px 11px rgba(var(--bs-primary-rgb), 0.35) !important;
    }
    .swal2-styled.swal2-cancel {
        background-color: #f34e4e !important;
        border-radius: 8px !important;
        padding: 10px 24px !important;
        font-weight: 600 !important;
    }
    .swal2-icon {
        border-width: 2px !important;
    }

    /* Compact notification toast — overrides the large global swal2 sizing. */
    .swal2-popup.notif-toast {
        width: 350px !important;
        padding: 12px 14px !important;
        border-radius: 12px !important;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.14) !important;
        cursor: pointer;
    }
    .notif-toast .swal2-html-container {
        margin: 0 !important;
        padding: 0 !important;
        font-size: 0.82rem !important;
        color: #1a1a1a !important;
        text-align: left !important;
        overflow: visible !important;
    }
    .notif-toast .notif-toast-row { display: flex; align-items: flex-start; gap: 10px; }
    .notif-toast .notif-toast-ico {
        flex: 0 0 auto; width: 30px; height: 30px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: #e7f8ee; color: #25D366; font-size: 0.95rem;
    }
    .notif-toast .notif-toast-title { font-weight: 700; font-size: 0.85rem; color: #1a1a1a; line-height: 1.25; }
    .notif-toast .notif-toast-body {
        font-weight: 400; font-size: 0.78rem; color: #6b6b6b; margin-top: 2px; line-height: 1.3;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .notif-toast .swal2-timer-progress-bar { background: #25D366 !important; }
</style>

<style>
    /* Keep the searchable picker the same height as the "+ Contact Name" chips. */
    .product-variable-select + .select2-container .select2-selection--single {
        height: 24px;
        border-color: var(--bs-primary);
        border-radius: 4px;
    }
    .product-variable-select + .select2-container .select2-selection--single .select2-selection__rendered {
        line-height: 22px;
        font-size: 11px;
        padding-left: 8px;
        padding-right: 20px;
        color: var(--bs-primary);
    }
    .product-variable-select + .select2-container .select2-selection--single .select2-selection__arrow {
        height: 22px;
    }
    .product-variable-dropdown .select2-results__option {
        font-size: 12px;
        padding: 4px 8px;
    }
    .product-variable-dropdown .select2-results__group {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .3px;
        color: #6b6b6b;
    }
</style>

<script>
    // Product variable picker (see partials/product_variable_select.blade.php).
    // Lives here because the same picker is rendered by several template
    // editors, some of which build their steps in JS.

    function initProductVariableSelect(el) {
        var $el = $(el);
        if ($el.hasClass('select2-hidden-accessible')) return;

        // Inside a modal the dropdown has to be parented to it, or the modal's
        // focus trap swallows clicks on the results.
        var $modal = $el.closest('.modal');

        $el.select2({
            width: '180px',
            placeholder: '+ Product',
            dropdownParent: $modal.length ? $modal : $(document.body),
            dropdownCssClass: 'product-variable-dropdown',
        });
    }

    // Template editors append steps long after page load, so a picker upgrades
    // itself the first time it is touched rather than each editor remembering
    // to initialise it.
    $(document).on('mousedown focusin', '.product-variable-select:not(.select2-hidden-accessible)', function(e) {
        initProductVariableSelect(this);
        if (e.type === 'mousedown') {
            e.preventDefault(); // suppress the native dropdown we just replaced
            $(this).select2('open');
        }
    });

    $(document).on('change', '.product-variable-select', function() {
        var tag = this.value;

        // Back to the "+ Product" label, ready for the next insert. The
        // namespaced trigger repaints select2 without re-entering this handler.
        this.selectedIndex = 0;
        if ($(this).hasClass('select2-hidden-accessible')) {
            $(this).trigger('change.select2');
        }

        if (!tag) return;

        // The picker sits in the chip row directly above its own textarea.
        var $row = $(this).closest('div');
        var textarea = $row.nextAll('textarea').first().get(0) ||
            $row.parent().find('textarea').first().get(0);
        if (!textarea) return;

        var start = textarea.selectionStart !== undefined ? textarea.selectionStart : textarea.value.length;
        var end = textarea.selectionEnd !== undefined ? textarea.selectionEnd : textarea.value.length;
        textarea.value = textarea.value.slice(0, start) + tag + textarea.value.slice(end);

        var cursor = start + tag.length;
        textarea.focus();
        textarea.setSelectionRange(cursor, cursor);
    });

    $(document).ready(function() {
        // SweetAlert Delete Confirmation
        $(document).on('submit', '.delete-form', function(e) {
            e.preventDefault();
            var form = this;
            var customWarning = $(form).data('warning');
            var warningHtml = customWarning 
                ? '<div style="color: #f34e4e; font-weight: 600; background-color: #fff5f5; border: 1px solid #ffe5e5; padding: 12px; border-radius: 8px; font-size: 0.9rem; line-height: 1.4; margin-top: 10px;">' + customWarning + '</div>'
                : "You won't be able to revert this!";
            
            Swal.fire({
                title: 'Are you sure?',
                html: warningHtml,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#5955D1',
                cancelButtonColor: '#f34e4e',
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'No, cancel!',
                reverseButtons: true,
                customClass: {
                    confirmButton: 'btn btn-primary px-4 py-2 ms-2',
                    cancelButton: 'btn btn-danger px-4 py-2'
                },
                buttonsStyling: false
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
</script>

{{-- ── In-app notifications (navbar bell): polling + toast ─────────────── --}}
<script>
    (function () {
        var wrap = document.getElementById('notifBellWrap');
        if (!wrap) return; // bell only rendered for users who may view notifications

        var feedUrl        = wrap.dataset.feedUrl;
        var readAllUrl     = wrap.dataset.readAllUrl;
        var readUrlTpl     = wrap.dataset.readUrlTemplate; // contains __ID__
        var csrf           = document.querySelector('meta[name="csrf-token"]');
        var csrfToken      = csrf ? csrf.getAttribute('content') : '';
        var POLL_MS        = 25000;
        var lastMaxId      = 0;
        var primed         = false; // skip toasts on the very first load

        function esc(s) {
            return (s == null ? '' : String(s)).replace(/[&<>"']/g, function (c) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
            });
        }

        function channelIcon(channel) {
            switch (channel) {
                case 'whatsapp': return '<i class="fa-brands fa-whatsapp" style="color:#25D366;"></i>';
                case 'sms':      return '<i class="fi fi-rr-comment-alt" style="color:var(--bs-primary);"></i>';
                case 'email':    return '<i class="fi fi-rr-envelope" style="color:#f39c12;"></i>';
                default:         return '<i class="fi fi-rr-bell" style="color:#888;"></i>';
            }
        }

        function setBadge(count) {
            var badge  = document.getElementById('notifBadge');
            var hcount = document.getElementById('notifHeaderCount');
            var label  = count > 99 ? '99+' : String(count);
            if (badge) {
                badge.textContent = label;
                badge.classList.toggle('d-none', count <= 0);
            }
            if (hcount) {
                hcount.textContent = label;
                hcount.classList.toggle('d-none', count <= 0);
            }
        }

        function renderList(items) {
            var list  = document.getElementById('notifList');
            var empty = document.getElementById('notifEmpty');
            if (!list) return;

            list.querySelectorAll('.notif-item').forEach(function (n) { n.remove(); });

            if (!items.length) {
                if (empty) empty.style.display = '';
                return;
            }
            if (empty) empty.style.display = 'none';

            var known = { whatsapp: 1, sms: 1, email: 1 };
            items.forEach(function (n) {
                var li = document.createElement('li');
                li.className = 'list-group-item notif-item d-flex align-items-center gap-2 px-3 py-2' + (n.is_read ? '' : ' notif-unread');
                li.style.cursor = n.url ? 'pointer' : 'default';
                li.setAttribute('data-id', n.id);
                if (n.url) li.setAttribute('data-url', n.url);
                var icoClass = 'notif-ico-' + (known[n.channel] ? n.channel : 'default');
                li.innerHTML =
                    '<div class="notif-ico-wrap ' + icoClass + '">' + channelIcon(n.channel) + '</div>' +
                    '<div class="flex-grow-1" style="min-width:0;">' +
                        '<div class="fw-semibold text-dark text-truncate" style="font-size:.82rem;">' + esc(n.title) + '</div>' +
                        (n.body ? '<div class="text-muted text-truncate" style="font-size:.76rem;">' + esc(n.body) + '</div>' : '') +
                        '<div class="text-muted" style="font-size:.68rem;">' + esc(n.time_ago) + '</div>' +
                    '</div>' +
                    (n.is_read ? '' : '<span class="notif-dot"></span>');
                list.appendChild(li);
            });
        }

        function markRead(id) {
            if (!id) return;
            fetch(readUrlTpl.replace('__ID__', id), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            }).catch(function () {});
        }

        function showToast(items) {
            if (typeof Swal === 'undefined') return;

            var single = items.length === 1;
            var title  = single ? items[0].title : (items.length + ' new notifications');
            var body   = single ? (items[0].body || '') : 'Open the bell to review them.';
            var chan   = single ? items[0].channel : 'default';
            var url    = single ? items[0].url : null;

            var html =
                '<div class="notif-toast-row">' +
                    '<div class="notif-toast-ico">' + channelIcon(chan) + '</div>' +
                    '<div style="min-width:0; flex:1;">' +
                        '<div class="notif-toast-title">' + esc(title) + '</div>' +
                        (body ? '<div class="notif-toast-body">' + esc(body) + '</div>' : '') +
                    '</div>' +
                '</div>';

            Swal.fire({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 6000,
                timerProgressBar: true,
                html: html,
                customClass: { popup: 'notif-toast' },
                didOpen: function (toast) {
                    if (url) {
                        toast.addEventListener('click', function () { window.location.href = url; });
                    }
                }
            });
        }

        function poll() {
            fetch(feedUrl, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) throw new Error('feed ' + r.status); return r.json(); })
                .then(function (res) {
                    var items = (res && res.notifications) ? res.notifications : [];
                    setBadge(res && typeof res.unread_count === 'number' ? res.unread_count : 0);
                    renderList(items);

                    var maxId = items.reduce(function (m, n) { return Math.max(m, n.id); }, 0);
                    if (primed && maxId > lastMaxId) {
                        var fresh = items.filter(function (n) { return n.id > lastMaxId && !n.is_read; });
                        if (fresh.length) showToast(fresh);
                    }
                    lastMaxId = Math.max(lastMaxId, maxId);
                    primed = true;
                })
                .catch(function () { /* transient/403 — leave the bell as-is */ });
        }

        // Delegate item clicks → mark read then open the lead's channel tab.
        document.getElementById('notifList').addEventListener('click', function (e) {
            var li = e.target.closest('.notif-item');
            if (!li) return;
            var id  = li.getAttribute('data-id');
            var url = li.getAttribute('data-url');
            markRead(id);
            if (url) window.location.href = url;
        });

        // Mark all read.
        var markAllBtn = document.getElementById('notifMarkAll');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', function () {
                fetch(readAllUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                }).then(function () { poll(); }).catch(function () {});
            });
        }

        poll();
        setInterval(poll, POLL_MS);
    })();
</script>

