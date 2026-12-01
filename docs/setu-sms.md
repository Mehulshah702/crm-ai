# Setu-SMS (separate website and app, same database)

**Setu-SMS** is a separate website and an Android app for two-way SMS between employees and customers, sent and received on each employee's own SIM.
It is **not part of this project**: it is its own Laravel application (`setu-sms/`) that uses **this application's database**: the same users and
roles, leads, contacts and SMS templates. What is said by SMS appears on the lead's timeline here ("SMS Sent" / "SMS Received", with `meta.source = "setu-sms"`).
Details: `setu-sms/docs/ARCHITECTURE.md`, `API.md`, `DEPLOY.md`.

## What SetuCRM has for it

- **Permissions** (Users → Roles, group `sms_chat`): `sms_chat.view`, `view_all`, `send`, `manage_phones`, `reports`, `bulk`. They are in `Perm::ALL` and created by the migration
  `2026_11_30_100100_add_sms_chat_permissions` (Setu-SMS's own migration creates the same rows; running both changes nothing twice). Admin: all; Manager: all but `manage_phones`; Employee: `view`, `send`.
  A role change reaches the Setu-SMS website within 5 minutes.
- **Menu link** *Setu-SMS* under *SMS & email*: only when `SETU_SMS_URL` is set and the person holds `sms_chat.view`. It opens the website (a separate sign-in with the same login).
- **SMS tab on a lead** (*Pipelines → open a lead → **SMS** tab*, next to WA Lite): the lead's whole SMS conversation with the customer: what they wrote, what was sent (✓ sent, ✓✓ delivered, ! failed with the phone's reason),
  every number saved on the lead's contact, and a box to text them (Enter sends). It refreshes every 6 seconds while the tab is open. An SMS goes out from the phone the chat began on (managers and admins) or from the person's own phone
  (employees). SMS also appears on the lead's **Timeline** ("SMS Sent" / "SMS Received", written by Setu-SMS). The tab is there only when the link is on and the person holds `sms_chat.view`; sending needs `sms_chat.send`.
  SetuCRM checks who may open the lead (the same rule as the pipeline page), then asks Setu-SMS (signed, `app/SetuSms/SetuSms.php`, `app/Http/Controllers/Admin/LeadSmsController.php`, `resources/views/setusms/partials/lead-panel.blade.php`).
  A chat started before its number was saved on the contact joins the lead as soon as the number is saved. MSG91 is not involved.
- **Stage rules.** An SMS template whose provider is **"Setu-SMS (employee phones)"** is sent through Setu-SMS when a stage rule's SMS step fires: SetuCRM fills the template in for the lead
  (`app/SetuSms/SetuSms.php`, same placeholders as MSG91 templates) and asks Setu-SMS to send it from the lead's employee's phone (signed server-to-server call; same ref = same SMS, so a retried
  job never texts twice; a delayed step carries its time). That provider appears in the template form only when the link is on, needs no gateway Template ID, and is hidden from the MSG91 *Bulk SMS*
  screen (use a Setu-SMS campaign for many leads). The result is written to the rule's log line ("SMS through Setu-SMS: Queued …" / "… FAILED: …"); the rule goes on either way.

## Settings (`.env`)

```
SETU_SMS_URL=https://sms.setucrm.com        # the Setu-SMS website; empty = link off (no menu link, no provider option)
SETU_SMS_SECRET=...                         # the SAME value as SETUCRM_SHARED_SECRET in Setu-SMS's .env
```

Existing MSG91 SMS (templates, providers, Bulk SMS, existing rules) are unchanged. Tests: `tests/Unit/SetuSmsTest.php`.
