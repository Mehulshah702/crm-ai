<!DOCTYPE html>
<html lang="en">
<head>
  @include('superadmin.partials.head')
</head>
<body>
  <div class="page-layout">
    @include('superadmin.partials.header')
    @include('superadmin.partials.sidebar')

    <main class="app-wrapper">
      <div class="container-fluid">
        @yield('content')
      </div>
    </main>
    
    @include('superadmin.partials.footer')
  </div>

  @include('superadmin.partials.scripts')
</body>
</html>

