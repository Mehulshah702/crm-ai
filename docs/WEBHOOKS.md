# Outgoing webhooks

SetuCRM sends a signed JSON `POST` to a company's own URL a few seconds after
something happens (new lead, WhatsApp reply, ...). It replaces polling the CRM
every minute.

> Looking for batching, full records, fair per-company delivery, per-lead order or
> import summaries? See [webhooks-v2.md](webhooks-v2.md). It is opt-in per webhook;
> everything on this page stays exactly as it is.

- Each company (admin account, `admin_id`) manages its own URLs under
  **Sidebar → Webhooks**. A company only ever receives its own events.
- Permissions: `webhook.view`, `webhook.create`, `webhook.edit`,
  `webhook.delete` (the Admin role gets all four).

## Events

| Event | Sent when |
|---|---|
| `lead.created` | A lead is added from anywhere (screen, import, sheet sync, website integration, inbound webhook, MCP) |
| `lead.updated` | Any lead field changes; `data.changes` has each field's `from` / `to` |
| `lead.stage_changed` | The lead moves stage or pipeline; `data.previous.stage` / `data.previous.pipeline` |
| `lead.assigned` | The lead is given to another user; `data.previous.assigned_to` |
| `lead.priority_changed` | Priority changes; `data.previous.priority` |
| `lead.deleted` | The lead is deleted |
| `contact.created` / `contact.updated` / `contact.deleted` | Contact added / changed / deleted |
| `followup.created` / `followup.completed` / `followup.missed` | Follow-up scheduled / done / missed |
| `note.created` | A note is written on a lead or contact |
| `order.created` | An order is recorded on a lead |
| `whatsapp.message.received` | A customer's WhatsApp reply arrives through MSG91 |
| `whatsapp.message.sent` | The CRM sends a WhatsApp message (lead chat, stage rule, reply automation, bulk) |
| `walite.message.received` | A customer messages one of the company's WhatsApp Lite numbers |
| `walite.message.sent` | A message is sent from a WhatsApp Lite number (CRM, Salesbot, broadcast or the phone) |
| `walite.group.message.received` | Someone posts in a WhatsApp group shared with the CRM |
| `walite.group.message.sent` | A message is sent to a shared WhatsApp group from a WhatsApp Lite number |
| `webhook.test` | Only from the **Send test** button |

## What arrives

Headers:

| Header | Meaning |
|---|---|
| `X-Setu-Event` | Event name |
| `X-Setu-Event-Id` | Event id (same as `id` in the body). Use it to ignore duplicates |
| `X-Setu-Delivery` | This delivery (one event to one URL) |
| `X-Setu-Timestamp` | Unix time the request was signed |
| `X-Setu-Signature` | `sha256=` + HMAC-SHA256 of `"<timestamp>.<raw body>"` with the URL's secret |
| `X-Setu-Attempt` | 1 for the first try, 2+ for retries |

Body:

```json
{
  "id": "cd6bf521-41e6-4d9b-8664-6d576b4930ab",
  "event": "lead.created",
  "created_at": "2026-11-14T10:15:02+05:30",
  "account": { "id": 1, "name": "Unicrop Biochem", "domain": "unicropbiochem.com" },
  "data": {
    "lead": {
      "id": 812, "title": "Ravi Patel - Humic acid 50 kg", "status": "open", "value": 45000,
      "priority": "high",
      "pipeline": { "id": 3, "name": "Agrochemical" },
      "stage": { "id": 11, "name": "Database" },
      "source": { "id": 2, "name": "Website" },
      "assigned_to": { "id": 7, "name": "Amit Shah", "email": "amit@example.com" },
      "tags": [],
      "contact": { "id": 640, "name": "Ravi Patel", "phones": ["+919876543210"], "emails": ["ravi@example.com"], "city": "Rajkot", "state": "Gujarat", "country": "India" },
      "url": "https://setucrm.com/leads/812",
      "created_at": "2026-11-14T10:15:01+05:30"
    }
  }
}
```

`whatsapp.message.*` events carry `data.message`: `direction`, `phone`, `body`,
`template_name`, `source`, `status`, `customer_name`, `sent_at` and a short
`lead` block with the contact's name, phones and emails.

## Python receiver (replaces the every-minute watcher)

```python
# pip install flask
import hashlib, hmac, json, os, time
from flask import Flask, abort, request

SECRET = os.environ["SETU_WEBHOOK_SECRET"].encode()   # whsec_... from the Webhooks page
seen = set()                                          # use a database table in production
app = Flask(__name__)

@app.post("/setu-webhook")
def setu_webhook():
    raw = request.get_data()                          # raw bytes, exactly as signed
    ts = request.headers.get("X-Setu-Timestamp", "")
    sig = request.headers.get("X-Setu-Signature", "")

    if not ts.isdigit() or abs(time.time() - int(ts)) > 300:
        abort(400)                                    # too old: possible replay
    expected = "sha256=" + hmac.new(SECRET, ts.encode() + b"." + raw, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, sig):
        abort(401)

    event = json.loads(raw)
    if event["id"] in seen:                           # retries can repeat an event
        return "ok"
    seen.add(event["id"])

    if event["event"] == "lead.created":
        lead = event["data"]["lead"]
        print("New lead", lead["title"], lead["contact"]["phones"])
    elif event["event"] == "whatsapp.message.received":
        msg = event["data"]["message"]
        print("WhatsApp from", msg["phone"], ":", msg["body"])
    elif event["event"] == "walite.group.message.received":
        print("Group message", event["data"])

    return "ok"                                       # answer 2xx within 10 seconds
```

The URL must be public `https://`. Zapier, Make and n8n "catch hook" URLs also
work as they are.

## Retries and failures

- Any 2xx answer = delivered. No connection, timeout (10 s), 5xx, 408, 425 and
  429 are retried after 1, 5, 15, 60, 360 and 1440 minutes (7 tries, about 31 h).
- Other 4xx answers fail at once (the receiver rejected the request).
- After 25 events in a row that failed every try, the URL switches itself off;
  the reason is shown on its page. Switch it back on under Edit.
- Every delivery is listed on the webhook's page with the body sent and the
  answer received, and can be sent again with **Resend**.
- Delivery is "at least once": ignore an event `id` you already handled.

## WhatsApp Lite and WhatsApp group events

`walite.message.*` come from the one-to-one chats of the company's WhatsApp
Lite (QR-linked) numbers; `walite.group.message.*` from the WhatsApp groups
those numbers are in, for groups that are **shared** with the CRM (private
groups are never stored, so nothing is sent for them). Messages imported from
a number's history are not sent: they are old, not new.

`walite.message.received` / `walite.message.sent`:

```json
"data": {
  "message": { "id": 991, "wa_message_id": "3EB0...", "direction": "inbound", "type": "text",
               "body": "Is 50 kg available?", "media_name": null, "media_mime": null,
               "status": null, "sent_at": "2026-11-14T10:15:02+05:30", "sent_by": null },
  "chat":    { "id": 120, "jid": "919876543210@s.whatsapp.net", "phone": "919876543210", "name": "Ravi Patel" },
  "number":  { "id": 3, "name": "Sales 1", "phone": "919800000000" },
  "lead":    { "id": 812, "title": "Ravi Patel", "pipeline": {...}, "stage": {...}, "contact": {...} }
}
```

`walite.group.message.received` / `walite.group.message.sent`:

```json
"data": {
  "message": { "id": 5521, "direction": "inbound", "type": "text", "body": "Stock update",
               "sender": { "phone": "919811111111", "name": "Amit", "jid": "..." },
               "sent_at": "...", "sent_by": null, "...": "..." },
  "group":   { "id": 14, "jid": "1203630...@g.us", "name": "Dealers Gujarat", "size": 48 },
  "number":  { "id": 3, "name": "Sales 1", "phone": "919800000000" },
  "lead":    null
}
```

`sent_by` is the CRM user who sent it, when it was sent from the CRM.

## Going live

1. `php artisan migrate`: creates `webhook_endpoints` and `webhook_deliveries`
   and adds the four permissions to the Admin role.
2. `QUEUE_CONNECTION` must be `database` (or `redis`) with the `jobs` table
   present. With `sync`, webhooks would be sent while the user waits.
3. The scheduler (`schedule:run` every minute) already starts the queue
   workers; it now also starts a `webhooks` worker and runs `webhooks:work`
   (retries) every minute and `webhooks:prune` (30-day log) nightly.
4. `php artisan optimize:clear`

Optional `.env` settings (defaults): `WEBHOOKS_ENABLED=true`,
`WEBHOOKS_TIMEOUT=10`, `WEBHOOKS_DISABLE_AFTER=25`, `WEBHOOKS_KEEP_DAYS=30`,
`QUEUE_WEBHOOK_WORKERS=2`. Local development only:
`WEBHOOKS_ALLOW_HTTP=true`, `WEBHOOKS_ALLOW_PRIVATE_HOSTS=true`.

## Lanes

Sends go to one of four queues, chosen by event (`config/webhooks.php`, `App\Services\Webhooks\WebhookLanes`):
bulk (`webhooks-bulk`: anything with a bulk batch id) > live (`webhooks-live`: WhatsApp message events and
`lead.created`) > low (`webhooks-low`: follow-up and note events) > normal (`webhooks`). Live has workers of its
own and the normal workers take live jobs first, so a flood of follow-up or bulk events never delays a WhatsApp
event. `webhooks:lag` (every minute) logs how far behind each lane is. Set-up: DEPLOY-LIVE.md, "Webhook lanes".

## Known gaps

Changes made with one SQL query for many rows do not fire model events, so no
webhook is sent for them:

- `PipelineController` moves leads to a fallback stage when their stage is
  deleted (no `lead.stage_changed`).
- Bulk contact delete in `ContactController` and the MCP `DeleteTools` (no
  `*.deleted`).
