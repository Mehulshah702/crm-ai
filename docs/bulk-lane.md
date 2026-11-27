# Bulk lane

The bulk lane runs big jobs in the background, 50 items at a time. Each round, every company with work gets one chunk. It stays within per-minute limits and slows down when live traffic needs the room. Use it instead of thousands of single calls.

## Turning it on

- **Global:** `BULK_LANE_ENABLED=true`. The scheduler then starts `bulk:work` (`BULK_LANE_WORKERS`, default 1) every minute.
- **Company:** Super admin → Delivery health → the company → the switches below. Each one is separate.

| Company switch | What runs in the lane |
|---|---|
| `bulk_lane.api` | Jobs submitted with `bulk_submit` (MCP) or `POST /api/v2/bulk` (REST) |
| `bulk_lane.bulk_messages` | Bulk SMS / WhatsApp / email campaigns: start, retry failed, resend |
| `bulk_lane.bulk_moves` | Board bulk actions on more than `BULK_LANE_BOARD_THRESHOLD` (200) leads |
| `bulk_lane.telecaller` | Telecaller catch-up events ("Send older records") |

With a switch off, that process works exactly as before.

## Job types (`bulk_submit`)

| type | items | params | each result |
|---|---|---|---|
| `read_leads` | lead ids | `include` (`notes`, `chats`, `followups`, `contact`), `per_lead_limit` | a `get_leads_batch` row |
| `create_notes` | `{lead_id, content}` | – | the `create_lead_note` result |
| `update_leads` | `{lead_id, stage_id?, title?, value?, status?, priority?, assigned_to?, tags?}` | – | `{stage?, lead?}` |
| `import_contacts` | rows: lists of cell values, no header | `mapping` (`{"0":"name","1":"phone_1",…}`), `on_duplicate` (`skip`, `update` or `create`), `tags`, `lead_pipeline_id` + `lead_stage_id`, `file_name` | `{import_batch_id}` |

How each type runs:

- Every type goes through the same code as the single tool or screen:
  - `create_lead_note` for notes;
  - `update_lead` for fields, and `transfer_lead_stage` for a stage (stage automations run);
  - the import screen's importer for imports.
- An import row the importer skips becomes a failed item with its reason, for example `Full Name is empty` or `A contact with phone … already exists`.
- An `import_contacts` job has origin `import`; the other types have `bulk_action`.
- All changes of one job share the job's `bulk_batch_id`.

**Limits:**

- `BULK_LANE_MAX_ITEMS_PER_JOB` (10,000) items per job.
- `BULK_LANE_MAX_OPEN_JOBS` (20) waiting or running jobs per company.
- A bad job is refused at submit, with a message naming the item.

## API

### MCP

```json
{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"bulk_submit","arguments":{
  "admin_email":"owner@unicrop.example",
  "type":"create_notes",
  "items":[{"lead_id":5521,"content":"Called, interested in 50 kg"},{"lead_id":5522,"content":"No answer"}],
  "priority":5
}}}
```

→ `{"job_id":"8c1f…","status":"queued","total":2}`

The other tools:

- `bulk_status` `{job_id}` →
  ```json
  {"job_id":"8c1f…","type":"create_notes","status":"running","total":2,"done":1,"failed":0,"pending":1,"percent":50.0,"eta_seconds":3,"origin":"bulk_action","bulk_batch_id":"…","source":"mcp","error":null,"created_at":"…","started_at":"…","finished_at":null}
  ```
- `bulk_result` `{job_id}` → `{"job_id":"…","status":"done","result_url":"https://…/api/v2/bulk/8c1f…/result.jsonl?expires=…&signature=…","expires_at":"…"}`
- `bulk_cancel` `{job_id}` → the status. Items not started yet become `skipped`; a chunk already running finishes.

### REST

The endpoints use the same tokens as the MCP server. With the master token, name the account with `?admin_email=` or the `X-Setu-Admin-Email` header.

```bash
curl -X POST "https://crm.example.com/api/v2/bulk?admin_email=owner@unicrop.example" \
  -H "Authorization: Bearer $MCP_TOKEN" -H "Content-Type: application/json" \
  -d '{"type":"read_leads","items":[5521,5522,5523],"params":{"include":["notes","chats"]}}'
```

```bash
curl "https://crm.example.com/api/v2/bulk/8c1f…?admin_email=owner@unicrop.example" -H "Authorization: Bearer $MCP_TOKEN"
```

```bash
curl "https://crm.example.com/api/v2/bulk/8c1f…/result?admin_email=owner@unicrop.example" -H "Authorization: Bearer $MCP_TOKEN"
```

```bash
curl -X POST "https://crm.example.com/api/v2/bulk/8c1f…/cancel?admin_email=owner@unicrop.example" -H "Authorization: Bearer $MCP_TOKEN"
```

What each call returns:

1. `POST /api/v2/bulk` submits the job and answers `202 {job_id, status, total}`.
2. `GET /api/v2/bulk/{job_id}` returns the same status as `bulk_status`.
3. `GET /api/v2/bulk/{job_id}/result` returns `{result_url, expires_at}`.
4. `POST /api/v2/bulk/{job_id}/cancel` cancels the job and returns its status.

Errors come back as `{"error":{"code","message"}}`:

- `invalid_job` (422)
- `bulk_lane_disabled` (403)
- `not_found` (404)
- `rate_limited` (429)

### Results

`result_url` downloads JSONL, one line per item in submit order. It works while the job runs too, showing the results so far, and stays valid for `BULK_LANE_RESULT_TTL_HOURS` (72) hours.

```
{"seq":1,"status":"done","result":{…},"error":null}
{"seq":2,"status":"failed","result":null,"error":"Lead 987654 was not found for this tenant."}
```

### Job events

When a job ends, the change log records `job.completed`, or `job.failed` when no item succeeded. The event includes the status and the `result_url`. It reaches webhooks v2 and `sync_changes` like any other event, including webhooks in summary mode.

## Statuses

`queued` → `running` → `done`, `failed` (nothing succeeded) or `cancelled`. `paused` exists in the table for later use.

## How the worker behaves

**Fairness:**

- Each round, every company with open jobs gets one chunk of its best job: highest `priority` (1–9) first, then the one served longest ago.
- The company served longest ago goes first.
- A 3-item job is never stuck behind another company's 10,000-item job.

**Caps:**

- `BULK_LANE_MAX_ITEMS_PER_MIN` (3,000) items a minute for the whole server.
- `BULK_LANE_COMPANY_MAX_ITEMS_PER_MIN` (600) per company. Change it per company on its super-admin page.

**Adaptive chunk size.** Before each chunk the worker checks three numbers:

| Signal | Limit |
|---|---|
| Webhook backlog (v1 deliveries + v2 items waiting) | `BULK_LANE_MAX_WEBHOOK_BACKLOG` (2,000) |
| p95 time of the last 20 chunks | `BULK_LANE_MAX_P95_CHUNK_MS` (20,000 ms) |
| Database `Threads_running` | `BULK_LANE_MAX_DB_THREADS_RUNNING` (25) |

If any is over its limit, the chunk size halves (down to 10) and the worker pauses `BULK_LANE_PAUSE_SECONDS` (2). Once healthy, the size grows back by 10 per chunk, up to 50.

**Crashes and restarts:**

- Items are marked one by one, so a restarted worker resumes at the first pending item.
- An item whose chunk crashed 3 times is failed (`Gave up after 3 tries.`).
- One job is worked by one worker at a time (a cache lock).

**Clean-up:** finished jobs are deleted after `CHANGE_LOG_RETENTION_DAYS` (30) by `changes:purge`.

## Routed processes in detail

### Bulk SMS / WhatsApp / email (`bulk_lane.bulk_messages`)

- **What changes:** start, retry failed and resend create **one** lane job instead of one queue job per recipient. A single-recipient retry still goes straight to the queue.
- **Items:** the existing per-recipient jobs, encrypted at rest. Each runs its own `handle()`, so sending, the lead timeline entry and the campaign counts (`refreshCounts`) are unchanged. The progress screen works as before.
- **Batch id:** the campaign itself, e.g. `bulk_whatsapp_batches:42`.

### Board bulk actions (`bulk_lane.bulk_moves`)

- **When it applies:** a selection of more than `BULK_LANE_BOARD_THRESHOLD` (200) leads.
- **What the screen gets:** an immediate `{success: true, queued: true, job_id, message}`.
- **How it runs:** the lane applies the same `LeadController::bulkAction` 50 leads at a time, as the person who asked, so permissions, stage automations and history are the usual ones.
- **What is not affected:** smaller selections, and the MCP tools `bulk_update_leads` and `change_leads_pipeline`.

### Telecaller catch-up (`bulk_lane.telecaller`)

- **What counts as catch-up:** an event about something older than `TELECALLER_CATCHUP_AFTER_MINUTES` (15).
- **What happens:** it is acknowledged at once and added to the company's open catch-up job (one job per catch-up batch). The lane files the events in order and completes their `telecaller_events` log rows.
- **Fresh events** are filed at once, as before.

### Not routed

- **The contact import screen** stays as it is. For big files, use `bulk_submit` with `import_contacts`.
- **The MCP `import_contacts` tool** is unchanged, since existing tools keep their behaviour.
- **The Google Sheet syncs** are unchanged. They already run in the scheduler, limited in time and in Google reads, and are tagged with `sheet_sync` and a batch id.
