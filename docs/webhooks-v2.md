# Webhooks v2

Webhooks v2 is an opt-in delivery mode for one webhook URL at a time. Existing (v1) webhooks are not changed in any way: same event names, same body, same `X-Setu-Signature: sha256=…`, same retries. See [WEBHOOKS.md](WEBHOOKS.md) for v1.

What v2 adds:

| | v1 (today) | v2 |
|---|---|---|
| Body | `{id, event, created_at, account, data}` | Same, plus `sequence`, `origin`, `bulk_batch_id`; `data` holds the **full record** |
| Source | Model observers, built at dispatch | The durable change log (`change_events`), written in the same transaction as the change |
| Queue | One shared FIFO queue for every company | Per-company outbox, companies take turns, open requests capped per URL |
| Order | Not guaranteed | Events of one lead arrive in order |
| Batching | No | Optional: up to 50 events per POST |
| Imports, syncs, bulk actions | One request per record | `per_record` (the same as v1), or `summary`: one `bulk.completed` with a download link |
| Retries | 1, 5, 15, 60, 360, 1440 min | 30 s, 2 min, 10 min, 30 min, 2 h, 6 h, then failed |
| Signature | `X-Setu-Signature: sha256=<hex>` | `X-Setu-Signature: t=<unix>,v1=<hex>` (plus the v1 form in `X-Setu-Signature-Legacy`) |

## Turning it on

All three must be on:

1. **Global:** `CHANGE_LOG_ENABLED=true` and `WEBHOOKS_V2_ENABLED=true` in `.env`. The second one also starts the scheduler (`webhooks:v2-pump`) and the `webhooks-v2` workers.
2. **Company:** Super admin → **Delivery health** → the company → switch on **Change log** and **Webhooks v2**.
3. **Webhook:** Admin → Webhooks → edit → **Webhooks v2** section → Format **v2**. Then choose:
   - **Delivery:** one event per request, or batches.
   - **Batch every:** 5–30 s.
   - **Max per batch:** up to 50.
   - **Imports, syncs and bulk actions:** `per_record` or `summary`.
   - **Signature header:** `v2` or `legacy`.
   - **v2 events:** which event types to send.

A webhook gets **either** the v1 or the v2 format, never both. Switching it back to "Classic (v1)" restores v1 delivery. Events waiting for it in the v2 outbox are then marked failed and are not sent.

## The body

### One event (delivery mode `single`)

```json
{
  "id": "6f0c3e8a-2b7f-4d0a-9a51-3c1e2f7b9d10",
  "event": "lead.stage_changed",
  "account": {"id": 12, "name": "Unicrop Biochem"},
  "created_at": "2026-11-28T10:15:02.418+05:30",
  "sequence": 884213,
  "origin": "telecaller_sync",
  "bulk_batch_id": null,
  "data": {
    "lead": {
      "id": 5521, "title": "Ravi Patel", "status": "open", "priority": "high", "value": 25000,
      "pipeline": {"id": 3, "name": "Sales"},
      "stage": {"id": 14, "name": "Demo"},
      "previous_stage": {"id": 13, "name": "Contacted"},
      "source": {"id": 2, "name": "Phone call"},
      "assigned_to": {"id": 7, "name": "Ravi", "email": "ravi@example.com"},
      "tags": ["Wheat"],
      "contact": {"id": 901, "name": "Ravi Patel", "phones": ["+919800000001"], "emails": [], "city": "Surat", "...": "..."},
      "url": "https://…/leads/5521",
      "created_at": "2026-11-20T09:00:00+05:30",
      "updated_at": "2026-11-28T10:15:02+05:30",
      "deleted_at": null
    },
    "previous": {"pipeline_id": 3, "stage_id": 13}
  }
}
```

The envelope fields:

| Field | Meaning |
|---|---|
| `id` | Unique per event. Use it to ignore duplicates; a retry carries the same id. |
| `sequence` | A global, increasing number. Use it to order events and to resume `sync_changes`. |
| `origin` | `user` (a screen), `api`, `mcp`, `import`, `telecaller_sync`, `sheet_sync`, `bulk_action` or `system`. |
| `bulk_batch_id` | Set when the change came from an import, a Telecaller catch-up, a sheet sync or a bulk action. All changes of one batch share it. |

PAN and Aadhaar numbers are never in a v2 body.

### A batch (delivery mode `batch`)

```json
{
  "batch_id": "0b3e…",
  "account": {"id": 12, "name": "Unicrop Biochem"},
  "events": [ { …event as above… }, { … } ]
}
```

- A batch holds up to `Max per batch` events (at most 50).
- It is sent when it is full, or when its oldest event has waited `Batch every` seconds (5–30).
- Events in `events` are in order.

## Events

| Event | `data` |
|---|---|
| `lead.created` | `lead` |
| `lead.updated` | `lead`, `changed_fields` (e.g. `["title","value"]`), `previous` (old values of those fields). Fires for every change, manual edits in the lead panel included. |
| `lead.stage_changed` | `lead` (with `previous_stage`, and `previous_pipeline` when the pipeline changed), `previous` |
| `lead.assigned` | `lead`, `previous.assigned_to` |
| `lead.status_changed` | `lead`, `previous.status`, `transition`: `won`, `lost` or `reopened` |
| `lead.deleted` | `lead`, `permanent` |
| `lead.merged` | Reserved: SetuCRM has no merge feature yet |
| `contact.created` / `contact.updated` / `contact.deleted` | `contact` (updated: + `changed_fields`, `previous`) |
| `note.created` / `note.updated` | `note` (with `lead_id`, `contact_id`, author) |
| `followup.created` / `followup.completed` / `followup.missed` | `followup` (with `lead_id`, assignee, dates); completed and missed add `previous.status` |
| `call.logged` | `call`: `source` (`telecaller`, `callyzer`, `setu_pro`), direction, status, phone, agent, `started_at`, `duration_sec`, `recording_url`. Also `lead`. |
| `walite.message.received` / `.sent` | `message` (`id`, `chat_id`, `lead_id`, `direction`, `body`/`text`, `type`, `media_url`, `status`, `created_at`), `chat`, `number`, `lead` |
| `walite.message.delivered` / `.read` / `.failed` | Same as above, plus `previous.status`. Ticks only move forward, so each fires at most once. |
| `walite.group.message.received` | `message` (with `group_id`, `sender`), `group`, `lead` |
| `bulk.completed` | `bulk`: see Summary mode below |
| `job.completed` / `job.failed` | `job`: a bulk lane job ([bulk-lane.md](bulk-lane.md)) |

Within one change, the order is always:

- `lead.stage_changed` → `lead.assigned` → `lead.status_changed` → `lead.updated`.

## Headers

| Header | Value |
|---|---|
| `X-Setu-Event` | The event type, or `batch` |
| `X-Setu-Event-Id` | The event id (single mode). The same on every retry. |
| `X-Setu-Batch-Id` | The batch id (batch mode). The same on every retry. |
| `X-Setu-Delivery` | The id of this POST |
| `X-Setu-Timestamp` | Unix time of this attempt |
| `X-Setu-Attempt` | 1, 2, … |
| `X-Setu-Signature` | `t=<unix>,v1=<hex>` (signature scheme `v2`), or `sha256=<hex>` (scheme `legacy`) |
| `X-Setu-Signature-Legacy` | `sha256=<hex>`. Only with scheme `v2`, so a receiver that still checks the v1 form keeps working during a switch-over. |

The HMAC is the same in every form:

```
hex = HMAC-SHA256(secret, "<t>." + raw_body)
```

`t` is the value in the header (and in `X-Setu-Timestamp`). Always use the **raw** body bytes; never re-encode the JSON before checking.

### Checking the signature (Python)

```python
import hmac, hashlib, time

def verify(secret: str, raw_body: bytes, header: str, max_age=300) -> bool:
    parts = dict(p.split("=", 1) for p in header.split(","))
    t, sig = parts["t"], parts["v1"]
    if abs(time.time() - int(t)) > max_age:
        return False
    expected = hmac.new(secret.encode(), f"{t}.".encode() + raw_body, hashlib.sha256).hexdigest()
    return hmac.compare_digest(expected, sig)
```

### Checking the signature (PHP)

```php
parse_str(str_replace(',', '&', $_SERVER['HTTP_X_SETU_SIGNATURE']), $p);   // t, v1
$raw = file_get_contents('php://input');
$ok = abs(time() - (int) $p['t']) <= 300
    && hash_equals(hash_hmac('sha256', $p['t'].'.'.$raw, $secret), $p['v1']);
```

## Delivery, retries, duplicates

- **Success:** answer 2xx within 10 seconds. A 2xx is never sent again.
- **Final failure:** 4xx, except 408, 425 and 429, fails at once. It means the receiver rejected the request.
- **Retried failures:** anything else (5xx, timeout, connection error) is retried after 30 s, 2 min, 10 min, 30 min, 2 h and 6 h, then marked failed.
- **Identical retries:** a retry sends exactly the same body, with the same `X-Setu-Event-Id` / `X-Setu-Batch-Id`. Only the timestamp, signature and attempt headers change. Store the ids you have handled and ignore repeats.
- **Order per lead:** while an event of a lead is in flight or waiting to retry, later events of the same lead wait. Other leads are not held up.
- **Fairness:** every company with waiting events gets one request per round. Each URL has at most `WEBHOOKS_V2_ENDPOINT_INFLIGHT` (2) requests open at once. One company's 4,000-event import cannot hold up another company.
- **Auto switch-off:** a request that fails every attempt counts once toward the 25-in-a-row automatic switch-off, the same rule as v1.

## Summary mode (imports, syncs, bulk actions)

With **Imports, syncs and bulk actions = summary**, events that carry a `bulk_batch_id` are not sent one by one. They come from:

- a contact import;
- a Telecaller catch-up ("Send older records");
- a Callyzer upload;
- a Google Sheet sync;
- a bulk SMS / WhatsApp / email campaign;
- a board bulk action, or an MCP bulk tool.

Once the batch has had no new change for `WEBHOOKS_V2_BULK_IDLE_SECONDS` (60), the webhook gets one event:

```json
{
  "event": "bulk.completed",
  "bulk_batch_id": "c2b0…",
  "origin": "import",
  "data": {
    "bulk": {
      "bulk_batch_id": "c2b0…",
      "origin": "import",
      "counts": {"contact.created": 1402, "lead.created": 1390, "note.created": 12},
      "total": 2804,
      "started_at": "2026-11-28T10:00:01+05:30",
      "finished_at": "2026-11-28T10:09:40+05:30",
      "result_file_url": "https://…/api/v2/bulk-results/88?from=0&to=885020&expires=…&signature=…",
      "result_file_expires_at": "2026-12-05T10:10:41+05:30"
    }
  }
}
```

- **The result file:** `result_file_url` downloads every change of the batch as JSONL, one v2 event per line, in order. The signed link is the only credential, and it works for `WEBHOOKS_V2_RESULT_FILE_TTL_DAYS` (7) days.
- **Growing batches:** if more changes join the same batch later (a long Telecaller catch-up), a second `bulk.completed` covers only those.
- **What `per_record` does:** every record is sent as it happens, as in v1. Such a webhook can also subscribe to `bulk.completed`.
- **Telecaller:** only events about something older than `TELECALLER_CATCHUP_AFTER_MINUTES` (15) are catch-up. A call that just ended is always sent at once.

## The v1 jam fix without v2

`WEBHOOKS_BULK_QUEUE=webhooks-bulk` keeps **v1** webhooks exactly as they are, but sends deliveries created by bulk work (and their retries) to their own queue and worker. Live events then never wait behind an import. This needs no change on the receiver.

## Reading the same data without webhooks

`sync_changes` (MCP) and `GET /api/v2/changes` (REST) return the same v2 events from the change log. See [mcp-tools-v2.md](mcp-tools-v2.md).

## Known gaps

- **Tags:** adding or removing a tag is not an event (the same as v1). A tag added right after a lead is created by direct database code may be missing from that `lead.created`.
- **Follow-ups:** the nightly move from pending to in_progress, a cancelled follow-up restored by Telecaller, and follow-up deletes (stage clean-up) are not events.
- **Merges:** `lead.merged` is reserved; SetuCRM has no merge feature.
- **Late tagging:** changes made before the change log was switched on for a company are not in it.
- **Cache:** the change log's "open transaction" markers live in the cache. With more than one app server, set `CHANGE_LOG_CACHE_STORE` to a shared store (redis or database).
