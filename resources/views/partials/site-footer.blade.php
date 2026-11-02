<footer class="site-footer py-5 mt-auto border-top">
  <div class="container">
    <div class="row gy-4">
      <div class="col-lg-4">
        <a class="navbar-brand d-inline-block mb-2" href="{{ url('/') }}">SetuCRM</a>
        <p class="text-muted small mb-0" style="max-width: 320px;">
          Modern CRM for ambitious teams — pipelines, contacts, and multi-channel outreach in one place.
        </p>
      </div>
      <div class="col-6 col-lg-4">
        <h6 class="footer-heading">Product</h6>
        <ul class="list-unstyled">
          <li><a href="{{ url('/') }}">Home</a></li>
          <li><a href="{{ route('login') }}">Login</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-4">
        <h6 class="footer-heading">Legal</h6>
        <ul class="list-unstyled">
          <li><a href="{{ route('legal.privacy-policy') }}">Privacy Policy</a></li>
          <li><a href="{{ route('legal.terms-of-service') }}">Terms of Service</a></li>
        </ul>
      </div>
    </div>
    <hr class="my-4">
    <p class="text-muted small mb-0">&copy; {{ date('Y') }} SetuCRM. All rights reserved.</p>
  </div>
</footer>

<style>
  .site-footer { background-color: #fafafa; }
  .footer-heading {
    font-size: 0.85rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-dark, #1a1a3a);
    margin-bottom: 1rem;
  }
  .site-footer ul li { margin-bottom: 0.5rem; }
  .site-footer ul li a {
    color: var(--text-muted, #6b7280);
    text-decoration: none;
    font-size: 0.95rem;
    transition: color 0.2s;
  }
  .site-footer ul li a:hover { color: var(--primary-color, #5955D1); }
</style>
