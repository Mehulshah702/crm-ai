# SetuCRM v4: release package

This package takes the live SetuCRM (`UnicropAdmin/setucrm.com`) to the v4 build tested at http://localhost:8003.

**Base commit:** `a6dfea6` ("Merge pull request #203 … sheet-sync-queue-fix"). Every change in this package is measured against that commit.

**Size:** 198 files (151 new, 47 changed, none deleted). No new Composer or npm packages for Laravel; `laravel/socialite` is already in `composer.json`.

## What is in this package

| Item | What it is | When to use it |
|---|---|---|
| `setucrm-v4.bundle` | A git bundle holding all 18 commits (WhatsApp Lite → v4) | **Recommended.** It keeps the history and merges cleanly with git. |
| `setucrm-v4.patch` | One diff from `a6dfea6` to v4 | When you prefer `git apply --3way` |
| `files/` | The full new or changed files, laid out like the repo | Plain copy (SFTP/cPanel). Read the warning in Option C first. |
| `CHANGED_FILES.txt` | Every path, marked A (added) or M (modified) | For review |
| `files/public/assets/json/` | Country and state lists (not in git, see `.gitignore`) | Copy to the server in every case |

## Before you start

1. Back up the live database: `mysqldump --single-transaction setucrm > before-v4.sql`.
2. Back up the code folder.
3. Put the site in maintenance mode: `php artisan down`.

## Option A: merge with git (recommended)

```bash
cd /path/to/setucrm                    # the live repo, on the main branch
git status                             # must be clean
git fetch /path/to/setucrm-v4.bundle v4/setu-pro:release/v4
git merge --no-ff release/v4           # or open a pull request from release/v4
git push origin main                   # if you deploy from GitHub
```

If the live branch has moved past `a6dfea6`, git merges normally and stops on any conflict. The files most likely to conflict are listed in Option C.

## Option B: apply the patch

```bash
cd /path/to/setucrm
git apply --3way --whitespace=nowarn /path/to/setucrm-v4.patch
git add -A && git commit -m "SetuCRM v4: WhatsApp Lite, Kommo UI, social channels, Setu AI, duplicate control, telecaller"
```

## Option C: copy the files (no git)

Copy everything inside `files/` over the project root.

**Warning:** these 47 existing files are replaced with the v4 copies. If anyone changed them on live after `a6dfea6`, compare first; otherwise their changes are lost.

- **Most important:**
  - `app/Http/Controllers/Admin/PipelineController.php`
  - `app/Models/Notification.php`
  - `config/app.php`
  - `resources/views/admin/partials/{head,scripts,header,sidebar}.blade.php`
  - `resources/views/admin/pipeline/index.blade.php`
  - `resources/views/admin/pipeline/partials/{lead_panel,kanban_card}.blade.php`
- **Smaller edits:** the rest, mostly a hard-coded purple colour swapped for the theme colour. See `CHANGED_FILES.txt`, lines starting with `M`.

## After the code is in place (all options)

### 1. Location data

```bash
mkdir -p public/assets/json
cp /path/to/files/public/assets/json/*.json public/assets/json/
```

### 2. Database

Thirteen new migrations, all additive:

- New tables.
- One new nullable column, `leads.last_activity_at`.
- Two small columns on `users` and `lead_mail_accounts`.

Nothing is dropped or renamed. Run them:

```bash
php artisan migrate --force
```

New tables, by migration:

| Migration | Tables / columns |
|---|---|
| `2026_10_29_000001` | `walite_accounts`, `walite_chats`, `walite_messages` |
| `2026_10_30_000001` | `walite_lead_origins` |
| `2026_10_30_100000` | `users.ui_style`, `users.ui_board` |
| `2026_10_30_120000` | `lead_mail_accounts`, `lead_email_templates`, `lead_emails` |
| `2026_10_30_160000` | `setu_saved_searches`, `setu_card_layouts` |
| `2026_10_30_170000` | Google columns on `lead_mail_accounts` |
| `2026_10_30_180000` | soft deletes on `walite_accounts` |
| `2026_10_30_190000` | `walite_templates`, `walite_bots`, `walite_bot_runs`, `walite_broadcasts`, `walite_broadcast_recipients` |
| `2026_10_31_100000` | `social_accounts`, `social_threads`, `social_messages`, `social_lead_events` |
| `2026_10_31_120000` | `setu_stage_colors` |
| `2026_10_31_200000` | `leads.last_activity_at` + `setu_lead_touches`, `setu_lead_requests`, `setu_calls`, `setu_api_tokens`, `setu_call_routes`, `setu_ai_messages` |
| `2026_10_31_210000` | `setu_settings` |
| `2026_10_31_220000` | 19 new permissions for Users → Roles, given to the Admin / Manager / Employee roles |

### 2b. Roles and permissions

The migration adds 19 permissions, which appear in Users → Roles as eight groups:

- Inbox
- Whatsapp lite
- Lead mail
- Integrations
- Ai
- Insights
- Lead duplicates
- Telecaller

What each default role gets:

| Role | Permissions |
|---|---|
| Admin | All 19 |
| Manager | Inbox, send email, view integrations, use AI, set up the AI connector, own and team insights, find leads, approve lead requests, telecaller (own and manage) |
| Employee | Inbox, send email, view integrations, use AI, own insights, find leads, own telecaller |

- **The company owner always has full access.** An owner cannot lock themselves out.
- **Custom roles start with none of these.** Tick what each role needs in Users → Roles.
- **Fresh install:** `php artisan migrate --seed` gives the default roles these permissions too (`RolesAndPermissionsSeeder` calls `Perm::seedDefaults()`).
- **Where the rules live:** the menu items, header buttons and pages follow these permissions. The page-to-permission list is in `app/SetuPro/Http/PermissionGate.php`.
- **Cache:** after changing roles on a server with a permission cache, run `php artisan permission:cache-reset`.

### 3. `.env`: add these keys

```dotenv
# WhatsApp Lite gateway (see step 6)
WALITE_GATEWAY_URL=http://127.0.0.1:3100
WALITE_GATEWAY_KEY=<same as GATEWAY_API_KEY in wa-gateway/.env>
WALITE_WEBHOOK_SECRET=<same as WEBHOOK_SECRET in wa-gateway/.env>
WALITE_AUTO_CREATE_LEADS=true

# Instagram / Facebook Messenger / Lead Ads (Meta app — needs App Review for live use)
META_APP_ID=
META_APP_SECRET=
META_WEBHOOK_VERIFY_TOKEN=<any long random string>

# LinkedIn Lead Gen Forms (LinkedIn must approve the Lead Sync API)
LINKEDIN_CLIENT_ID=
LINKEDIN_CLIENT_SECRET=

# AI (optional here: it can be set on screen in Integrations → Setu AI, which overrides these)
AI_ASSIST_ENDPOINT=
AI_ASSIST_KEY=
AI_ASSIST_MODEL=
AI_TRANSCRIBE_ENDPOINT=
AI_TRANSCRIBE_KEY=
AI_TRANSCRIBE_MODEL=whisper-1
SETU_STALE_DAYS=3
```

- **Google:** "Connect Gmail" in Lead Mail uses the existing `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`. In Google Cloud, add the redirect URI `https://setucrm.com/lead-mail/google/callback`, enable the Gmail API, and add the `gmail.send` scope.
- **IndiaMART:** keys are entered on screen (Integrations → IndiaMART), not in `.env`.

### 4. Clear caches and storage link

```bash
php artisan optimize:clear
php artisan storage:link        # if public/storage is not linked yet
php artisan config:cache && php artisan route:cache && php artisan view:cache   # production only
```

### 5. Scheduler and queue

Both are required.

**Scheduler.** It drives the jobs below. Run it from **one** server and one folder only, or messages are sent twice:

| Job | How often |
|---|---|
| Salesbot steps and broadcasts (`walite:automation-tick`) | Every 15 s |
| LinkedIn and IndiaMART polling (`social:poll`) | Every 10 min |
| Call summaries (`pro:calls`) | Every minute |
| Morning nudges (`pro:nudges`) | 10:00 IST |

Cron entry:

```cron
* * * * * cd /path/to/setucrm && php artisan schedule:run >> /dev/null 2>&1
```

Because `walite:automation-tick` runs every 15 seconds, prefer a supervisor process running `php artisan schedule:work`. With cron, the 15-second job only runs once a minute.

**Queue.** Keep a queue worker running (supervisor): `php artisan queue:work --sleep=2 --tries=3`.

### 6. WhatsApp Lite gateway (Node.js, new folder `wa-gateway/`)

Needs Node 20+ and pm2.

```bash
cd /path/to/setucrm/wa-gateway
cp .env.example .env          # set GATEWAY_API_KEY, WEBHOOK_SECRET, CRM_WEBHOOK_URL=https://setucrm.com/walite/webhook
npm ci --omit=dev
pm2 start ecosystem.config.cjs && pm2 save
```

- Keep `HOST=127.0.0.1`; the gateway is only for SetuCRM on the same server.
- Back up `wa-gateway/data/`, which holds the linked WhatsApp logins **and every received photo / voice note / document** (`data/media/`): the CRM no longer keeps a copy of received files.
- Full guide: `WALITE_INSTALL.md`.

### 7. Webhook and callback URLs to register

| Service | URL |
|---|---|
| Meta (Pages, Instagram, Lead Ads) webhook | `https://setucrm.com/social/webhook/meta` (verify token = `META_WEBHOOK_VERIFY_TOKEN`) |
| Meta OAuth redirect | `https://setucrm.com/integrations/meta/callback` |
| LinkedIn OAuth redirect | `https://setucrm.com/integrations/linkedin/callback` |
| IndiaMART Push API | Shown per channel in Integrations → IndiaMART ("Instant push URL") |
| Gmail (Lead Mail) | `https://setucrm.com/lead-mail/google/callback` |
| Telecaller app API | `https://setucrm.com/api/pro/...`, with keys made in Integrations → Telecaller app |

### 8. Bring the site back and check

```bash
php artisan up
```

Smoke test:

1. **Pipeline:**
   - The board loads and the header stays on top.
   - "Search and filter" opens the filter panel.
   - Export downloads an Excel file.
   - Clicking a card opens the full-window lead.
2. **Integrations:** shows "AI & calls", Messengers and Lead sources.
3. **Setu AI connector:** paste the AI key, then "Save and test connection" should say "Connected".
4. **WhatsApp Lite → Numbers:** link a phone by QR, send a test message to your own number, and check that it appears in the WhatsApp inbox and in the lead timeline.
5. **Find lead:** search a known number; owner and stage appear.
6. **Telecaller app:** "Simulate a call" with your own number. The call appears on the lead; delete the test lead afterwards.
7. Run `php artisan schedule:list`. It should list `walite:automation-tick`, `social:poll`, `pro:calls` and `pro:nudges`.

## The `install-*.php` scripts

`install-setu-ui.php`, `install-leadmail.php`, `install-social.php` and `install-setu-pro.php` are the scripts that originally patched the core files. The patched files are already in this package, so **you do not need to run them**.

They are safe to run again: they skip whatever is already patched. They are useful if you later need to re-apply the changes on top of a newer core file.

## Rollback

```bash
php artisan down
git reset --hard <commit before the merge>    # or restore the code backup
mysql setucrm < before-v4.sql                 # only if needed; the migrations only add tables and columns
php artisan optimize:clear && php artisan up
pm2 stop setucrm-wa-gateway                      # if the gateway was started
```

Keeping the database is also fine: the old code ignores the new tables and columns.

## Known limits on day one

- **AI:** stays off until a key is added in the Setu AI connector.
- **Call summaries:** need a recording-to-text key (Groq or OpenAI Whisper).
- **Instagram, Messenger and Lead Ads:** work only after Meta App Review (`pages_messaging`, `instagram_manage_messages`, `leads_retrieval`). Until then, only app admins and testers get messages.
- **LinkedIn:** works only after LinkedIn grants Lead Sync API access.
- **WhatsApp Lite:** uses linked-device WhatsApp, not the official API. Keep the sending volume human, because WhatsApp can ban numbers that send in bulk.
- **City list:** not included (only countries and states); the city box stays free text.

## Webhook lanes: live WhatsApp events get their own queue (Dec 2026)

**Why:** on 1 Dec 2026 the 00:01 job `followups-manage --sync` marked ~18,000 follow-ups missed and queued one
`followup.missed` webhook each on the one `webhooks` queue, which had one worker. Every `walite.message.*` event
to the Spark watcher arrived ~15 hours late and the offices' WhatsApp bots went silent.

**What changes:** each webhook delivery goes to a queue chosen by its event (`config/webhooks.php`,
`App\Services\Webhooks\WebhookLanes`), checked in this order:

| Lane | Queue | Events | Workers (default) |
|---|---|---|---|
| bulk | `webhooks-bulk` | anything made by an import, telecaller catch-up, sheet sync, bulk action or the nightly follow-up job | `QUEUE_WEBHOOK_BULK_WORKERS` (1) |
| live | `webhooks-live` | `walite.message.*`, `walite.group.message.*`, `whatsapp.message.received/sent`, `lead.created` | `QUEUE_WEBHOOK_LIVE_WORKERS` (2), live only |
| low | `webhooks-low` | `followup.missed/created/completed/updated`, `note.created` | `QUEUE_WEBHOOK_LOW_WORKERS` (1) |
| normal | `webhooks` | everything else | `QUEUE_WEBHOOK_WORKERS` (2), take live jobs first |

Retries (`webhooks:work`) go back to the delivery's own lane, live ones first. The nightly job now runs as one bulk
batch, and follow-ups booked by the built-in auto rules get no `followup.missed` webhook from it at all.
Webhooks v2 (only with `WEBHOOKS_V2_ENABLED`) uses the same lanes on `webhooks-v2-live`, `webhooks-v2`,
`webhooks-v2-low` and `webhooks-v2-bulk`. Payloads do not change.

`webhooks:lag` runs every minute. It logs the age of the oldest waiting delivery per lane and warns when the live
lane is over 2 minutes behind (normal 15 minutes, low and bulk 2 hours). The result shows on
Super admin → Delivery health, and `ops:delivery-health` emails about it when `OPS_ALERTS_ENABLED`.

**1. `.env`:**

```dotenv
WEBHOOKS_LIVE_QUEUE=webhooks-live
WEBHOOKS_LOW_QUEUE=webhooks-low
WEBHOOKS_BULK_QUEUE=webhooks-bulk
QUEUE_WEBHOOK_LIVE_WORKERS=2
QUEUE_WEBHOOK_WORKERS=2
QUEUE_WEBHOOK_LOW_WORKERS=1
QUEUE_WEBHOOK_BULK_WORKERS=1
```

These are also the defaults. Optional: `WEBHOOKS_LIVE_EVENTS` / `WEBHOOKS_LOW_EVENTS` (comma-separated) replace
the event lists. A lane queue set empty (e.g. `WEBHOOKS_LIVE_QUEUE=`) sends that lane to the normal `webhooks`
queue, as before. Each worker is one more PHP process and database connection: 6 webhook workers in all, up from 1.

**2. Apply:**

```bash
php artisan config:cache && php artisan queue:restart
```

No migration. Jobs already waiting on the `webhooks` queue are still worked by the normal workers.

**3. Check:**

- `php artisan schedule:list` shows `queue:work --name=webhooks-live-1 --queue=webhooks-live`, `webhooks-1` with
  `--queue=webhooks-live,webhooks`, `webhooks-low-1` and `webhooks-bulk-1`.
- `php artisan webhooks:lag` prints the four lanes; `live` must say `—` or a few seconds.
- Run a bulk import (or wait for 00:01) and send a WhatsApp message to a linked number: its `walite.message.received`
  delivery must reach the Spark within seconds (Webhooks → delivery log, or `webhook_deliveries.created_at` vs.
  `delivered_at`), while the `bulk` / `low` lanes still show a backlog in `webhooks:lag`.

## Every bulk flow through the bulk lane, a faster live lane (Dec 2026)

**What changes**
- WhatsApp Lite reconnect catch-up (`append` upserts, history batches) is one bulk batch per reconnect (origin `walite_sync`):
  bulk-lane webhooks, one `bulk.completed` for v2 summary endpoints, no auto-lead, no Salesbot, no unread. Only a customer
  message sent while the number was offline and younger than `WALITE_CATCHUP_LIVE_MAX_HOURS` (6) stays live.
- Bulk flows tagged: `followups:plan` (`--idle` one batch; the minute run turns bulk after 20 events), `telecaller:sync-followups`,
  `pro:calls`, `pro:nudges`, `social:poll`, `website:pump` (bulk after 20), `walite:leads-for-new-chats`,
  `whatsapp:backfill-messages`, WhatsApp Lite broadcasts, company deletion, more MCP tools and mass routes.
- Burst guard: more than `BULKGATE_BURST_MAX_PER_MIN` (60) events of one non-live type per company per minute outside a bulk
  batch → the rest of that minute goes to the bulk lane (logged `[BulkGate] burst`).
- Live lane: SMS events (`sms.received`, `sms.sent`, `sms.failed`; `sms.delivered` is normal), 4 workers, 5 s timeout,
  retries after 15 s and 60 s, then the normal ladder. API limits live 600 / bulk 60 a minute per company, 2000 per server.

**Deploy, in this order**

1. Migration (additive: `walite_accounts.last_disconnected_at`, `walite_messages.catchup`, `change_events.origin` value `walite_sync`):
   ```bash
   php artisan migrate --force
   ```
2. Laravel code: pull, then
   ```bash
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
3. Queue workers:
   ```bash
   php artisan queue:restart
   ```
4. WhatsApp gateway (sends `catchup` and `last_disconnected_at`):
   ```bash
   cd wa-gateway && pm2 restart setucrm-wa-gateway
   ```
5. In each brand's webhook settings (v2 endpoints): **Imports, syncs and bulk actions = summary**.
6. Check:
   ```bash
   php artisan webhooks:lag
   ```
   `live` must show low waits, 4 workers, and deliveries per minute while a bulk job runs. Re-link a test number: old chats
   arrive on the bulk lane (`bulk_batch_id` `walite:<id>:<time>` in the webhook log), a new message to it goes live within seconds.

**New `.env` keys (all optional; defaults shown)**

```dotenv
QUEUE_WEBHOOK_LIVE_WORKERS=4
QUEUE_WEBHOOK_V2_LIVE_WORKERS=2
WEBHOOKS_LIVE_TIMEOUT=5
WEBHOOKS_V2_LIVE_ENDPOINT_INFLIGHT=4
RATE_LIMIT_LIVE_PER_MIN=600
RATE_LIMIT_BULK_PER_MIN=60
RATE_LIMIT_SERVER_PER_MIN=2000
RATE_LIMIT_SERVER_LIVE_RESERVE=0.25
BULKGATE_BURST_MAX_PER_MIN=60
BULKGATE_RUN_BULK_AFTER=20
WALITE_CATCHUP_LIVE_MAX_HOURS=6
```

**Capacity check (staging copy, before raising workers on the 2-CPU server):**

```bash
php artisan webhooks:loadtest --admin=<test company email> --lane=live --events=2000 --bulk-events=3000
```

If it warns that CPU went over 80 %, lower `QUEUE_WEBHOOK_LIVE_WORKERS` (and `QUEUE_WEBHOOK_WORKERS`) and run it again.

**Rollback by env:** `QUEUE_WEBHOOK_LIVE_WORKERS=2`, `RATE_LIMIT_MODE=off`, `BULKGATE_BURST_MAX_PER_MIN=0`, then
`php artisan config:cache && php artisan queue:restart`.

---

## WhatsApp Lite chat files live only on the gateway (branch `walite-media-gateway-only`)

Before: the gateway saved each received file under `wa-gateway/data/media/` and the CRM copied it into
`storage/app/walite/<account>/<year>/<month>/`; the gateway then deleted its copy after 7 days. A file sent from the CRM chat
was written to `storage/app/walite/` too, and the gateway downloaded it a second time when WhatsApp echoed it back.
Now: **a chat file, received or sent, exists once: on the gateway** (kept forever). The CRM stores a reference in
`walite_messages.media_path` (`gateway:/media/acc-<id>/<file>`) and streams the file from the gateway when it is opened.

- A file you send from the chat is named after its content, so the same file sent to 200 customers is one file.
- The gateway no longer downloads the echo of a message it sent itself (that was a hidden second copy).
- Messages from before this deploy keep their copy in `storage/app/walite/` and keep working. Nothing is moved or deleted.
- Template / broadcast / Salesbot attachments are files the CRM owns and sends again and again. They stay in
  `storage/app/walite/` as the only copy, and the sent message points at that same file (no copy per recipient).
- No migration. No new CRM `.env` key.

**Deploy, in this order (gateway first, so nothing it saves is ever deleted):**

1. Gateway: pull, then `cd wa-gateway && pm2 restart setucrm-wa-gateway`.
   The 7-day cleanup is gone from the code. Delete the `MEDIA_RETENTION_DAYS` line from `wa-gateway/.env` (it is ignored now).
2. CRM: pull, then `php artisan config:cache && php artisan route:cache`.
3. Back up `wa-gateway/data/media/` together with `wa-gateway/data/sessions/` from now on.
4. Check: on a test number send yourself a photo, open it in the chat, then send a PDF from the chat and open it too.
   `ls wa-gateway/data/media/acc-<id>/` shows both files (the PDF has a 32-character hash name) and
   `ls storage/app/walite/<id>/<this month>/` shows nothing new. Send the same PDF to a second chat: still one PDF in that folder.

**Order matters:** if the CRM goes live while the gateway still runs the old code, new received files are still deleted after
7 days, and a file sent from the chat goes out but shows as "open on phone" (an old gateway does not say where it kept it).
If the gateway goes live first, an old CRM keeps working and keeps its own copy, as before.

**Rollback:** redeploy the previous CRM code. Messages already saved with a `gateway:` reference then show no file until you redeploy this code again
(the files themselves stay on the gateway).

**Limits:** disk use of `wa-gateway/data/media/` only grows (one number's files are removed when that number is purged).
Opening a file while the gateway is stopped fails with "not available right now". If the gateway disk is full, a sent message still
goes out but has no file in the chat (the gateway logs `could not keep the file we sent`).
Group chat files are not part of this: the v2 gateway has no group support, so there is nothing to change there.
