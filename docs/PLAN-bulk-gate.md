# Plan: Bulk gate and webhooks v2

Branch: `feature/bulk-gate-webhooks-v2` (from `main` @ 72180b6). Status: **plan only. No code until approved.**

Ground rules for this work:

- Nothing is deployed. No production data is touched and no migration runs against production.
- Existing webhooks keep their current format, event names, signature header and retry schedule by default.
- Existing MCP tools keep their exact input and output. New capabilities are new tools and endpoints.
- Every new behaviour sits behind a global flag (env) **and** a per-company or per-webhook setting. All flags are off by default.
- Every migration is additive and reversible, and every new table is indexed for the queries it serves.
- One small commit per step. Each step ships unit and feature tests, and the full suite must pass on MySQL/MariaDB.

---

## 0. Security issue found during exploration (separate from this work)

`GET /api/v1/leads` (`routes/api.php`, `LeadApiController@index`) has **no authentication and no throttle**. It returns leads from **every company**, including contact PAN and Aadhaar fields through `LeadResource`/`ContactResource`.

I recommend fixing this right away on its own small branch: require the MCP token, scope results to one company, and drop the identity fields. That fix changes the behaviour of a public endpoint, so it needs your OK. I have **not** touched it.

---

## 1. What exists today

### Framework

| Area | Today |
|---|---|
| Stack | Laravel 10, PHP 8.1+, MySQL/MariaDB, Spatie roles and permissions, Vite |
| Tenancy | No companies table. A company is an Admin `User`. Each row carries `admin_id`, and the company id is `admin_id ?? id`. The company name is `users.name`. |
| Per-company settings | `setu_settings` (admin_id, key, value; unique admin_id+key), accessed via `App\SetuPro\Services\Settings` |
| Models and events | Eloquent models with observers registered in `EventServiceProvider::$observers`. Domain events: `LeadStageChanged`, `FollowupCompleted`, `ReportSubmitted`. Most listeners run **synchronously**; only `EvaluateFormulaRules` is queued. |
| Cache | `CACHE_DRIVER=file`. Redis is configured but unused, and it is unknown whether production has Redis. |

### Webhooks

| Piece | Where | Notes |
|---|---|---|
| Endpoints | `webhook_endpoints` | `admin_id, url, secret` (encrypted), `events` (json, `*` or a list), `is_active`, `consecutive_failures`; soft deletes; max 10 per company |
| Outbox and log | `webhook_deliveries` | One row per event × endpoint. Status goes pending → sending → success, or retrying → failed. |
| Produced by | Observers → `WebhookDispatcher::dispatch()`/`dispatchData()` | The envelope is built immediately. Delivery rows are created in `DB::afterCommit`, then `SendWebhookJob` goes onto queue `webhooks`. |
| Observers | Lead, Contact, Followup, Notes, LeadOrder, WhatsappMessage, WaLiteMessage | `lead.updated` already carries `changes` {col: {from, to}} |
| Payload | `WebhookPayload::envelope()` | `{id, event, created_at, account{id,name,domain}, data}`, documented as a public contract |
| Sending | `WebhookSender::claimAndSend()` | Atomic claim. HMAC-SHA256 of `timestamp.body`, sent as `X-Setu-Signature: sha256=<hex>`. Timeout 10 s. Most 4xx responses are permanent. |
| Retries | `config/webhooks.php` | Retries after 1, 5, 15, 60, 360 and 1440 min. The endpoint is auto-disabled after 25 consecutive failed events. `webhooks:work` (every minute) retries and rescues stuck rows; `webhooks:prune` runs daily. |
| Worker | `config/queue.php` `scheduled_workers` | **One** `webhooks` worker (`QUEUE_WEBHOOK_WORKERS=1`), started by the scheduler every minute (`--max-time=55`) |

**Why it jammed:** all companies share one FIFO queue with one worker. 1,400 telecaller-created leads produced roughly 3–4k deliveries, and every other company's events waited behind them.

There is no origin, batch or sequence concept anywhere in the codebase.

### MCP server

| Piece | Where |
|---|---|
| Route | `POST /api/mcp/{slug}` with `mcp.auth` middleware (`routes/api.php:41`) |
| Auth | `AuthenticateMcpToken` accepts a bearer master token (`MCP_TOKEN_MAIN`) plus `admin_email` per call, or a per-connection token. In practice the automation server uses master token + `admin_email`. |
| Protocol | `McpServer` (2025-06-18): initialize, ping, tools/list, tools/call. Tool errors come back as `isError` results. |
| Tools | `McpToolRegistry` holds a MODULES list of `ToolModule`s. Each tool has `name => {description, schema, handler(User $admin, array $args)}`. `list_leads` and `get_lead` live in `LeadTools`, `walite_list_chats` in `WhatsappLiteTools`, and `create_lead_note` in `LeadTools::createNote`. |

### Rate limiting

There is effectively no rate limiting:

- The `api` limiter and the api-group throttle are commented out.
- MCP and `/api/v1/leads` are unthrottled.
- Only the telecaller webhook (600/min) and `api/pro/*` (240/min) have route throttles.

### Queues and bulk processes

| Process | Entry point | How it runs | Risk |
|---|---|---|---|
| Telecaller sync | `POST api/v1/telecaller/webhook` → `Receiver::handle` | Synchronous, one event per request, one transaction | About 100 events/min during catch-up. Each event can create 1 contact + 1 lead and fire `LeadStageChanged`, which triggers stage rules, Salesbot and webhooks. |
| Callyzer | `POST api/v1/callyzer/webhook` | Synchronous, unbounded batch, no transaction | One request can create many leads |
| Contact import | `ContactImportController::store` → `ContactImportService::importRows` | Synchronous, **one transaction** for the whole file (up to 10 MB) | Every lead's webhooks fire at commit |
| Data-source sheet sync | `sync:google-sheets`, every minute | Scheduler, one transaction per row | Time-boxed |
| Drive sheet import | `sync:google-drive-sheets` → `GoogleSheetSyncService` | Scheduler, blocks of 100 rows | Time-boxed |
| Bulk WhatsApp / SMS / email | `BulkActionController` *Store*/*Start* | **One queued job per recipient** on `bulk` (1 worker) | Unbounded audience, no per-company limit |
| Bulk stage move | `LeadController::bulkAction`; MCP `bulk_update_leads` (≤1000), `change_leads_pipeline` (no cap) | Synchronous loop in one transaction | Per lead: `LeadStageChanged`, instant stage rules (`dispatchSync`), Salesbot, webhooks |

- **Queue connection:** `database` (table `jobs`). Workers are started by the scheduler: `automation` ×2, `webhooks` ×1, `bulk` ×1.
- **Fairness:** none. No queue is partitioned by company.

---

## 2. Design

### 2.0 Shared foundations

**`config/bulkgate.php`** holds every global flag, with env defaults all off:

| Env | Default | Effect |
|---|---|---|
| `CHANGE_LOG_ENABLED` | false | Write `change_events` for companies that also have `change_log.enabled` |
| `WEBHOOKS_V2_ENABLED` | false | Allow v2 endpoints (`api_version = 2`) |
| `WEBHOOKS_BULK_QUEUE` | *(empty)* | When set (e.g. `webhooks-bulk`), **legacy** deliveries that carry a `bulk_batch_id` go to this queue instead of `webhooks`. Live events stop waiting behind imports. The payload is unchanged. |
| `BULK_LANE_ENABLED` | false | Bulk jobs API and worker |
| `RATE_LIMIT_MODE` | `off` | `off` / `observe` (headers and logging, never 429) / `enforce` |
| `OPS_ALERTS_ENABLED` | false | Delivery-health alert emails |

**Per-company settings** live in `setu_settings` via a small `App\BulkGate\Flags` helper:

- `change_log.enabled`
- `webhooks_v2.enabled`
- `bulk_lane.imports`, `bulk_lane.telecaller`, `bulk_lane.sheets`, `bulk_lane.bulk_messages`, `bulk_lane.bulk_moves`
- `rate_limit.live_per_min`, `bulk_lane.max_items_per_min`

**Origin context** is `App\BulkGate\Origin`, a request- or job-scoped stack:

```php
Origin::run('import', $bulkBatchId, fn () => $importer->import(...));
Origin::current();   // ['origin' => 'import', 'bulk_batch_id' => '...']
```

The default origin is inferred:

| Context | Origin |
|---|---|
| Web (session) request | `user` |
| `api/*` request | `api` |
| MCP request (set by `mcp.auth`) | `mcp` |
| Console or queue | `system` |

The default is inferred from the current route, so no extra middleware is needed (done in step 1). Bulk paths wrap themselves explicitly with `import`, `telecaller_sync`, `sheet_sync` or `bulk_action`. Queued jobs dispatched inside a context carry it with them: a queue payload hook adds `setu_origin` to the job, and the worker restores it around the job. Jobs dispatched outside a context get nothing extra in their payload.

**Rule used everywhere:** an event is *bulk* when it carries a `bulk_batch_id`. The origin is descriptive; the batch id drives suppression and queue routing.

### 2.1 Part 1: durable change log

**Table `change_events`:**

| Column | Type | Notes |
|---|---|---|
| id | bigint auto-increment PK | Global cursor |
| event_uuid | char(36) unique | Envelope `id` |
| company_id | bigint unsigned | The admin user id (the codebase's `admin_id`) |
| event_type | varchar(64) | e.g. `lead.stage_changed` |
| subject_type | varchar(32) | lead, contact, note, followup, call, walite_message, walite_group_message, bulk |
| subject_id | bigint unsigned | |
| lead_id | bigint unsigned null | |
| occurred_at | datetime(3) | |
| origin | enum(user, api, mcp, import, telecaller_sync, sheet_sync, bulk_action, system) | |
| bulk_batch_id | char(36) null | |
| payload | json | The full v2 envelope, frozen at write time |
| created_at | timestamp | |

Indexes:

- `(company_id, id)` for sync_changes and fan-out
- `(company_id, event_type, id)` for type-filtered sync
- `(lead_id, id)` for per-lead order and per-lead history
- `(bulk_batch_id, event_type)` for bulk summaries and result files
- `(occurred_at)` for the purge

**One central writer:** `App\BulkGate\Changes\ChangeLog::record(int $companyId, string $type, Model|array $subject, array $data, ?int $leadId)`.

- It inserts **inside the current transaction**. A rolled-back write leaves no event, and a committed write always has one. This is the durable outbox.
- It assigns `sequence = id`.
- On `DB::afterCommit` it hands the new ids to the v2 fan-out (Part 2).
- `recordMany()` does one multi-row insert for mass updates.

**Hook points** (all call `ChangeLog`, and nothing else decides event names):

- **Change-log observers** (`LeadChanges`, `ContactChanges`, `NoteChanges`, `FollowupChanges`, and later WaLite) are registered **next to** the legacy `*WebhookObserver` classes, which are not edited at all. The legacy `WebhookDispatcher` calls stay exactly as they are. (Changed in step 2 from "one extra line in each legacy observer": separate classes leave v1 code byte-for-byte untouched.)
- **New types:**
  - `lead.status_changed`: `status` transitions open→won/lost, or won/lost→open (`reopened`)
  - `lead.deleted` / `contact.deleted`: already observed
  - `note.updated`: new `updated` hook on the Notes observer
  - `followup.created` / `.completed` / `.missed`: already observed
  - `call.logged`: (as built in step 3) Telecaller and Callyzer both file a call as a call card (`lead_histories` row whose meta has `call_duration`); Telecaller reuses Callyzer's card for the same call, so observing card **creation** gives exactly one event per call. Setu Pro app calls (`setu_calls`, raw SQL) are logged from `Calls::log()` for new rows. A call report filled in later on an existing card is not a new call.
  - `walite.message.received` / `.sent`: existing WaLiteMessage observer
  - `walite.message.delivered` / `.read` / `.failed`: in `MessageIngestor::applyStatus()`, which already moves ticks forward only, so each fires once
  - `walite.group.message.received`: the group ingest path
- **`lead.updated` and `changed_fields`:** the payload gets `changed_fields: ["value", "priority", ...]` and `previous: {field: old}`. Noise columns are ignored (`updated_at`, `last_activity_at`, `ai_*` caches). It fires for UI edits, API, MCP and imports alike, because it comes from the model observer.
- **`lead.merged`:** **there is no lead-merge feature in the codebase.** The event type is catalogued, with a `ChangeLog::leadMerged($keptId, $mergedIds)` helper, but nothing emits it until a merge feature exists.
- **Raw-SQL writes that bypass observers today:**

  | Site | Plan |
  |---|---|
  | `WaLite/Automation/Engine.php:415,:427` (lead stage/tags) | `recordMany` after the update |
  | `GroupsController.php:418` (soft delete) | `recordMany` after the update |
  | `insertGetId` leads in `Shares.php:214`, `GroupsController.php:275`, SetuPro `Calls.php:126`, Social `LeadMaker.php:74` | Record `lead.created` |
  | Notes inserts in `Assistant.php:232`, `LeadMaker.php:171` | Record `note.created` |
  | Mass updates in `PipelineController.php:1445,:1518`, `DataSourceController.php:273,:280`, `DeleteTools.php:43,:81,:83`, `ContactController.php:478`, `ProcessFollowupStatuses.php:97` | Collect the affected ids first, then `recordMany` |
  | `Activity::touch` (only `last_activity_at`) | Deliberately **not** an event |

  Anything I find later that I cannot cover safely goes into a "known gaps" list in `docs/webhooks-v2.md`.

  **Known gaps after step 3** (to be listed in `docs/webhooks-v2.md`):
  - Tags are a separate pivot table: adding or removing a tag is not a `lead.updated` (same as v1). A tag added right after a raw-SQL lead insert may be missing from that `lead.created`.
  - Follow-up `pending → in_progress` (nightly job) and Telecaller restoring a cancelled follow-up are not events: the catalogue has only created / completed / missed.
  - Follow-up deletes (stage ladder clean-up) have no event type.
  - `lead.merged` stays reserved: there is no merge feature.

**v2 payload** (built by `App\BulkGate\Changes\PayloadV2`, which reuses the existing `WebhookPayload` builders and adds to them):

```json
{
  "id": "0f6c…uuid", "event": "lead.stage_changed",
  "account": {"id": 12, "name": "Unicrop Biochem"},
  "created_at": "2026-11-27T10:15:02+05:30",
  "sequence": 884213, "origin": "telecaller_sync", "bulk_batch_id": "b-…|null",
  "data": {
    "lead": {"id": 5521, "title": "…", "status": "open", "priority": "high", "value": 25000,
             "pipeline": {"id": 3, "name": "Sales"}, "stage": {"id": 14, "name": "Demo"},
             "previous_stage": {"id": 13, "name": "Contacted"}, "source": "telecaller",
             "assigned_to": {"id": 7, "name": "Ravi", "email": "ravi@…"}, "tags": ["…"],
             "contact": {…}, "created_at": "…", "updated_at": "…"},
    "changed_fields": ["stage_id"], "previous": {"stage_id": 13}
  }
}
```

Message events carry `data.message {id, chat_id, lead_id, direction, body, type, media_url, status, created_at}`. Note, follow-up and call events carry the full object plus `lead_id`.

### 2.2 Part 2: webhooks v2 delivery

**New per-webhook columns on `webhook_endpoints`** (all nullable or defaulted, so existing rows behave exactly as now):

| Column | Default | Values |
|---|---|---|
| `api_version` | 1 | 1 = legacy (unchanged), 2 = v2 envelope from `change_events` |
| `delivery_mode` | `single` | `single` / `batch` (v2 only) |
| `batch_interval_seconds` | 10 | 5–30 |
| `batch_max` | 50 | 1–50 |
| `bulk_events` | `per_record` | `per_record` / `summary` (v2 only) |
| `signature_scheme` | `legacy` | `legacy` (`sha256=`) / `v2` (`t=…,v1=…`) |

The existing `events` column stays the event-type filter. On v2 endpoints it holds v2 names, and the UI shows the v2 catalogue when `api_version = 2`.

**New tables:**

- `webhook_v2_items`: one row per (endpoint × change_event) that passes the filter.
  - Columns: `id, endpoint_id, company_id, change_event_id, lead_key` (lead id or `s:<subject>`), `status` (pending/in_flight/done/failed/skipped), `send_id`, `created_at`
  - Indexes: `(endpoint_id, status, id)`, `(company_id, status, id)`, `(endpoint_id, lead_key, status, id)`
- `webhook_v2_sends`: one row per HTTP POST (a single event or a batch).
  - Columns: `id, uuid` (sent as `X-Setu-Event-Id` or `X-Setu-Batch-Id`), `endpoint_id, company_id, kind` (single/batch), `item_count, status` (pending/sending/success/retrying/failed), `attempts, next_attempt_at, response_status, response_body` (truncated), `error, duration_ms, timestamps`
  - Indexes: `(status, next_attempt_at)`, `(company_id, status)`, `(endpoint_id, id)`

**Fan-out:** after commit, `ChangeLog` hands its new ids to `V2FanOut`. For each active v2 endpoint of that company whose filter matches, it inserts items. When the endpoint has `bulk_events = summary` and the event has a `bulk_batch_id`, the item is inserted as `skipped`, so it is still visible and auditable but never sent.

**Fair scheduler:** `webhooks:v2-pump`, a scheduled loop of about 55 s, like the existing workers.

1. Pick the companies with ready items, round-robin, ordered by `last_served_at` (kept in cache). There is a per-company in-flight cap, `WEBHOOKS_V2_COMPANY_INFLIGHT=2`.
2. For each company, build at most one *send* per turn:
   - In single mode, take the oldest ready item.
   - In batch mode, take up to `batch_max` ready items once the oldest is `batch_interval_seconds` old or 50 are waiting.
3. **Per-lead order:** an item is ready only if no earlier item for the same `(endpoint, lead_key)` is still pending, in flight or retrying. One query uses the `(endpoint_id, lead_key, status, id)` index.
4. Dispatch `SendWebhookV2Job` onto the new queue `webhooks-v2` (`QUEUE_WEBHOOK_V2_WORKERS`, default 2). The legacy `webhooks` queue is untouched.

One company with 4,000 events therefore gets at most 2 sends in flight. Every other company is served on every turn.

**Signing (v2 endpoints):**

```
X-Setu-Signature: t=1764230102,v1=<hex HMAC-SHA256(secret, "1764230102." + raw_body)>
X-Setu-Event-Id: <uuid>        (single)   |   X-Setu-Batch-Id: <uuid>   (batch)
X-Setu-Event / X-Setu-Timestamp / X-Setu-Attempt   (kept, same meaning as today)
```

> **Header-name conflict.** The requested `X-Setu-Signature: t=,v1=` uses the **same header name** as today's `sha256=<hex>`. To keep existing receivers working, the new format is used **only** on endpoints with `signature_scheme = v2`. Legacy endpoints are byte-for-byte unchanged. I also propose that v2 endpoints send the old value as `X-Setu-Signature-Legacy: sha256=<hex>` during migration (question 1 below).

**Batch body:** `{"batch_id": "…", "account": {"id": 12, "name": "…"}, "events": [ …up to 50 v2 envelopes… ]}`

**Retries (v2 only):**

- Retries come at 30 s, 2 min, 10 min, 30 min, 2 h and 6 h, then the send is marked `failed`.
- A 2xx is never retried.
- 4xx responses (except 408, 425 and 429) are permanent.
- The retry resends the same body with the same `X-Setu-Event-Id`/`X-Setu-Batch-Id`, so receivers can dedupe.
- An item is marked `done` only when its send succeeds.
- The 25-failures auto-disable is reused.

**Bulk summary:** when a bulk batch finishes (§2.5), one `bulk.completed` change event is written:

```json
{"event": "bulk.completed", "data": {"bulk_batch_id": "…", "origin": "import",
 "counts": {"lead.created": 1390, "contact.created": 1402, "note.created": 12},
 "started_at": "…", "finished_at": "…",
 "result_file_url": "https://…/api/v2/bulk-results/<id>.jsonl?expires=…&signature=…"}}
```

- The JSONL file holds every change event of the batch, one envelope per line. It is generated lazily from `change_events` by `bulk_batch_id` and served through a Laravel **signed temporary URL** (7 days, configurable).
- `per_record` endpoints also receive `bulk.completed`, as an extra event, if their filter includes it.

**Legacy queue split (optional, format-neutral):** with `WEBHOOKS_BULK_QUEUE` set, `WebhookDispatcher` routes deliveries made inside a bulk context to that queue, and the scheduler starts one worker for it. This needs two nullable columns on `webhook_deliveries`: `origin` and `bulk_batch_id`. They never appear in the payload. This alone would have prevented the 80-minute jam for existing receivers, with no change on their side.

**As built in step 7:**
- A v2 endpoint needs the change log **and** webhooks v2 switched on (global + company). The legacy dispatcher skips v2 endpoints, so an endpoint never gets both formats.
- In-flight cap is **per endpoint** (`WEBHOOKS_V2_ENDPOINT_INFLIGHT`, default 2), not per company: a dead URL retrying for hours then only holds up itself, not the company's other endpoints. Fairness between companies comes from the round-robin (one send per company per round, oldest-served first).
- Every send stores its body on the first attempt; retries resend the same bytes with the same `X-Setu-Event-Id` / `X-Setu-Batch-Id`. A send that fails every attempt counts once toward the endpoint's auto switch-off (25 in a row, as v1).
- Signature: you did not answer question 1, so the default proposed is built: `signature_scheme = v2` sends `X-Setu-Signature: t=…,v1=…` plus `X-Setu-Signature-Legacy: sha256=…`; `legacy` sends only `sha256=…`. v1 endpoints are untouched.
- `bulk.completed` is written when a batch has had no new change for `WEBHOOKS_V2_BULK_IDLE_SECONDS` (60) and no open transaction holds its changes. A batch that grows later gets a second `bulk.completed` for the new changes only. `result_file_url` is a Laravel signed URL to `GET /api/v2/bulk-results/{batch}` (JSONL, `WEBHOOKS_V2_RESULT_FILE_TTL_DAYS` = 7).
- `webhooks:v2-pump` runs every minute (55 s, one tick a second) only when `WEBHOOKS_V2_ENABLED`; workers on queue `webhooks-v2` (`QUEUE_WEBHOOK_V2_WORKERS`, 2). Finished outbox rows are purged with the change log (30 days).

**Admin UI** (`resources/views/admin/webhooks/*`): a collapsed "Webhooks v2 (beta)" section in the endpoint form, shown only when the global and company flags are on. It has the version, mode, interval, bulk events, signature and v2 event checkboxes. The deliveries page gets a v2 tab listing sends and items, with a resend button.

### 2.3 Part 3: `sync_changes` (REST and MCP)

- **REST:** `GET /api/v2/changes?since=&limit=&types=` under `mcp.auth` (same tokens as MCP; master token + `admin_email`).
- **MCP:** new tool `sync_changes` in a new `ChangeTools` module.
- **Input:**
  - `since` is an opaque cursor, `base64url("c1:<id>")`. An empty value means the first event at or after now−24h. An ISO-8601 time means the first event at or after that time.
  - `limit` is at most 500 (default 100).
  - `types` is a list of event types.
- **Query:** `WHERE company_id=? [AND event_type IN …] AND id > ? ORDER BY id LIMIT limit+1`, served by the two `(company_id, …, id)` indexes.
- **Output:** `{changes: [v2 envelopes], deleted: {leads: [ids], contacts: [ids]}, next_cursor, has_more}`.
- **Retention:** a cursor older than the oldest kept row returns `cursor_expired` with a hint to resync from a time.
- **Purge:** `changes:purge` runs daily and deletes rows older than `CHANGE_LOG_RETENTION_DAYS=30` in chunks of 5,000 by id.
- **Rows exist only for companies with the change log on.** For other companies the tool returns an explanatory error, so callers do not mistake "off" for "no changes".
- **Never skipping a change (added in step 4).** Ids are handed out at insert time, but a long transaction (a whole-file import) commits later, so a reader could see a later id before an earlier one. Two guards keep the cursor behind anything not yet committed:
  - A transaction that writes change events leaves a marker (its first id) in the shared cache until it commits or rolls back. Readers never read past it. A marker not refreshed for 5 minutes (a dead process) is ignored.
  - Readers stop just before the first change younger than `CHANGE_LOG_SETTLE_SECONDS` (default 2), which covers single-statement writes.
- **Error codes:** `change_log_disabled` (403), `invalid_cursor` / `invalid_types` / `invalid_limit` (422), `cursor_expired` (410), `admin_email_required` (422), `unknown_admin` (404). MCP returns `isError` with text `<code>: <message>`.
- **REST auth:** `GET /api/v2/changes` uses the MCP tokens (`mcp.auth`). The master token picks the account with `?admin_email=` or the `X-Setu-Admin-Email` header; only company owners (Admin role, no `admin_id`) can be chosen, as in MCP.

### 2.4 Part 4: `get_leads_batch` (MCP)

- **Input:** `{lead_ids: ≤100, include: [notes, chats, followups, contact], per_lead_limit: default 20, max 50}`
- **Output:** `{leads: [{lead, contact, notes, last_messages, followups}], missing_ids}`
- **As built (step 5):** `last_messages` merges WhatsApp Lite chat messages and WhatsApp (Cloud API) messages, newest first, each with `channel`. Follow-ups list open ones first, then the latest. Leads come back in the order asked; duplicates collapse. `LeadTools::summary()` was made public (no other change) so the lead block is literally `get_lead`'s.
- `lead` uses the same summary shape as `get_lead`, so there is no new format to learn.
- **Fixed number of queries, whatever the count:**
  - 1 query for leads, with stage, pipeline, assignee and tags eager-loaded
  - 1 query for contacts (phones, emails)
  - 1 query each for notes, WaLite messages (via chats linked to the leads) and follow-ups, using `ROW_NUMBER() OVER (PARTITION BY lead_id ORDER BY id DESC) <= per_lead_limit`. This needs MariaDB ≥ 10.2 or MySQL 8; local is MariaDB 10.11.
- Scoped by `admin_id`. Ids from other companies, and deleted ids, land in `missing_ids`.
- A test asserts the query count stays fixed for 1 and for 100 leads.

### 2.5 Part 5: bulk lane

**Tables:**

- `bulk_jobs`
  - Columns: `id, uuid, company_id, type, params` (json), `status` (queued/running/paused/done/failed/cancelled), `total, done_count, failed_count, priority` (tinyint, default 5), `origin, bulk_batch_id` (= uuid), `created_by` (nullable user id), `source` (mcp/rest/ui/telecaller/sheet/…), `result_file, error, started_at, finished_at, last_served_at, timestamps`
  - Indexes: `(company_id, status)`, `(status, priority, last_served_at)`, unique `uuid`
- `bulk_job_items`
  - Columns: `id, bulk_job_id, seq, payload` (json), `status` (pending/done/failed/skipped), `result` (json null), `error, attempts, updated_at`
  - Indexes: `(bulk_job_id, status, seq)`, unique `(bulk_job_id, seq)`. The `seq` of the last committed chunk is the checkpoint, so a crashed worker resumes from the first pending item.

**API:**

| MCP tool | REST | Does |
|---|---|---|
| `bulk_submit` | `POST /api/v2/bulk` | `{type, params, items[]}` → `{job_id, status, total}`. Validates per type and caps items per job (default 10,000). |
| `bulk_status` | `GET /api/v2/bulk/{id}` | Status, counts, percent, ETA, last error |
| `bulk_result` | `GET /api/v2/bulk/{id}/result` | Signed JSONL URL with one line per item (`{seq, status, result, error}`) |
| `bulk_cancel` | `POST /api/v2/bulk/{id}/cancel` | Pending items become skipped and the status becomes cancelled |

**Job types:**

- `read_leads` (ids or a filter → leads in the `get_leads_batch` shape, written to the result file)
- `create_notes` (`{lead_id, content, type}` per item, via the same code as `create_lead_note`)
- `update_leads` (`{lead_id, fields…, stage_id?}` via the same code as `update_lead` / `bulkAction`'s `moveLeadToStage`)
- `import_contacts` (rows → `ContactImportService::importRows` in chunks of 50)

**Worker:** `bulk:pump` is a scheduled loop on queue `bulk-lane` (`QUEUE_BULK_LANE_WORKERS=1`).

1. Round-robin over companies with running or queued jobs (`last_served_at`, then priority).
2. Take one chunk of **50** items from the next company, run it inside `Origin::run(job.origin, job.bulk_batch_id)`, commit per chunk, update counters and the checkpoint.
3. **Adaptive throttle**, measured before every chunk:
   - backlog of webhook sends (legacy pending + v2 ready)
   - p95 chunk duration over the last 20 chunks (cache)
   - DB `Threads_running`

   When any of them is over its threshold (config), the chunk size halves (down to 10) and the worker sleeps. It recovers gradually.
4. **Caps:** global `BULK_LANE_MAX_ITEMS_PER_MIN` (default 3,000) and per-company `bulk_lane.max_items_per_min` (default 600), as token buckets (§2.6).
5. On completion it writes `job.completed` / `job.failed` and `bulk.completed` change events, so webhooks get them through Part 2.

**Routing the existing heavy paths:** each path has its own per-company flag. The UI progress screens stay the same because they keep reading their own tables.

| Path | Step A: tag only (no behaviour change) | Step B: move into the lane (flag `bulk_lane.*`) |
|---|---|---|
| Contact import | Wrap in `Origin::run('import', uuid)`. `uuid` is stored on `contact_import_batches.bulk_batch_id` (new nullable column). | Files over 200 rows become an `import_contacts` job. The batch row shows `processing` with live counts and the existing page polls them. **This adds a "processing" state to the import page**, which needs your OK. |
| Telecaller sync | `Receiver::handle` in `Origin::run('telecaller_sync', …)`. Events older than 15 min ("catch-up") share a rolling batch id per company, which closes after 2 min idle and then emits `bulk.completed`. Fresh calls get **no** batch id, so they stay live. | Catch-up events are queued as items instead of processed in the request; the request returns 202. |
| Callyzer | `Origin::run('telecaller_sync', uuid per request)` | Batch as one job |
| Google Sheet sync (both commands) | `Origin::run('sheet_sync', uuid per sync run)` | Rows go through the lane's caps |
| Bulk WhatsApp / SMS / email | `Origin::run('bulk_action', batch uuid)` | *Start* creates one bulk job referencing the batch instead of N queue jobs. The worker sends 50 recipients per chunk using the existing per-recipient code. `refreshCounts()` keeps the 1.5 s polling UI working. |
| Bulk stage move / MCP `bulk_update_leads` / `change_leads_pipeline` | `Origin::run('bulk_action', uuid per request)` | More than 200 leads becomes an `update_leads` job, and the response says "queued". Under 200, nothing changes. |

**As built in step 6 (Step A):**
- Contact import: `ContactImportService::importRows()` runs as one batch (origin `import`) unless a caller already set one (a sheet sync keeps `sheet_sync`); `contact_import_batches.bulk_batch_id` stores it. A revert is one `bulk_action` batch.
- Telecaller: origin `telecaller_sync` for every event. Events about something older than `TELECALLER_CATCHUP_AFTER_MINUTES` (15) share a per-company batch until `TELECALLER_BATCH_IDLE_SECONDS` (120) of quiet; fresh events have no batch id (they stay live). The time comes from the record (`call.updated_at`, `lead.updated_at`, `note.created_at`, `task.updated_at`), because Telecaller's envelope has none. This is the default I proposed; you did not answer question 2, so both numbers are settings.
- Callyzer: one request = one batch (`telecaller_sync`).
- Google Sheet syncs: one stage turn / one sync run = one batch (`sheet_sync`).
- Screens: route middleware `bulkgate.bulk` on the 12 bulk SMS / WhatsApp / email start, retry and resend routes (batch id = the campaign, e.g. `bulk_whatsapp_batches:42`), the board bulk action, contacts bulk delete and Data Source bulk convert.
- MCP: the tools in `config('bulkgate.mcp_bulk_tools')` run as one `bulk_action` batch per call.
- Legacy webhooks: `webhook_deliveries.origin` / `bulk_batch_id` (never sent). With `WEBHOOKS_BULK_QUEUE` set, deliveries with a batch id, and their retries, go to that queue and the scheduler starts `QUEUE_WEBHOOK_BULK_WORKERS` (1) worker for it. Unset: nothing changes.

Step A alone gives every bulk event its origin and batch id.

**As built in step 8 (Step B):**
- `bulk_lane.api`: `bulk_submit` / `bulk_status` / `bulk_result` / `bulk_cancel` (MCP) and `/api/v2/bulk` (REST). An `import_contacts` job has origin `import`, the other types `bulk_action`.
- `bulk_lane.bulk_messages`: campaign start / retry failed / resend become one lane job (`campaign_send`) whose items are the existing per-recipient jobs (encrypted at rest), run with their own `handle()`; counts and the progress screen are unchanged. A single-recipient retry still goes straight to the queue.
- `bulk_lane.bulk_moves`: a board bulk action on more than `BULK_LANE_BOARD_THRESHOLD` (200) leads is answered at once with `{success: true, queued: true, job_id, message}`; the lane runs the same `LeadController::bulkAction` 50 leads at a time as the person who asked. Only the web route is routed: the MCP tools (`bulk_update_leads`, `change_leads_pipeline`) behave exactly as before.
- `bulk_lane.telecaller`: catch-up events are acknowledged at once and appended to the company's open catch-up job (one per catch-up batch); the lane files them in order and completes their `telecaller_events` log rows. Fresh events still file at once.
- **Not routed (on purpose):** the contact import screen (no answer to question 4, and "UI progress unchanged": it stays synchronous; big imports can use `bulk_submit`), the MCP `import_contacts` tool (existing tool, unchanged), and the Google Sheet syncs (already scheduler-run, time-boxed and read-budgeted; tagged since step 6). `bulk_lane.imports` / `bulk_lane.sheets` stay reserved. That is enough for summary mode and for the legacy queue split. Step B moves the heavy work itself off the request path.

### 2.6 Part 6: rate limiting and operations

**Token bucket:** `App\BulkGate\RateLimit\TokenBucket`.

- **Store:** Redis when `RATE_LIMIT_STORE=redis`, using an atomic Lua script. The fallback is a DB table `rate_limit_buckets` (`key` PK, `tokens` decimal, `updated_at` datetime(3)), refilled and consumed with a single atomic `UPDATE`. The file cache is not used because it is not atomic.
- **Keys:** `live:{company_id}` and `bulk:{company_id}`, plus `token:{connection_token_id}` when a per-connection token is used.
- **Defaults:** live 120/min/company (burst 120), overridable per company. Bulk-lane calls (`bulk_*`) use the bulk bucket. `initialize`, `ping` and `tools/list` are free.

**Middleware `bulkgate.ratelimit`** on `api/mcp/*` and `api/v2/*`:

- Every response gets `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset`. This is an additive change.
- In `enforce` mode, an empty bucket returns HTTP **429** with `Retry-After: N`. MCP gets a JSON-RPC error: `{"code": -32029, "message": "Rate limit exceeded: retry after N s", "data": {"retry_after": N}}`.
- `observe` mode only logs and counts hits. I suggest running observe for a week before enforcing, because the automation server averages ~69 calls/min and its peak is unknown.

**As built in step 9:**
- No answer on Redis, so `RATE_LIMIT_STORE=database` is the default (one atomic `UPDATE` on the database clock plus one read per call); `redis` uses an atomic Lua script instead. Mode is global (`RATE_LIMIT_MODE` off/observe/enforce); the limit can be raised or lowered per company (`rate_limit.live_per_min` on the Delivery health page).
- Applied to `POST /api/mcp/{slug}`, `/api/v2/changes` and `/api/v2/bulk*`, after authentication. Calls that name no account (e.g. `list_admins`, handshakes) are not counted. If the limiter itself fails, the call goes through.
- Super admin → **Delivery health** (`/superadmin/delivery-health`, auto-refresh 30 s) plus a per-company page with that company's switches (change log, webhooks v2, bulk lane paths) and numbers (calls a minute, bulk items a minute). This is where accounts are switched on.
- `ops:delivery-health` every 5 min (with `OPS_ALERTS_ENABLED`): oldest waiting webhook > `OPS_ALERT_DELAY_SECONDS` (300), more than `OPS_ALERT_FAILURES_PER_HOUR` (50) failed in the last hour, or an endpoint switched off automatically → email to `OPS_ALERT_EMAILS` (else every super admin), at most once per company and problem per `OPS_ALERT_COOLDOWN_MINUTES` (60).

**Hit counter:** `rate_limit_hits` (`company_id, day, bucket, hits, observed_only`), unique `(company_id, day, bucket)`.

**Super-admin screen:** `superadmin/delivery-health`, a new sidebar item. One row per company shows:

- legacy webhook pending count and oldest pending age
- v2 ready items and oldest age
- delivered and failed in the last 24 h
- running and queued bulk jobs (with %)
- rate-limit hits today

The screen auto-refreshes every 30 s, and each row drills into that company's endpoints.

**Alerts:** `ops:delivery-health` runs every 5 min and emails `OPS_ALERT_EMAILS` (falling back to super admins, the same pattern as company deletion). It alerts when:

- the oldest pending delivery for a company is older than 5 min, or
- failed sends exceed 50 in an hour, or
- an endpoint was auto-disabled.

There is a 1 h cooldown per company per alert type, held in cache.

---

## 3. Files I will touch

### New files

- `config/bulkgate.php`
- `app/BulkGate/`:
  - `Flags.php`, `Origin.php`
  - `Http/Middleware/RateLimitApi.php`
  - `Changes/ChangeLog.php`, `Changes/PayloadV2.php`, `Changes/Catalogue.php`, `Changes/ChangeEvent.php` (model), `Changes/Observers.php` + `Changes/{Lead,Contact,Note,Followup}Changes.php`
  - `Webhooks/V2FanOut.php`, `Webhooks/V2Scheduler.php`, `Webhooks/V2Sender.php`, `Webhooks/Models/{V2Item,V2Send}.php`, `Jobs/SendWebhookV2Job.php`
  - `Bulk/Models/{BulkJob,BulkJobItem}.php`, `Bulk/BulkLane.php`, `Bulk/Throttle.php`, `Bulk/Handlers/{ReadLeads,CreateNotes,UpdateLeads,ImportContacts,BulkMessages}.php`, `Bulk/ResultFile.php`
  - `RateLimit/TokenBucket.php`
  - `Http/Controllers/{ChangesController,BulkController,BulkResultController}.php`
  - `Mcp/{ChangeTools,LeadBatchTools,BulkLaneTools}.php`
  - `Console/{V2Pump,BulkPump,PurgeChanges,DeliveryHealth}.php`
  - `Mail/DeliveryHealthAlert.php`
  - `BulkGateServiceProvider.php`
- `app/Http/Controllers/SuperAdmin/DeliveryHealthController.php`, `resources/views/superadmin/delivery-health.blade.php`, `resources/views/emails/delivery-health-alert.blade.php`
- 9 migrations (§4)
- Tests:
  - `tests/Unit/BulkGate/*`: Origin, TokenBucket, cursor codec, signature, PayloadV2, LegacyMap, Throttle
  - `tests/Feature/BulkGate/*`: change log per event type, raw-SQL sites, sync_changes, get_leads_batch (query count), v2 single and batch delivery, retries, per-lead order, fairness, summary mode, bulk lane per type, cancel and resume, rate limit headers and 429, super-admin screen, alerts, legacy-unchanged snapshots
  - Feature tests are added with `git add -f`, because `.gitignore` lists `/tests/Feature`.
- Docs: `docs/webhooks-v2.md`, `docs/bulk-lane.md`, `docs/mcp-tools-v2.md` (examples for sync_changes, get_leads_batch and bulk_*), `docs/switch-on.md`, and `CHANGELOG.md` (new).

### Existing files changed

All changes are small and additive.

- `app/Providers/EventServiceProvider.php`: register new observers (CallReport, TelecallerCall, setu_calls)
- `app/Services/Webhooks/WebhookDispatcher.php`: queue routing by bulk context (only when `WEBHOOKS_BULK_QUEUE` is set), and `origin`/`bulk_batch_id` columns on delivery rows. **Envelope unchanged.**
- `app/Http/Controllers/Admin/WebhookController.php` and `resources/views/admin/webhooks/{form,show}.blade.php`: v2 fields behind flags
- `app/Mcp/McpToolRegistry.php`: register the 3 new modules. Existing tools are untouched.
- `app/Http/Middleware/AuthenticateMcpToken.php`: set origin `mcp` (no auth change)
- `routes/api.php`: `api/v2/*` group, and the rate-limit middleware on `api/mcp/*`
- `app/Console/Kernel.php` and `config/queue.php`: new scheduled commands and workers (`webhooks-v2`, `bulk-lane`, optional `webhooks-bulk`)
- `app/WaLite/Services/MessageIngestor.php`: status events in `applyStatus`, group-message event
- Bulk paths (Step A wrappers; Step B behind flags):
  - `ContactImportController`/`ContactImportService`
  - `Telecaller/Services/Receiver.php`, `Telecaller/Http/WebhookController.php`
  - `CallyzerWebhookController`
  - `Console/Commands/SyncGoogleSheets.php`, `GoogleSheetSyncService`
  - `BulkActionController` (*Start* methods)
  - `LeadController::bulkAction`, MCP `LeadExtraTools::bulkUpdate`, `LeadTools::changePipeline`
- Raw-SQL sites listed in §2.1: `recordMany` after each write
- `resources/views/superadmin/partials/sidebar.blade.php`, `routes/web.php` (superadmin group)

---

## 4. Migrations

All are additive, guarded with `hasTable`/`hasColumn`, and have a working `down()`.

| # | File | down() |
|---|---|---|
| 1 | `2026_11_28_100000_create_change_events_table` | drop table |
| 2 | `2026_11_28_100100_add_v2_columns_to_webhook_endpoints` (api_version, delivery_mode, batch_interval_seconds, batch_max, bulk_events, signature_scheme) | drop columns |
| 3 | `2026_11_28_100200_add_origin_to_webhook_deliveries` (origin, bulk_batch_id nullable + index) | drop columns |
| 4 | `2026_11_28_100300_create_webhook_v2_items_table` | drop table |
| 5 | `2026_11_28_100400_create_webhook_v2_sends_table` | drop table |
| 6 | `2026_11_28_100500_create_bulk_jobs_table` | drop table |
| 7 | `2026_11_28_100600_create_bulk_job_items_table` | drop table |
| 8 | `2026_11_28_100700_create_rate_limit_tables` (rate_limit_buckets, rate_limit_hits) | drop tables |
| 9 | `2026_11_28_100800_add_bulk_batch_id_to_contact_import_batches` | drop column |

No `doctrine/dbal` is needed, because no existing column is altered. Each migration is tested with `migrate` → `migrate:rollback` → `migrate` on MariaDB.

---

## 5. Order of work

Each step is one or more small commits with tests and leaves the suite green.

| Step | Work | Why this order |
|---|---|---|
| 1 ✅ | Foundations: `config/bulkgate.php`, `Flags`, `Origin` (route-inferred defaults, queue carry-over), service provider | Everything depends on it |
| 2 ✅ | Part 1 core: migration 1, `ChangeLog`, `PayloadV2`, `Catalogue`, observer hooks for lead/contact/note/followup | The durable log is the base for 3, 2 and 5 |
| 3 ✅ | Part 1 rest: call.logged, WaLite received/sent/delivered/read/failed and group, raw-SQL sites (`Raw::update` / `Raw::created`) | Completes coverage |
| 4 ✅ | Part 3: `sync_changes` (REST + MCP), purge command (daily 02:40) | The automation server can stop polling `list_leads` as soon as this lands, which cuts the 99k/day calls |
| 5 ✅ | Part 4: `get_leads_batch` (`App\BulkGate\Leads\LeadBatch`, reused later by the `read_leads` bulk job) | Independent and quick; replaces N × `get_lead` |
| 6 ✅ | Step A tagging of all bulk paths, plus migrations 3 and 9, plus the legacy `WEBHOOKS_BULK_QUEUE` split | Fixes the jam for existing receivers with zero format change |
| 7 ✅ | Part 2: migrations 2, 4 and 5 (+ `webhook_v2_bulk_batches`), fan-out, scheduler, sender, signing, retries, batch, summary + `bulk.completed` + result file, admin UI | The main v2 feature |
| 8 ✅ | Part 5: migrations 6 and 7, lane, handlers, MCP/REST tools, throttle, then Step B per path | Biggest behaviour change, so it lands last and behind per-path flags |
| 9 ✅ | Part 6: migration 8, token bucket, middleware, headers, 429s, super-admin screen, alerts | Observe mode first |
| 10 ✅ | Docs (webhooks-v2, bulk-lane, MCP tools v2, switch-on), CHANGELOG, flag report | Wrap-up |

**Test environment:** MariaDB locally (`setu_test` database), because migrations do not run on SQLite. Every step runs the full suite. Some `WebhookDeliveryTest` fixtures already fail on MySQL (missing `contacts.created_by` / `leads.contact_id` in fixtures). I will list them separately and not mask them.

---

## 6. Switching an account on

This section is the draft for `docs/switch-on.md`.

1. **Deploy and migrate.** Nothing changes for anyone yet.
2. **Global:** set `CHANGE_LOG_ENABLED=true` and `WEBHOOKS_BULK_QUEUE=webhooks-bulk`, then add the new worker counts.
3. **Per company,** from the super-admin page:
   - turn on `change_log.enabled`, so `sync_changes` starts having data
   - turn on `webhooks_v2.enabled`
4. **Per webhook,** in Admin → Webhooks → edit → "Webhooks v2":
   - set version 2 and batch mode
   - set bulk events to summary
   - set the signature to v2
   - pick events
5. **Bulk lane:** set `BULK_LANE_ENABLED=true`, then turn on the per-company `bulk_lane.*` flags one path at a time.
6. **Rate limits:** set `RATE_LIMIT_MODE=observe` for a week, check the super-admin screen, then switch to `enforce`.

Rolling back is the same steps in reverse. Turning a flag off returns that path to today's behaviour immediately, and the tables stay in place.

---

## 7. Questions for you

1. **Signature header.** Is it OK that v2 endpoints get `X-Setu-Signature: t=…,v1=…` **plus** `X-Setu-Signature-Legacy: sha256=…`, while legacy endpoints stay unchanged? My recommendation is yes.
2. **Telecaller live vs. catch-up.** Calls older than 15 min count as catch-up (bulk, summarised), and fresh calls stay live (per-record). Is that the right split?
3. **Rate limit.** Should it start in `observe` with 120/min/company, and is Redis available on production? Without Redis I use the DB-backed bucket.
4. **Contact import Step B** adds a "processing" state for files over 200 rows, while small files stay synchronous. Is that acceptable?
5. **`/api/v1/leads` leak (§0).** Should I fix it now on a separate branch?
6. **`lead.merged`.** There is no merge feature, so I will only catalogue the event. Do you want a merge feature as well? That would be separate work.
