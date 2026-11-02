@extends('layouts.legal')

@section('title', 'Terms of Service')

@section('content')
  <h1>Terms of Service</h1>
  <p class="updated-at">Last updated: {{ date('F j, Y') }}</p>

  <p>
    These Terms of Service ("Terms") govern access to and use of <strong>SetuCRM</strong> (the "Service"),
    provided by Unicrop Biochem Pvt. Ltd. (CIN: U24299GJ2022PTC129307), Ahmedabad, Gujarat, India ("SetuCRM",
    "we", "us", or "our"). By creating an account or otherwise using the Service, you agree to these Terms.
  </p>

  <h2>1. The Service</h2>
  <p>
    SetuCRM is a customer relationship management platform that helps businesses manage contacts, leads, and
    sales pipelines, and communicate with customers over WhatsApp, SMS, and email, including optional sync
    from Google Sheets.
  </p>

  <h2>2. Accounts</h2>
  <ul>
    <li>You must provide accurate information when your account is created and keep your credentials secure.</li>
    <li>Each organization ("tenant") is responsible for the users it invites and the actions taken under its account.</li>
    <li>You are responsible for all activity that occurs under your account.</li>
  </ul>

  <h2>3. Your Data</h2>
  <p>
    You retain ownership of the contacts, leads, and other data you upload to SetuCRM ("Customer Data"). You
    grant us a limited license to host, process, and transmit Customer Data solely to provide the Service to
    you. See our <a href="{{ route('legal.privacy-policy') }}">Privacy Policy</a> for how we handle data,
    including data accessed through Google APIs.
  </p>

  <h2>4. Acceptable Use</h2>
  <p>By using the Service, you agree not to:</p>
  <ul>
    <li>Use SetuCRM to send unsolicited, deceptive, or unlawful messages, including in violation of WhatsApp's Business Messaging Policy, applicable anti-spam laws, or do-not-contact regulations.</li>
    <li>Upload contact lists you do not have a lawful basis to message.</li>
    <li>Attempt to disrupt, reverse-engineer, or gain unauthorized access to the Service or other tenants' data.</li>
    <li>Use the Service to store or transmit unlawful, infringing, or harmful content.</li>
  </ul>
  <p>
    We may suspend or terminate accounts that violate this section, including to comply with requirements
    imposed by our messaging providers (e.g. Meta/WhatsApp, MSG91).
  </p>

  <h2>5. Third-Party Integrations</h2>
  <p>
    The Service integrates with third-party providers (including Google, for Drive/Sheets sync, and messaging
    providers for WhatsApp/SMS delivery). Your use of those integrations is also subject to the applicable
    third party's own terms. We are not responsible for the availability or behavior of third-party services.
  </p>

  <h2>6. Fees</h2>
  <p>
    Access to the Service may be subject to fees as agreed between you and SetuCRM separately (e.g. in an
    order form or subscription agreement). <span class="placeholder-field">[Add pricing/billing terms if applicable.]</span>
  </p>

  <h2>7. Termination</h2>
  <p>
    You may stop using the Service at any time. We may suspend or terminate access if these Terms are
    violated, or if required by law or by a third-party provider we depend on. Upon termination, we will
    retain or delete Customer Data as described in our Privacy Policy.
  </p>

  <h2>8. Disclaimer of Warranties</h2>
  <p>
    The Service is provided "as is" and "as available," without warranties of any kind, express or implied,
    to the maximum extent permitted by law.
  </p>

  <h2>9. Limitation of Liability</h2>
  <p>
    To the maximum extent permitted by law, SetuCRM shall not be liable for any indirect, incidental, special,
    or consequential damages arising out of or related to your use of the Service.
  </p>

  <h2>10. Governing Law</h2>
  <p>
    These Terms are governed by the laws of India, and the courts of Ahmedabad, Gujarat shall have exclusive
    jurisdiction over any disputes arising out of or relating to these Terms.
  </p>

  <h2>11. Changes to These Terms</h2>
  <p>
    We may update these Terms from time to time. Continued use of the Service after changes take effect
    constitutes acceptance of the revised Terms.
  </p>

  <h2>12. Contact Us</h2>
  <p>
    Questions about these Terms can be sent to
    <a href="mailto:sales@unicropbiochem.com">sales@unicropbiochem.com</a> or by phone at
    <a href="tel:+919904746467">+91 99047 46467</a>.
  </p>
@endsection
