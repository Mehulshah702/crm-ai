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

## Leads the other way

SetuCRM can also **send a company's pipeline leads to Telecaller** (so the callers work the same customers, stages and owners): Integrations →
Telecaller sync → "Send pipeline leads to Telecaller". See `docs/telecaller-lead-sync.md`.
