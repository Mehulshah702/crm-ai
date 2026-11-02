<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="theme-color" content="#5955D1">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') | SetuCRM</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/images/apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com/">
  <link rel="preconnect" href="https://fonts.gstatic.com/" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('assets/libs/fontawesome/css/all.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
  <style>
    :root {
        --primary-color: #5955D1;
        --text-dark: #1a1a3a;
        --text-muted: #6b7280;
    }
    body {
        font-family: 'Instrument Sans', sans-serif;
    }
    .navbar-brand {
        font-weight: 800;
        font-size: 1.5rem;
        color: var(--text-dark) !important;
        letter-spacing: -0.5px;
    }
    .btn-login {
        color: var(--primary-color) !important;
        font-weight: 600;
        text-decoration: none;
        padding: 0.5rem 1rem;
        border-radius: 8px;
    }
    .btn-login:hover { background-color: rgba(89, 85, 209, 0.08); }
    .legal-content h1 {
        font-size: 2.25rem;
        font-weight: 800;
        color: var(--text-dark);
        margin-bottom: 0.5rem;
    }
    .legal-content .updated-at {
        color: var(--text-muted);
        margin-bottom: 2.5rem;
    }
    .legal-content h2 {
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--text-dark);
        margin-top: 2.25rem;
        margin-bottom: 0.9rem;
    }
    .legal-content p, .legal-content li {
        color: #374151;
        line-height: 1.75;
    }
    .legal-content ul { padding-left: 1.25rem; }
    .legal-content li { margin-bottom: 0.5rem; }
    .legal-content a { color: var(--primary-color); }
    .placeholder-field {
        background-color: #fef3c7;
        padding: 0.05rem 0.35rem;
        border-radius: 4px;
    }
  </style>
</head>

<body class="bg-white">
  <nav class="navbar navbar-expand-lg bg-white py-3 border-bottom">
    <div class="container">
      <a class="navbar-brand" href="{{ url('/') }}">SetuCRM</a>
      <div class="ms-auto">
        <a href="{{ url('/') }}" class="btn-login"><i class="fa-solid fa-arrow-left me-1"></i> Back to Home</a>
      </div>
    </div>
  </nav>

  <main class="container py-5">
    <div class="row justify-content-center">
      <div class="col-lg-9 legal-content">
        @yield('content')
      </div>
    </div>
  </main>

  @include('partials.site-footer')

  <script src="{{ asset('assets/libs/global/global.min.js') }}"></script>
</body>
</html>
