# Telecaller → SetuCRM sync

Telecaller (the calling app and its dashboard) sends SetuCRM everything it records. This module
(`app/Telecaller`) receives it and files it on the leads of the right pipeline.

The event format is Telecaller's contract: `docs/setucrm-integration.md` in the Telecaller repo.

## What shows up where

| From Telecaller | In SetuCRM |
|---|---|
| Every call (phone or WhatsApp, answered or not) | A call card in the lead's **Timeline**, at the time of the call, under the SetuCRM user with the caller's phone number |
| Call result + notes | The card's report (e.g. "Interested") and its notes |
| Recording | A player on the card, plus "Open recording page" (Telecaller's page with the summary) |
| AI summary | On the card: overview, what was discussed, needs, products and prices, objections, next steps, sentiment |
| Transcript | "Transcript" button on the card (loaded on demand from `telecaller_calls`) |
| Lead (name, phone, email, company, city, owner) | The SetuCRM lead with that phone number, created if there is none |
| Lead status, call result | Moves the lead to a stage (rules below) |
| Lead's next follow-up date | A follow-up (type call) |
| Lead notes, notes added later | Lead notes |
| Scheduled calls | Follow-ups (type call): pending, completed or cancelled |
| A call deleted in Telecaller (number marked personal) | Its card is removed |

A number SetuCRM doesn't know becomes a new contact and lead (source "Telecaller"):

- **Pipeline:** the one chosen in settings, else the caller's own pipeline (where they are responsible), else the master pipeline.
- **Stage:** the chosen first stage, else the pipeline's first stage. The call's result then moves it.
- **Owner:** the caller, else the chosen default owner, else the pipeline's first responsible person.

## Setting it up

1. **SetuCRM `.env`** (then `php artisan config:clear`, or `config:cache` on live):

   ```dotenv
   TELECALLER_WEBHOOK_SECRET=…   # = SETUCRM_WEBHOOK_SECRET in Telecaller's .env
   TELECALLER_API_URL=https://telecaller.instantpostmaker.com
   TELECALLER_API_TOKEN=…        # = SETUCRM_API_TOKEN in Telecaller's .env (only for "Check connection")
   ```

2. `php artisan migrate --force` (creates `telecaller_settings`, `telecaller_events`, `telecaller_calls`, `telecaller_links`).
3. **Telecaller `.env`:** `SETUCRM_WEBHOOK_URL=https://<setucrm>/api/v1/telecaller/webhook`, then `php artisan config:clear` there.
4. **Telecaller → Companies → Edit:** set each company's **SetuCRM admin email** to the email its SetuCRM admin signs in with.
5. **SetuCRM → Users:** give every caller the same phone number they use in Telecaller, so their calls show under their name (otherwise "System" with the caller's name).
6. **SetuCRM → Integrations → Telecaller sync:** check the pipeline, first stage and stage rules. "Check connection to Telecaller" tests the read API.
7. **Telecaller → SetuCRM page:** "Send test event", then "Send older records" from the date you want history from.

## Stage rules

Per workspace (Integrations → Telecaller sync). Each rule points at a stage of the master pipeline; a
lead in another pipeline moves to the stage with the same master stage (or the same name).

- **Every call:** answered / not answered.
- **Call result:** interested, call back, not interested, no answer, busy, switched off, wrong number, converted, other.
- **Lead status in Telecaller:** new, contacted, interested, follow-up, converted, lost.

A call's result wins over "every call". **Only forward** never moves a lead to an earlier stage. Defaults
are matched by stage name the first time the page or an event loads the settings (for example: answered → "Initial
contact", not answered → "CNR", interested → "Discussion", converted → "Order started", not interested →
"Not interested").

A Telecaller stage move runs the stage's automations (WhatsApp, SMS, stage follow-ups) only when the call or
change is less than 24 hours old (`config/telecaller.php`), so sending older records doesn't message customers.
Follow-ups that came from Telecaller stay open after a move, since they are still open in Telecaller.

## Receiver

`POST /api/v1/telecaller/webhook`. No session or CSRF; throttled at 600 requests a minute.

- **Signature:** `X-Telecaller-Signature` = `sha256=` + HMAC-SHA256 of `"{X-Telecaller-Timestamp}.{raw body}"`.
  A request whose timestamp is more than 5 minutes off is refused.
- **Workspace:** the SetuCRM user with `company.setucrm_admin_email` (or that user's admin). If it is missing, the
  admin of the user with the caller's phone. Neither: `422`, and Telecaller marks the event Failed (retry it there).
- **Idempotent:** a repeated `event_id` answers `200` "Already received". Every record is upserted by its
  Telecaller id, and data older than what is stored is ignored.
- **Answers:** `200 {success, status, message, setucrm_lead_id}`. `401` bad signature, `409` sync paused,
  `422` unusable or no workspace (not retried), `500` error (retried by Telecaller).

Every event is logged in `telecaller_events`; the last 50 per workspace are on the settings page.

## Code

| File | What |
|---|---|
| `app/Telecaller/Http/WebhookController.php` | Signature, idempotency, event log |
| `app/Telecaller/Services/Receiver.php` | Files each event: leads, call cards, reports, notes, follow-ups, stage moves |
| `app/Telecaller/Services/Workspace.php` | Company → workspace, Telecaller person → SetuCRM user (by phone) |
| `app/Telecaller/Models/TelecallerSetting.php` | Per-workspace settings and default stage rules |
| `app/Telecaller/Http/SettingsController.php` | Settings page, connection check, transcript |
| `resources/views/telecaller/settings.blade.php` | Settings page |
| `resources/views/admin/pipeline/partials/lead_panel.blade.php` | Call card: player, source, notes, AI summary, transcript |

## Night calls (answered by a Telecaller phone's AI greeting)

A call whose payload has `answered_by: "ai"` is filed by `app/Telecaller/Services/NightCall.php` after the Receiver puts the
call card on the lead:

- the card reads "Incoming call: Answered by the Night AI greeting" and is nobody's answered call (`user_id` null);
- the lead gets the tag **Night AI**;
- one lead note with what the caller said (name, town, needs, product, quantity, best time, urgency). The note is keyed by
  the Telecaller call id, so when the recording has been read (`call.updated`) the same note is updated, not repeated;
- one call follow-up, priority `urgent_high`, source `night_ai`, due at the company's morning time (`night_ai.followup_time`,
  default 09:00; a call after midnight is due the same morning, an evening call the next). The same person calling twice in a
  night shares one follow-up. A follow-up that was completed or cancelled is never reopened. It goes to the Telecaller app
  like any other call follow-up;
- a lead that is only a number gets the caller's name and town; a name somebody chose is never replaced;
- the lead moves by the stage rule **night_ai** (Telecaller sync settings → "Night answering"), never by "call answered".

A call with no message, or no recording at all, still makes the lead and the follow-up ("the caller did not leave a message").
Tests: `tests/Unit/TelecallerNightCallTest.php`.

## Night AI: settings, Night calls page, alerts, text to the caller

**Settings** (sidebar → Settings → Connections → *Night AI settings*, also linked from the Telecaller sync page; needs
`integrations.manage`): on/off, night window (default 19:00–09:00), ring / speak / hard-stop seconds (6–40 / 10–80 / 30–180, hard stop at least 20 s
longer than the speaking time), morning follow-up time, answers per caller per night (default 2, 0 = no limit), blocked numbers,
greeting and thank-you texts in English and Hindi (empty = Telecaller's standard wording naming the company) and the text-to-caller switch.
They are stored on `telecaller_settings` (`night_ai`, `night_settings`, `night_pushed_at`, `night_push_error`) and **pushed to Telecaller on save**:

```
PUT {TELECALLER_API_URL}/api/v1/crm/night-settings        bearer token + X-Setu-Timestamp / X-Setu-Signature, like the follow-up push
{"company": {"setucrm_admin_email": "..."}, "night_ai": true,
 "settings": {"window_start","window_end","followup_time","ring_seconds","listen_seconds","hard_stop_seconds",
              "max_answers_per_number_per_night","blocked_numbers":[...],"greeting_en?","greeting_hi?","thanks_en?","thanks_hi?"}}
GET {TELECALLER_API_URL}/api/v1/crm/night-settings?company=<the workspace admin's email>   → {company, night_ai, night_ai_ready, settings, devices[]}
```

An empty greeting/thank-you is not sent (Telecaller falls back to its default). If Telecaller is unreachable the values stay saved, the error
is shown on the page ("Send again") and the next save pushes them. The page also lists the phones Telecaller reports (switched on? ready? why not?),
warns when Telecaller holds different values (its company form edits the same fields) and when Record calls is off there. The text-to-caller
switch and wording are SetuCRM-only and never pushed. The saved morning time decides when the call-back follow-up is due.

**Night calls page** (*Night calls*, `telecaller.use`): calls with `telecaller_calls.answered_by = 'ai'`, newest first, date and number/name filter;
shows the caller's name, lead, what was said, urgency, outcome and the recording player. People see only the leads they may see.
The lead's call card carries a **Night AI** badge.

**Bell alerts** (channel `telecaller`; `app/Telecaller/Services/NightAlerts.php`, ledger `telecaller_night_alerts`, so nothing is raised twice):
- `php artisan night:morning-alert` (scheduled every 10 minutes): once the company's morning time has come, each person whose night follow-ups are due today gets
  "N night calls to answer first" (the workspace admin for leads nobody owns); the alert opens the Night calls page.
- Event `night.not_ready` (Telecaller's 18:30 IST check, signed webhook, one per company per day; `data.devices` = phones switched on but not ready, each with `problems[]`)
  → "Night answering: N phones are not ready: <phone>: <problem>" to the admin, once per day per set of phones.

**Text to the caller** (`NightText`, default OFF): one text per night call, WhatsApp Lite first from the workspace's connected number, Setu-SMS
(`stage_rule` automatic send, first paragraph only, never MSG91) when WhatsApp is not possible. Never twice for the same call (`telecaller_links` kind `night_text`),
once per lead in 12 hours, never to a lead whose AI switch is off, to the workspace's own people, or when a person took the call over; Setu-SMS skips anyone who texted STOP.
It is sent last, after the call is filed, so a failing text never undoes the filing. Timeline lines `night_text_sent` / `night_text_failed`.

**MCP tools:** `get_night_ai_settings`, `update_night_ai_settings` (same validation, pushes to Telecaller), `list_night_calls`.
Tests: `tests/Unit/TelecallerNightAiTest.php`.

## Leads the other way

SetuCRM can also **send a company's pipeline leads to Telecaller** (so the callers work the same customers, stages and owners): Integrations →
Telecaller sync → "Send pipeline leads to Telecaller". See `docs/telecaller-lead-sync.md`.
