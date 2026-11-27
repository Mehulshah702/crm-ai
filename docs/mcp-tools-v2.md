# New MCP tools and REST endpoints (bulk gate)

These are new tools. Every existing MCP tool keeps its exact input and output.

All examples use the MCP endpoint `POST /api/mcp/main` with the master token (`Authorization: Bearer $MCP_TOKEN`) and `admin_email` naming the account. A connection token pinned to one account needs no `admin_email`.

| Tool | REST twin | Needs |
|---|---|---|
| `sync_changes` | `GET /api/v2/changes` | `CHANGE_LOG_ENABLED` + company switch **Change log** |
| `get_leads_batch` | – | nothing (read only, always available) |
| `bulk_submit`, `bulk_status`, `bulk_result`, `bulk_cancel` | `/api/v2/bulk…` | `BULK_LANE_ENABLED` + company switch `bulk_lane.api` ([bulk-lane.md](bulk-lane.md)) |

When rate limiting is on (`RATE_LIMIT_MODE` = `observe` or `enforce`), every response carries:

- `X-RateLimit-Limit`
- `X-RateLimit-Remaining`
- `X-RateLimit-Reset` (unix time when the bucket is full again)

In `enforce` mode a call over the limit gets HTTP 429 with `Retry-After`. Over MCP the body is:

```json
{"jsonrpc":"2.0","id":1,"error":{"code":-32029,"message":"Rate limit exceeded: retry after 12 s.","data":{"retry_after":12}}}
```

The limit is 120 calls a minute per account; the bulk tools have their own 30 a minute. `initialize`, `ping` and `tools/list` are free.

---

## sync_changes

Everything that changed in the account since your last call, oldest first. Use it instead of polling `list_leads`.

| Argument | |
|---|---|
| `since` | `next_cursor` from your previous call; or an ISO-8601 time; or empty for the last 24 hours |
| `limit` | 1–500, default 100 |
| `types` | Only these event types (see [webhooks-v2.md](webhooks-v2.md#events)). Keep the same `types` with a cursor. |

First call:

```json
{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"sync_changes","arguments":{
  "admin_email":"owner@unicrop.example","limit":200
}}}
```

Result (`structuredContent`):

```json
{
  "changes": [
    {"id":"6f0c…","event":"lead.created","account":{"id":12,"name":"Unicrop Biochem"},"created_at":"2026-11-28T10:15:02.418+05:30",
     "sequence":884213,"origin":"telecaller_sync","bulk_batch_id":null,"data":{"lead":{"id":5521,"title":"Ravi Patel","...":"..."}}},
    {"id":"a91d…","event":"lead.deleted","sequence":884220,"...":"...","data":{"lead":{"id":5400},"permanent":false}}
  ],
  "deleted": {"leads":[5400], "contacts":[]},
  "next_cursor": "YzE6ODg0MjIw",
  "has_more": true
}
```

Next calls: pass `"since": "<next_cursor>"`. While `has_more` is true, call again at once; when it is false, wait (e.g. 30 s) and call again with the same cursor.

**Guarantees:**

- **Nothing is skipped.** The cursor never moves past a change that is still being committed. A change made inside a long transaction (a big import) appears when that transaction commits. A change from the last `CHANGE_LOG_SETTLE_SECONDS` (2) appears on the next call.
- **Each change appears once,** in `sequence` order.
- **Retention:** the log keeps `CHANGE_LOG_RETENTION_DAYS` (30) days. An older cursor gets `cursor_expired`: re-read your data, then start again from a time.

Errors (MCP: `isError` with text `<code>: <message>`):

| Code | REST status | Meaning |
|---|---|---|
| `change_log_disabled` | 403 | The change log is not on for this account |
| `invalid_cursor` | 422 | `since` is not a cursor, a time or empty |
| `invalid_types` | 422 | Unknown event type |
| `invalid_limit` | 422 | `limit` outside 1–500 |
| `cursor_expired` | 410 | Older than the retention |

REST:

```bash
curl "https://crm.example.com/api/v2/changes?admin_email=owner@unicrop.example&since=YzE6ODg0MjIw&limit=500&types=lead.created,lead.updated" \
  -H "Authorization: Bearer $MCP_TOKEN"
```

---

## get_leads_batch

Up to 100 leads in one call, with what you need to act on them. The number of database queries stays the same whether you ask for 1 lead or 100.

| Argument | |
|---|---|
| `lead_ids` | 1–100 lead ids |
| `include` | Any of `notes`, `chats`, `followups`, `contact` (default all). `chats` fills `last_messages`. |
| `per_lead_limit` | Most notes, messages and follow-ups per lead: 1–50, default 20 |

```json
{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"get_leads_batch","arguments":{
  "admin_email":"owner@unicrop.example","lead_ids":[5521,5522,999999],"include":["notes","chats","followups","contact"],"per_lead_limit":5
}}}
```

```json
{
  "leads": [
    {
      "lead": {"id":5521,"title":"Ravi Patel","status":"open","priority":"high","ai_enabled":true,"value":"25000.00",
               "pipeline":{"id":3,"name":"Sales"},"stage":{"id":14,"name":"Demo"},"assigned_to":{"id":7,"name":"Ravi"},
               "contact":{"id":901,"name":"Ravi Patel","phones":["+919800000001"],"emails":[]},"created_at":"2026-11-20 09:00:00","tags":["Wheat"]},
      "contact": {"id":901,"name":"Ravi Patel","phones":["+919800000001"],"emails":[],"address":null,"city":"Surat","...":"..."},
      "notes": [{"id":77,"note":"Called, interested","created_by":{"id":7,"name":"Ravi"},"created_at":"…","updated_at":"…"}],
      "last_messages": [
        {"id":3301,"channel":"walite","chat_id":88,"lead_id":5521,"direction":"inbound","type":"text","body":"Price for 50 kg?","status":null,"created_at":"…"},
        {"id":120,"channel":"whatsapp","chat_id":null,"lead_id":5521,"direction":"outbound","type":"template","template_name":"price_list","status":"sent","created_at":"…"}
      ],
      "followups": [{"id":45,"title":"Call back","status":"pending","followup_date":"…","assigned_to":{"id":7,"name":"Ravi"},"...":"..."}]
    }
  ],
  "missing_ids": [999999]
}
```

**How the result is built:**

- **`lead`** has exactly the fields of `get_lead`'s lead block (the two tools share that code), plus `tags`.
- **Order:** leads come back in the order asked. Repeated ids come back once.
- **`last_messages`** merges WhatsApp Lite and WhatsApp (Cloud API) messages, newest first.
- **`followups`** lists open ones first, then the latest.
- **`missing_ids`:** ids that are not leads of this account (deleted, Data Source, another company) land here, just as `get_lead` refuses them.
- PAN and Aadhaar are never included.

---

## bulk_submit / bulk_status / bulk_result / bulk_cancel

See [bulk-lane.md](bulk-lane.md) for the job types, examples and how the worker behaves. In short:

1. `bulk_submit` `{type, items, params?, priority?}` → `{job_id, status, total}`.
2. Poll `bulk_status` `{job_id}`, or listen for the `job.completed` / `job.failed` webhook.
3. `bulk_result` `{job_id}` → a signed JSONL link with one line per item.
4. `bulk_cancel` `{job_id}` stops what has not started.

---

## Picking the right tool (for automation clients)

| Need | Before | Now |
|---|---|---|
| "What changed?" | `list_leads` every few minutes | `sync_changes` with a cursor, or webhooks v2 |
| Details of many leads | N × `get_lead` / `get_lead_details` | `get_leads_batch` (100 per call), or a `read_leads` bulk job for thousands |
| Notes on many leads | N × `create_lead_note` | `bulk_submit` `create_notes` |
| Move or update many leads | `bulk_update_leads` (≤ 1000, runs in the request) | the same, or `bulk_submit` `update_leads` (≤ 10,000, in the background) |
| Import a big list | `import_contacts` (one request) | `bulk_submit` `import_contacts` |
