# WhatsApp Lite Connector for SetuCRM — Install Guide

This adds Kommo-style "WhatsApp Lite" to SetuCRM:

- Each employee links **their own WhatsApp / WhatsApp Business app** by scanning a QR code (same as WhatsApp Web).
- Every message they send or receive **on the phone** is copied into SetuCRM. Chats from the last 30 days are imported on first link.
- Chats are **matched to leads by phone number**, preferring the lead in the employee's pipeline.
- Employees can **reply from SetuCRM**: from the WhatsApp Inbox or from the WhatsApp panel inside each lead.
- Messages are saved to the lead, and optionally to SetuCRM's own timeline table as well.

It has two parts:

| Folder | What it is | Runs where |
|---|---|---|
| `wa-gateway/` | Small Node.js service that holds the WhatsApp linked-device logins | Any server that can keep a Node.js process running 24×7 |
| `setucrm-module/` | Files to copy into the SetuCRM Laravel project | Your existing SetuCRM server |

```
Employee phone ──(linked device)── wa-gateway ──signed webhook──▶ SetuCRM /walite/webhook
                                        ▲                                   │
                                        └──── send / status / QR (API key) ─┘
```

> **Important — read first.** QR / linked-device connections are **not an official WhatsApp API**. WhatsApp can log the device out at any time, and numbers that send bulk or spam-like messages can get **banned**. Use it for normal one-to-one sales conversations only. Keep using MSG91 for bulk messages and templates. The phone must come online at least once every 14 days or WhatsApp unlinks the device.

---

## 1. Server requirements

- **SetuCRM:** PHP 7.4+ (8.x recommended), Laravel 8 or newer, MySQL/MariaDB.
- **Gateway:** Node.js **20 or newer** and a process manager (pm2) so it runs 24×7 and restarts on reboot.
  - **VPS (recommended):** works as below.
  - **Shared hosting / cPanel "Setup Node.js App":** often stops idle apps. That disconnects WhatsApp, so it is **not suitable**. If your SetuCRM host is shared hosting, run the gateway on a small VPS (1 GB RAM is enough for ~20 numbers).
- About 50–100 MB of RAM per connected number, plus disk space for media.

## 2. Install the gateway

```bash
# on the server, as a normal (non-root) user
cd /opt            # or any folder
# upload the wa-gateway folder here, then:
cd wa-gateway
npm install --omit=dev
cp .env.example .env
nano .env          # fill in the values below
```

`.env` values:

| Key | Set to |
|---|---|
| `GATEWAY_API_KEY` | A long random string (e.g. `openssl rand -hex 32`). The **same** value goes in SetuCRM as `WALITE_GATEWAY_KEY`. |
| `WEBHOOK_SECRET` | A different long random string. The **same** value goes in SetuCRM as `WALITE_WEBHOOK_SECRET`. |
| `CRM_WEBHOOK_URL` | `https://setucrm.com/walite/webhook` |
| `HOST` / `PORT` | Keep `127.0.0.1` / `3100` if SetuCRM is on the same server. If they are on different servers, see step 2b. |
| `DATA_DIR` | Where logins and media are stored. **Back this folder up.** Losing it means everyone re-scans the QR, **and** every photo, voice note and document received or sent in chats is gone: the CRM keeps no copy of them, it reads them from `DATA_DIR/media`. Nothing in that folder is deleted automatically. |

Start it and keep it running:

```bash
npm install -g pm2
pm2 start ecosystem.config.cjs
pm2 save
pm2 startup        # run the command it prints, so it starts after a reboot
curl http://127.0.0.1:3100/health      # → {"ok":true,...}
```

### 2b. Gateway on a different server from SetuCRM

Put it behind HTTPS (e.g. nginx + Let's Encrypt on `wa.setucrm.com`) proxying to `127.0.0.1:3100`. Set `WALITE_GATEWAY_URL=https://wa.setucrm.com` in SetuCRM. Firewall port 3100 so only nginx can reach it. Every call is still protected by the API key.

## 3. Copy the module into SetuCRM

Copy the contents of `setucrm-module/` into the SetuCRM project root. The folders merge:

```
app/WaLite/...                                   (new)
config/walite.php                                (new)
database/migrations/2026_10_29_000001_create_walite_tables.php   (new)
resources/views/walite/...                       (new)
```

Nothing existing is overwritten. All new tables start with `walite_`.

Register the service provider:

- **Laravel 11+** — add to `bootstrap/providers.php`:
  ```php
  App\WaLite\WaLiteServiceProvider::class,
  ```
- **Laravel 8–10** — add the same line to the `'providers'` array in `config/app.php`.

Add to SetuCRM's `.env`:

```dotenv
WALITE_GATEWAY_URL=http://127.0.0.1:3100
WALITE_GATEWAY_KEY=<same as GATEWAY_API_KEY>
WALITE_WEBHOOK_SECRET=<same as WEBHOOK_SECRET>
WALITE_ADMIN_USER_IDS=1          # comma-separated user ids who manage all accounts
WALITE_LAYOUT=layouts.app        # the Blade layout your admin pages extend (see step 4)
```

Then:

```bash
php artisan migrate
php artisan config:clear && php artisan route:clear && php artisan view:clear
# if you normally cache in production:
php artisan config:cache && php artisan route:cache
```

## 4. Match the config to SetuCRM's tables (10 minutes, important)

The connector does not know SetuCRM's exact table and column names. Open `config/walite.php` and check the **`crm`** section against your database. These queries help:

```sql
SHOW COLUMNS FROM leads;       -- title column? contact_id? pipeline_id? stage column? assigned user column?
SHOW COLUMNS FROM contacts;    -- which columns hold phone / WhatsApp numbers?
SHOW TABLES LIKE '%stage%';    -- name of the pipeline stages table
SHOW TABLES LIKE '%activit%';  -- name of the lead timeline/activity table
```

| Setting | Default guess | What it is |
|---|---|---|
| `leads_table` | `leads` | Leads table |
| `lead_name_column` | `title` | Lead name shown in the inbox |
| `lead_contact_column` | `contact_id` | Lead → contact link |
| `lead_pipeline_column` | `pipeline_id` | Lead → pipeline |
| `lead_assigned_column` | `assigned_to` | Lead → employee |
| `contacts_table` | `contacts` | Contacts table |
| `contact_phone_columns` | `phone, mobile, whatsapp_number, alternate_phone` | Every column that may hold a number (missing ones are skipped) |
| `lead_url` | `/pipelines?pipeline_id={pipeline_id}&lead_id={id}&open_tab=timeline` | Already matches SetuCRM's lead links |
| `layout` | `layouts.app` | Find it at the top of an existing admin page: `@extends('...')` |
| `layout_section` | `content` | The `@section('...')` name used by that page |

Wrong guesses don't crash anything; matching just finds nothing. The chat then shows **"Not linked"** in the Inbox, and the employee can still link it by hand. Errors are written to `storage/logs/laravel.log` with the prefix `[WaLite]`.

**Optional — write to SetuCRM's own lead timeline.** The WhatsApp panel on the lead always shows the full conversation. To also add one row per message to SetuCRM's existing timeline, fill in the `timeline` section (table, column names, any other required columns under `extra`) and set `WALITE_TIMELINE_ENABLED=true`.

**Optional — auto-create leads for unknown numbers.** Fill in `auto_create` and set `WALITE_AUTO_CREATE_LEADS=true`. A contact and lead are then created in the account's pipeline (and the stage chosen on the account), assigned to the account's employee. Messages imported from history never create leads.

## 5. Add the two UI hooks

**a) Sidebar.** In the sidebar Blade file, next to the existing WhatsApp menu items:

```blade
@include('walite.partials.nav')
```

Adjust its `<li>/<a>` classes to match your sidebar if needed.

**b) Lead page.** Where the lead detail/timeline tab is rendered (the view behind `pipelines?...&lead_id=...&open_tab=timeline`):

```blade
@include('walite.partials.lead-chat', ['leadId' => $lead->id])
```

Use whatever variable holds the lead there. The panel loads over AJAX, so it also works inside a modal or a tab that opens later.

## 6. Connect the first employee

1. Admin → **WhatsApp Lite Accounts → Add account**. Choose the employee and their pipeline (e.g. *Pallavi → Pallavi's Pipeline*) → **Create & connect**.
2. Click **Show QR code**.
3. On the employee's phone: WhatsApp → **Linked devices → Link a device** → scan.
4. Status turns **Connected**. Recent chats import in the background (a minute or two).
5. Open **WhatsApp Inbox**, or any lead with that customer's number, to see the conversation and reply.

Employees only see accounts assigned to them. Admins (from `WALITE_ADMIN_USER_IDS` or the Admin/Super Admin role) see all accounts.

## 7. Test checklist

- [ ] `curl http://127.0.0.1:3100/health` returns `ok`
- [ ] QR appears and the account shows **Connected** after scanning
- [ ] Send yourself a message from another phone → appears in the Inbox within ~5 seconds
- [ ] It is linked to the right lead (badge in the inbox list); if not, fix `config/walite.php` step 4
- [ ] Reply from the Inbox → arrives on the customer's phone and shows on the employee's phone
- [ ] Reply **from the phone** → also appears in SetuCRM, marked "From phone"
- [ ] Open the lead → WhatsApp panel shows the same conversation; send from there works
- [ ] Send a photo and a PDF both ways
- [ ] Restart the gateway (`pm2 restart setucrm-wa-gateway`) → account reconnects by itself, no new QR

## 8. Day-to-day notes and troubleshooting

| Symptom | Cause / fix |
|---|---|
| "Cannot reach the WhatsApp gateway" | Gateway not running (`pm2 status`), or wrong `WALITE_GATEWAY_URL`. |
| Messages not arriving in CRM | `pm2 logs setucrm-wa-gateway` shows webhook errors. Check `CRM_WEBHOOK_URL` and that both secrets match. A 401 means the secrets differ. |
| Status "Logged out" | The employee removed the device on the phone, or the phone was offline for 14+ days. Click **Connect** and scan again. History in the CRM is kept. |
| QR expired | It stops after ~2 minutes without a scan. Click **Show QR code** again. |
| Chat shows "Not linked" | No contact with that number, or step-4 column names are wrong. Use **Link to lead** in the Inbox. |
| Photo/video shows "(open on phone)" | Media in imported history isn't downloaded (WhatsApp expires it). Live media is downloaded up to `MAX_MEDIA_MB`. |
| Group chats missing | By design: only one-to-one chats are synced. |

**Data and privacy.** Messages are stored in `walite_messages`. A file a customer sends (photo, voice note, document) is stored **only on the gateway**, in `DATA_DIR/media/<number>/`; `walite_messages.media_path` holds a reference (`gateway:/media/...`) and the CRM streams the file from the gateway when someone opens it (private, only for logged-in users of that company). If the gateway is stopped, chats and text still work, but files cannot be opened until it is back. A file you send from the chat is kept the same way (only on the gateway, named after its content, so the same file sent to many customers is one file). Template, broadcast and Salesbot attachments are files the CRM owns: they stay in `storage/app/walite/...` as the only copy, and sent messages point at them. Files received or sent before this change also stay in `storage/app/walite/...`. Removing a number keeps its chat history and files; **Delete number and its chat history** (purge) also deletes its files from the gateway and from `storage/app/walite`.

**Updating the gateway.** WhatsApp changes its protocol from time to time. If connections start failing for everyone: `cd wa-gateway && npm update baileys && pm2 restart setucrm-wa-gateway`.

**No QR code / "Connecting…" forever / "WhatsApp did not get ready to link in time" (405).** WhatsApp refuses linked devices that announce themselves as "web" with an older WhatsApp Web version. The gateway handles this in two ways:

- It announces itself as the macOS desktop app. `scripts/patch-baileys.mjs` changes this in Baileys after every `npm install` / `npm ci`.
- It sends WhatsApp Web's current version, looked up live.

After updating:

1. Run `cd wa-gateway && npm ci --omit=dev`. You should see `[patch-baileys] Baileys now announces macOS…`.
2. Run `npm run check:baileys`. It should print `applied`.
3. Run `pm2 restart setucrm-wa-gateway`.

`pm2 logs setucrm-wa-gateway` should then show `"platform":"macOS","msg":"WhatsApp client"` and a `WhatsApp Web version` line. If it says the client announces web, run `npm run postinstall` in `wa-gateway` and restart. Numbers that were already linked reconnect by themselves; there is no need to delete the `data/sessions` folders.
