<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="theme-color" content="#5955D1">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>SetuCRM | Welcome</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/images/apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com/">
  <link rel="preconnect" href="https://fonts.gstatic.com/" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('assets/libs/flaticon/css/all/all.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/libs/lucide/lucide.css') }}">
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
    .nav-link {
        color: var(--text-muted) !important;
        font-weight: 500;
        font-size: 0.95rem;
        transition: color 0.2s;
    }
    .nav-link:hover {
        color: var(--primary-color) !important;
        transform: translateY(-1px);
    }
    .btn-login {
        color: var(--primary-color) !important;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s;
        padding: 0.5rem 1rem;
        border-radius: 8px;
    }
    .btn-login:hover {
        background-color: rgba(89, 85, 209, 0.08);
        color: #4a46b1 !important;
    }
    .btn-signup {
        background-color: var(--primary-color);
        color: white !important;
        font-weight: 600;
        padding: 0.8rem 2rem;
        border-radius: 12px;
        transition: all 0.3s;
        border: none;
    }
    .btn-signup:hover {
        background-color: #4a46b1;
        box-shadow: 0 4px 12px rgba(89, 85, 209, 0.25);
        transform: translateY(-2px);
    }
    .hero-section {
        min-height: calc(100vh - 80px);
        display: flex;
        align-items: center;
        background: radial-gradient(circle at top right, rgba(89, 85, 209, 0.05), transparent 40%),
                    radial-gradient(circle at bottom left, rgba(89, 85, 209, 0.05), transparent 40%);
    }
    .hero-title {
        font-size: 3.5rem;
        font-weight: 800;
        color: var(--text-dark);
        line-height: 1.1;
        margin-bottom: 1.5rem;
    }
    .hero-subtitle {
        font-size: 1.25rem;
        color: var(--text-muted);
        max-width: 600px;
        margin: 0 auto 2.5rem;
        line-height: 1.6;
    }
    .hero-image-wrapper {
        position: relative;
        padding: 20px;
    }
    .hero-image-wrapper::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: var(--primary-color);
        opacity: 0.05;
        filter: blur(100px);
        z-index: -1;
    }
  </style>
</head>

<body class="bg-white">
  <!-- Navbar -->
  <nav class="navbar navbar-expand-lg bg-white py-3">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center" href="{{ url('/') }}">
        SetuCRM
      </a>
      
      <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="navbarNav">
        <ul class="navbar-nav mx-auto gap-lg-4 mt-3 mt-lg-0">
          <li class="nav-item">
            <a class="nav-link" href="#">Features</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="#">Solutions</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="#">Pricing</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="#">Resources</a>
          </li>
        </ul>
        
        <div class="d-flex align-items-center gap-4 mt-3 mt-lg-0">
          @auth
            @if(auth()->user()->is_super_admin)
              <a href="{{ route('superadmin.dashboard') }}" class="btn-login">Dashboard</a>
            @else
              <a href="{{ route('admin.dashboard') }}" class="btn-login">Dashboard</a>
            @endif
          @else
            <a href="{{ route('login') }}" class="btn-login">Login</a>
          @endauth
        </div>
      </div>
    </div>
  </nav>

  <!-- Hero Section -->
  <main class="hero-section">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6 text-center text-lg-start mb-5 mb-lg-0">
                <h1 class="hero-title">Modern CRM for <span style="color: var(--primary-color)">Ambitious</span> Teams</h1>
                <p class="hero-subtitle">
                    Streamline your sales pipeline, track customer interactions, and grow your business with SetuCRM's intuitive platform.
                </p>
                <div class="d-flex flex-column flex-sm-row justify-content-center justify-content-lg-start gap-3">
                    @auth
                        @if(auth()->user()->is_super_admin)
                            <a href="{{ route('superadmin.dashboard') }}" class="btn btn-signup py-3 px-5 fs-5 shadow-sm">Go to Dashboard</a>
                        @else
                            <a href="{{ route('admin.dashboard') }}" class="btn btn-signup py-3 px-5 fs-5 shadow-sm">Go to Dashboard</a>
                        @endif
                    @else
                        <a href="{{ route('login') }}" class="btn btn-signup py-3 px-5 fs-5 shadow-sm">Login to Dashboard</a>
                    @endauth
                </div>
            </div>
            <div class="col-lg-6">
                <div class="hero-image-wrapper">
                    <img src="{{ asset('assets/images/vector2.svg') }}" alt="SetuCRM Dashboard Overview" class="img-fluid rounded-4 shadow-lg" style="transform: perspective(1000px) rotateY(-5deg) rotateX(2deg);">
                </div>
            </div>
        </div>
    </div>
  </main>

  @include('partials.site-footer')

  <script src="{{ asset('assets/libs/global/global.min.js') }}"></script>
  <script src="{{ asset('assets/js/main.js') }}"></script>
</body>
</html>
