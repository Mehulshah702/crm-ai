# Changelog

All notable changes to SetuCRM. Newest first.

## Unreleased: the delivery on the lead's timeline (branch `walite-delivery-timeline`)

**No behaviour change for existing websites.** A request that carries no `timeline` is handled exactly as before.

### Added

- `POST /api/v1/website-events/{token}/whatsapp` accepts an optional `timeline` (one plain line, up to 1000 characters). Once the message is sent, SetuCRM files it on the customer's lead as a **Website** entry next to the chat message, e.g. "Order delivered Wed, Dec 16 at 1:42 PM — Veg Lunch ×1 — total $12.50 — delivered by Ravi — WhatsApp sent from "Kitchen phone"". The request's `data` is kept in the entry's details. Written once per request, never delays or repeats the send, and a customer with no lead simply has no entry. See [docs/website-whatsapp.md](docs/website-whatsapp.md).

## Unreleased: website WhatsApp Lite sending and repeatable events (branch `wl-mcp`)

**No behaviour change for existing websites.** New: a connected website can ask SetuCRM to send one WhatsApp message through the company's WhatsApp Lite number. How it works, the request and the answers: [docs/website-whatsapp.md](docs/website-whatsapp.md).

### Added

- `POST /api/v1/website-events/{token}/whatsapp` (and a `GET` that lists the company's numbers): the website writes the text, SetuCRM sends it by running the `walite_send_message` MCP tool as the company admin. Same token and secret as the event webhook; nothing new in `.env`.
- It answers **after** the send (`sent`, `duplicate`, 422 never, 503 try again later) so the website can retry safely. A repeated `event_id` never sends twice; a request still unsent after 2 hours is dropped as out of date.
- Repeatable website events: `order.delivered` (and the new `wallet.low`, `wallet.topped_up`, `request.approved`, `request.rejected`, `menu.published`, `promo.broadcast`) always put the lead in the mapped stage and run that stage's rules, so a daily delivery messages the customer every day. New `customer.updated` event (data only, no stage).

### Changed

- `WebsiteEventProcessor::process()` hands `whatsapp.send` log rows to the new service before its transaction starts: a WhatsApp send must never run inside a database transaction that can roll back.

## Unreleased: transaction log (branch `feature/transaction-log`)

**Off by default** (`TXLOG_ENABLED=false`). With the switch off nothing is recorded; the only visible changes are a sidebar link and a page that says logging is off. How to switch it on, what is kept and what is hidden: [docs/transaction-log.md](docs/transaction-log.md).

### Added

- **Super admin → Transaction logs** (`/superadmin/transaction-logs`): one row for every request that comes in (API, webhooks, MCP, and the saves people make in the app), every call SetuCRM makes out (WhatsApp, SMS, AI, Meta, Google sign-in, customers' webhooks v1 and v2), every email sent (recipients and subject, never the body) and every failed queue job. Rows of one transaction share a trace id, returned as the `X-Setu-Trace-Id` response header; a job keeps the trace id, person and company of the request that queued it.
- **Filters:** time, company, employee, who did it, direction, type, integration, result, status, method, IP, trace id, slow only, entry points only, free-text search and **rows per page** (25 / 50 / 100 / 200 / 500, default 50). A summary strip and a top-8 breakdown follow the filters; the detail page shows the request, the response, a cURL command for outgoing calls and the records the transaction touched. **Export CSV** gives the filtered rows (up to 10,000).
- Passwords, tokens, API keys, secrets, OTPs, PAN / Aadhaar, signatures, `Authorization`, cookies and secrets inside URLs are masked before anything is stored.
- `php artisan txlog:purge`, daily at 03:10: bodies of successful calls after 14 days, whole rows after 90 days.
- Two tables: `transaction_logs` and `transaction_log_bodies` (run `php artisan migrate`).

### Changed (no behaviour change while the switch is off)

- A global middleware, one hook on the HTTP client, mail and queue listeners and model observers (leads, contacts, notes, follow-ups) were added; each returns at once when the switch is off. Rows are written after the response has gone out, never inside a database transaction, and a failure to write is swallowed.
- The Telecaller, Callyzer, WhatsApp Lite, Meta, IndiaMART, stage-webhook, website-events and WhatsApp webhook handlers tell the log which company a call belongs to and whether its signature was valid. Outgoing customer webhooks (v1 and v2) describe themselves to the log.
- `phpunit.xml` pins `TXLOG_ENABLED=false`, so a developer's local `.env` cannot change test results.

### Known gaps

- Google Sheets / Drive calls (raw Guzzle) are not captured yet; Meta (Facebook / Instagram) webhooks are not tied to a company yet; changes that were rolled back are still listed under "records touched".
- After deploy on a server that caches routes, run `php artisan route:clear && php artisan route:cache` as the web user, or every super-admin page fails with `Route [superadmin.transaction-logs.index] not defined`.

## Unreleased: bulk gate and webhooks v2 (branch `feature/bulk-gate-webhooks-v2`)

Everything below is **off by default** and backward compatible. Existing webhooks keep their format, event names, signature and retries. Existing MCP tools keep their exact behaviour and output. How to switch it on: [docs/switch-on.md](docs/switch-on.md). Design: [docs/PLAN-bulk-gate.md](docs/PLAN-bulk-gate.md).

### Added

- **Change log** (`change_events`): one durable record per change to leads, contacts, notes, follow-ups, calls and WhatsApp Lite messages. It is written in the same transaction as the change and carries its origin (`user`, `api`, `mcp`, `import`, `telecaller_sync`, `sheet_sync`, `bulk_action`, `system`) and bulk batch id.
  - **Events:** `lead.created`, `lead.updated` (with `changed_fields`), `lead.stage_changed` (with `previous_stage`), `lead.assigned`, `lead.status_changed` (won, lost, reopened), `lead.deleted`, `contact.*`, `note.created` / `note.updated`, `followup.created` / `completed` / `missed`, `call.logged`, `walite.message.received` / `sent` / `delivered` / `read` / `failed`, `walite.group.message.received`, `bulk.completed`, `job.completed` / `job.failed`.
  - **Direct database writes** that skip model events now report the same events.
- **`sync_changes`** (MCP) and **`GET /api/v2/changes`** (REST): incremental sync with a cursor. It never skips a change still being committed. Kept 30 days.
- **`get_leads_batch`** (MCP): up to 100 leads with contact, notes, last messages and follow-ups, in a fixed number of queries.
- **Webhooks v2**, per webhook: the full-record envelope, fair delivery per company, events of one lead in order, optional batches of up to 50, `X-Setu-Signature: t=…,v1=…` (plus `X-Setu-Signature-Legacy`), retries after 30 s, 2 min, 10 min, 30 min, 2 h and 6 h, and summary mode (`bulk.completed` with a signed JSONL result file). [docs/webhooks-v2.md](docs/webhooks-v2.md)
- **Bulk lane:** `bulk_submit` / `bulk_status` / `bulk_result` / `bulk_cancel` (MCP) and `/api/v2/bulk` (REST) for `read_leads`, `create_notes`, `update_leads` and `import_contacts`.
  - The worker handles 50 items at a time, takes turns between companies, keeps per-minute caps and slows down under load.
  - Campaigns, big board bulk actions and Telecaller catch-up can run in the lane, each behind its own company switch. [docs/bulk-lane.md](docs/bulk-lane.md)
- **Rate limiting** per company for MCP and `/api/v2` (default 120 calls a minute, bulk 30), modes off / observe / enforce, `X-RateLimit-*` headers, 429 with `Retry-After`.
- **Super admin → Delivery health:** waiting webhooks and their age, delivered and failed in 24 h, bulk jobs and rate-limit hits per company. Also each company's switches.
- **Alert emails** (`ops:delivery-health`) when webhooks are late by more than 5 minutes, failures pile up, or a webhook is switched off automatically.
- **`WEBHOOKS_BULK_QUEUE`:** v1 webhooks created by imports, syncs and bulk actions get their own queue, so live webhooks never wait behind them (the cause of the 80-minute jam). Bodies are unchanged.
- **Docs:** [docs/webhooks-v2.md](docs/webhooks-v2.md), [docs/bulk-lane.md](docs/bulk-lane.md), [docs/mcp-tools-v2.md](docs/mcp-tools-v2.md), [docs/switch-on.md](docs/switch-on.md).

### Changed (no behaviour change while the switches are off)

- `LeadTools::summary()` is now public, so `get_leads_batch` returns exactly `get_lead`'s lead block.
- Imports, Telecaller, Callyzer, sheet syncs, bulk SMS / WhatsApp / email routes, board bulk actions, bulk deletes and MCP bulk tools tag their work with an origin and a bulk batch id.
- Webhook delivery rows remember their origin, used only to choose a queue.

### Known issues (not changed here)

- `GET /api/v1/leads` is public and returns every company's leads with PAN and Aadhaar. It needs its own fix.
- 14 tests in `WebhookDeliveryTest` fail on MySQL/MariaDB because their fixtures leave out required columns. They fail on `main` too.
