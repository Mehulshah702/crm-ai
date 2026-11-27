# Changelog

All notable changes to SetuCRM. Newest first.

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
