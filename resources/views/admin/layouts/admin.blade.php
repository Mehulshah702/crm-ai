<!DOCTYPE html>
<html lang="en" {!! \App\SetuUi\UiStyle::htmlAttributes() !!}>
<head>
  @include('admin.partials.head')
</head>
<body>
  <div class="page-layout">
    @include('admin.partials.header')
    @include('admin.partials.sidebar')

    <main class="app-wrapper">
      <div class="container-fluid">
        @if (session()->has('impersonator_id'))
          <div class="alert alert-warning d-flex align-items-center justify-content-between mt-3" role="alert">
            <span><i class="fi fi-rr-info me-1"></i> You are logged in as <strong>{{ auth()->user()->name }}</strong>.</span>
            <a href="{{ route('return-to-superadmin') }}" class="btn btn-sm btn-dark waves-effect waves-light">
              Return to Super Admin
            </a>
          </div>
        @endif
        @yield('content')
      </div>
    </main>
    
    @include('admin.partials.footer')
  </div>

  @auth
    @include('admin.partials.followup_popup')
    @include('admin.partials.whatsapp_followup_popup')
  @endauth

  @auth @include('setu-ui.switcher') @endauth
  @include('admin.partials.scripts')

  @auth
    @include('admin.partials.reminder_popup')
  @endauth
</body>
</html>

