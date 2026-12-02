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

## Messenger (the lead panel's SMS tab, completed)

The tab is called **Messenger** (*Pipelines → open a lead → Messenger*). Everything below needs the link on and `sms_chat.view` (sending: `sms_chat.send`).

- **Templates.** *Templates* in the box lists the company's SMS templates already filled in for THIS lead and the number being texted (Setu-SMS ones first); pick one, change it if you like, send. One renderer for placeholders: `SetuSms::renderTemplate`, the same text the Setu-SMS website and app give
  (`tests/fixtures/sms_template_contract.json`, an identical file lives in `setu-sms/tests/fixtures/`; both repos render it, so a change in one fails the other until they agree).
- **Who wrote it.** Each bubble says: the person, **AI auto-reply**, **Stage rule**, **Campaign**, or the person with a *Phone* chip for SMS typed in the phone's own Messages app.
- **Unread.** A customer's text reaches SetuCRM the moment Setu-SMS stores it (`POST /api/setusms/events`, signed with `SETU_SMS_SECRET`, handled by `SmsEvents`): it raises a bell notification (channel `sms`; clicking it opens the lead on this tab),
  which also puts a number on the tab, an indigo glow on the pipeline card and list row, and is read when the person opens the tab (per person, like WhatsApp). Setu-SMS retries a call that failed; SetuCRM keeps each message once (`setusms_inbound_events`).
- **AI draft** (button in the box): the AI writes ONE short SMS for the person to read, edit and send; nothing is sent by it. Refused when drafts are off, AI is not set up on the server (`AI_REPLY_*`), or **AI is OFF for the lead** (the per-lead AI switch makes AI read-only: it drafts no replies).
- **AI auto-reply** (company choice, **OFF until ticked**: *SMS Templates → AI replies by SMS*): when a customer texts a lead, after a short wait the AI picks **one of the approved templates** (provider *Setu-SMS (employee phones)*; each can carry a "When should the AI use this?" hint) and it goes out from the phone that got the text.
  It never writes text of its own (a template id it was not offered, "fallback" or a failed call sends nothing). It does nothing when: the lead's AI switch is off (written to the lead's timeline), the customer texted STOP, a newer text arrived (that one has its own turn), a person wrote in the last N minutes (default 30),
  the customer already had N automatic answers in 24 h (default 2), or Setu-SMS refuses (limits, quiet hours). Every refusal is shown, with its reason, under the settings (*What the AI did with the latest texts*). Code: `app/SetuSms/SmsAutoReply.php`, `SmsAiChooser.php`, job `SmsAutoReplyJob` on the `automation` queue (needs the queue worker, like WhatsApp replies).
- **AI and agents see the conversation.** Setu AI, the Ai Lead Card context and nudges read the full SMS conversation with who wrote each message (`SmsFacts`), the Summary tab counts SMS and shows the latest, and two MCP tools exist: `list_lead_sms_messages` and `send_lead_sms`
  (the second is a customer message: for a lead whose AI is OFF it is refused unless the call carries `human_confirmed`, like the WhatsApp sends).
- **Not built (on purpose):** "sent / delivered" events from Setu-SMS (the tab polls, ticks follow; only a FINAL failure is announced, see Alerts), MSG91 anything (untouched), lead merge (the CRM has none).

## Alerts (failed SMS, reading, STOP)

Setu-SMS announces two more events on the same signed door (`POST /api/setusms/events`, `SetuSmsEventController`, handled by `SmsEvents`):
- **`sms.failed`**: an SMS failed for good. A bell (channel `sms`, type `sms_failed`, title "SMS to *name* failed", body = the phone's reason and the first words of the text) **addressed to one person** (`meta.notify_user_ids`, the existing "Setu Pro" way to address a notification):
  the person who wrote it; when the AI or a stage rule sent it, the lead's owner (`leads.assigned_to`); nobody left to name = everyone who may see the lead. It opens the lead's Messenger tab (the message shows with its red mark and the reason) and lights the card for that person like any unread SMS, until they open the tab.
  Idempotent per message (`setusms_failed_events`, unique on `admin_id + sms_message_id`; Setu-SMS retries a call it did not hear back from).
- **`sms.read`**: someone read the chat in the Setu-SMS app or on its Chats page, so their bell items for that lead's SMS are read (`SmsUnread::markRead`) and the card stops glowing for them.

The tab's unread number and the board's glow only count bell items **meant for that person** (`Notification::visibleTo`): another employee's failed-SMS bell is not yours.

**STOP asks first, on every screen.** Setu-SMS answers a person's SMS to a customer who texted STOP with `409 opted_out_confirm` until the call carries `confirm_opted_out`. The tab shows a red banner above the composer when the chosen number is opted out (the flag comes with each number in `lead/messages`) and asks "Send anyway?" before sending; if the banner was not up yet (the customer texted STOP a second ago) the 409 triggers the same question and the same click is sent again with the same `ref`.
MCP `send_lead_sms` refuses such a customer with a plain explanation and takes `confirm_opted_out` (to be used only after a person clearly said yes). Automatic SMS (AI auto-reply, stage rules) are refused outright, as before.

Tests: `tests/Unit/SmsAlertsTest.php` (14). Needs the migration `2026_12_03_100000_setusms_failed_events`.

## Settings (`.env`)

```
SETU_SMS_URL=https://sms.setucrm.com        # the Setu-SMS website; empty = link off (no menu link, no provider option)
SETU_SMS_SECRET=...                         # the SAME value as SETUCRM_SHARED_SECRET in Setu-SMS's .env
```

Existing MSG91 SMS (templates, providers, Bulk SMS, existing rules) are unchanged. Tests: `tests/Unit/SetuSmsTest.php`.
