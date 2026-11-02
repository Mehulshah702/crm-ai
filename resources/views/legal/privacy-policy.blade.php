@extends('layouts.legal')

@section('title', 'Privacy Policy')

@section('content')
  <h1>Privacy Policy</h1>
  <p class="updated-at">Last updated: {{ date('F j, Y') }}</p>

  <p>
    This Privacy Policy explains how <strong>SetuCRM</strong> ("SetuCRM", "we", "us", or "our"), operated by
    Unicrop Biochem Pvt. Ltd. (CIN: U24299GJ2022PTC129307), Ahmedabad, Gujarat, India, collects, uses, and
    protects information when you use our customer relationship management platform (the "Service"), including
    the SetuCRM website and dashboard.
  </p>

  <h2>1. Information We Collect</h2>
  <p>We collect the following categories of information:</p>
  <ul>
    <li><strong>Account information</strong> — name, email address, phone number, and role, provided when an account is created for you on the Service.</li>
    <li><strong>Customer data you upload</strong> — contacts, leads, and related details (names, phone numbers, emails, addresses, notes, tags) that you or your organization import or enter into SetuCRM, including via manual entry, file import, or Google Sheets sync.</li>
    <li><strong>Communication content</strong> — WhatsApp messages, SMS, and emails sent to your contacts through the Service, and any replies received, so they can be shown to you in the contact's timeline.</li>
    <li><strong>Google account data</strong> — if you choose to connect Google Drive, we access only what is needed to power that feature (see Section 2).</li>
    <li><strong>Usage data</strong> — log data such as IP address, browser type, pages visited, and timestamps, used for security and troubleshooting.</li>
  </ul>

  <h2>2. Use of Google User Data</h2>
  <p>
    SetuCRM's "Connect Google Drive" feature uses Google OAuth to let you pick a Google Sheet from your own
    Drive and import its rows as contacts, then keep new rows syncing automatically. This requires the
    following Google API scopes:
  </p>
  <ul>
    <li><code>email</code> — to identify which Google account is connected.</li>
    <li><code>drive.file</code> — to read the specific spreadsheet(s) you pick through Google's file picker. SetuCRM cannot access any other file in your Drive.</li>
    <li><code>drive.metadata.readonly</code> — to list your spreadsheet names in the picker so you can choose one.</li>
  </ul>
  <p>
    Data read from a connected sheet is used solely to create or update contacts in your SetuCRM account. It is
    not shared with any third party and is not used for advertising. You can disconnect Google Drive at any
    time from the Contacts page, or revoke access directly at
    <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener">myaccount.google.com/permissions</a>.
  </p>
  <p>
    SetuCRM's use and transfer of information received from Google APIs adheres to the
    <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener">Google API Services User Data Policy</a>,
    including the Limited Use requirements.
  </p>

  <h2>3. How We Use Information</h2>
  <ul>
    <li>To provide, operate, and maintain the Service (pipelines, contacts, follow-ups, messaging).</li>
    <li>To send messages (WhatsApp, SMS, email) on your behalf, at your direction, to your contacts.</li>
    <li>To notify you of activity in your account (e.g. an inbound WhatsApp reply).</li>
    <li>To maintain security, prevent abuse, and debug issues.</li>
    <li>To comply with legal obligations.</li>
  </ul>

  <h2>4. How We Share Information</h2>
  <p>We do not sell your data. We share data only with the service providers needed to operate the platform, including:</p>
  <ul>
    <li>Messaging providers (e.g. MSG91) to deliver WhatsApp and SMS messages.</li>
    <li>Email delivery infrastructure to send email on your behalf.</li>
    <li>Google APIs, solely as described in Section 2, when you opt in.</li>
    <li>Cloud hosting and database infrastructure that stores your account's data.</li>
  </ul>

  <h2>5. Data Retention</h2>
  <p>
    We retain account and customer data for as long as your account is active, or as needed to provide the
    Service. You may request deletion of your account and associated data by contacting us (Section 8).
  </p>

  <h2>6. Data Security</h2>
  <p>
    We use industry-standard measures — including encrypted connections (HTTPS), access controls, and
    per-tenant data isolation — to protect information from unauthorized access, alteration, or disclosure.
    No method of transmission or storage is 100% secure, and we cannot guarantee absolute security.
  </p>

  <h2>7. Your Rights</h2>
  <p>
    Depending on your location, you may have the right to access, correct, export, or delete your personal
    data. To exercise these rights, contact us using the details in Section 10.
  </p>

  <h2>8. Children's Privacy</h2>
  <p>The Service is intended for business use and is not directed at children under 18.</p>

  <h2>9. Changes to This Policy</h2>
  <p>
    We may update this Privacy Policy from time to time. Material changes will be reflected by updating the
    "Last updated" date above.
  </p>

  <h2>10. Contact Us</h2>
  <p>
    Questions about this Privacy Policy can be sent to
    <a href="mailto:sales@unicropbiochem.com">sales@unicropbiochem.com</a> or by phone at
    <a href="tel:+919904746467">+91 99047 46467</a>.
  </p>
@endsection
