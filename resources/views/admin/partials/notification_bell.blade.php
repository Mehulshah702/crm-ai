@php
    $__notifUser = auth()->user();
    $__notifIsTenantAdmin = $__notifUser && ($__notifUser->id === ($__notifUser->admin_id ?? $__notifUser->id));
    $__canViewNotifications = $__notifUser && ($__notifIsTenantAdmin || $__notifUser->can('notification.view'));
@endphp

@if($__canViewNotifications)
  {{-- In-app notification bell. Populated + polled by notifications JS in scripts.blade.php. --}}
  <style>
    /* Badge lives on the wrapper (not inside the button) — the button clips
       overflow for its ripple effect, which would otherwise cut the badge. */
    #notifBellWrap { position: relative; }
    #notifBellWrap .notif-badge {
      position: absolute;
      top: 2px;
      right: 2px;
      min-width: 16px;
      height: 16px;
      padding: 0 4px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.6rem;
      font-weight: 700;
      line-height: 1;
      color: #fff;
      background: #f34e4e;
      border: 2px solid var(--bs-body-bg, #fff);
      border-radius: 999px;
      pointer-events: none;
      z-index: 5;
    }
    #notifList .notif-item { border: 0; border-bottom: 1px solid rgba(0,0,0,.05); transition: background-color .12s ease; }
    #notifList .notif-item:last-child { border-bottom: 0; }
    #notifList .notif-item:hover { background-color: rgba(var(--bs-primary-rgb), 0.06); }
    #notifList .notif-item.notif-unread { background-color: rgba(var(--bs-primary-rgb), 0.035); }
    /* Soft circular channel icon (matches the toast) */
    .notif-ico-wrap { flex: 0 0 auto; width: 32px; height: 32px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center; font-size: 0.9rem; }
    .notif-ico-whatsapp { background: #e7f8ee; color: #25D366; }
    .notif-ico-sms      { background: #ecebfb; color: var(--bs-primary); }
    .notif-ico-email    { background: #fdf1e3; color: #f39c12; }
    .notif-ico-default  { background: #f0f0f0; color: #888; }
    /* Small unread dot (replaces the oversized badge blob) */
    .notif-dot { flex: 0 0 auto; width: 8px; height: 8px; border-radius: 50%; background: var(--bs-primary); align-self: center; }
    #notifBellWrap .dropdown-menu { border: 1px solid rgba(0,0,0,.06); box-shadow: 0 10px 40px rgba(0,0,0,.12); }
    #notifMarkAll { font-size: 0.75rem; font-weight: 600; }
  </style>
  <div class="dropdown text-end"
       id="notifBellWrap"
       data-feed-url="{{ route('admin.notifications.feed') }}"
       data-read-all-url="{{ route('admin.notifications.read_all') }}"
       data-read-url-template="{{ url('notifications') }}/__ID__/read"
       data-view-all-url="{{ route('admin.notifications.index') }}">
    <button type="button"
            class="btn btn-icon btn-action-gray rounded-circle waves-effect waves-light position-relative"
            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Notifications">
      <svg width="24" height="25" viewBox="0 0 24 25" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M18.7491 10.2096V9.50497C18.7491 5.63623 15.7274 2.5 12 2.5C8.27256 2.5 5.25087 5.63623 5.25087 9.50497V10.2096C5.25087 11.0552 5.00972 11.8818 4.5578 12.5854L3.45036 14.3095C2.43882 15.8843 3.21105 18.0249 4.97036 18.5229C9.57274 19.8257 14.4273 19.8257 19.0296 18.5229C20.789 18.0249 21.5612 15.8843 20.5496 14.3095L19.4422 12.5854C18.9903 11.8818 18.7491 11.0552 18.7491 10.2096Z" stroke="var(--bs-heading-color)" stroke-width="2" />
        <path opacity="0.5" d="M7.5 19.5C8.15503 21.2478 9.92246 22.5 12 22.5C14.0775 22.5 15.845 21.2478 16.5 19.5" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round" />
      </svg>
    </button>
    <span id="notifBadge" class="notif-badge d-none">0</span>

    <div class="dropdown-menu dropdown-menu-lg-end p-0 mt-2" style="width: 340px;">
      <div class="px-3 py-3 border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Notifications
          <span id="notifHeaderCount" class="badge badge-sm rounded-pill bg-primary ms-1 d-none">0</span>
        </h6>
        <a href="javascript:void(0);" id="notifMarkAll" class="text-primary small text-decoration-none">Mark all read</a>
      </div>

      <div class="p-2" style="max-height: 340px;" data-simplebar>
        <ul class="list-group list-group-flush" id="notifList">
          <li class="list-group-item text-center text-muted small py-4" id="notifEmpty">
            <i class="fi fi-rr-bell" style="font-size:1.6rem; opacity:.4; display:block; margin-bottom:.4rem;"></i>
            No notifications yet.
          </li>
        </ul>
      </div>

      <div class="p-2 border-top">
        <a href="{{ route('admin.notifications.index') }}" class="btn w-100 btn-sm btn-outline-primary waves-effect waves-light">View all notifications</a>
      </div>
    </div>
  </div>
@endif
