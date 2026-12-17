# Website WhatsApp: a connected website sends a message through WhatsApp Lite

A connected website (first user: Shri Hari Tiffin) decides **what to say and to whom**, and posts it to SetuCRM.
SetuCRM sends it from the company's linked WhatsApp Lite number by running the same `walite_send_message` MCP tool an
AI connector uses, as the company's admin. The message therefore lands in the number's chat, shows on the lead's
timeline and follows every rule a message typed in the Inbox follows. Nothing about sending is re-implemented.

It uses the website's existing integration (Settings → Website integrations): **same token and secret as the event
webhook**, so there is nothing new to hand out and nothing to add to `.env`.

```
website (customer delivered)
  └─ POST /api/v1/website-events/{token}/whatsapp ──► WebsiteWhatsappController
                                                         ├─ log row  (website_event_logs, event "whatsapp.send")
                                                         └─ WebsiteEventPump ─► WebsiteWhatsappDelivery
                                                                                  └─ McpToolRegistry::call('walite_send_message')
                                                                                       └─ WA gateway ─► customer's WhatsApp
```

## The request

`POST {SetuCRM}/api/v1/website-events/{token}/whatsapp` with header `X-Webhook-Secret: <integration secret>`

```json
{
  "event": "order.delivered",
  "event_id": "delivery:12:2026-12-16",
  "customer_id": "12",
  "phone": "+1 647 555 1234",
  "name": "Asha",
  "text": "Hi Asha, your tiffin for Wed, Dec 16 has been delivered.",
  "account_id": 5,
  "timeline": "Order delivered Wed, Dec 16 at 1:42 PM — Veg Lunch ×1 — total $12.50 — delivered by Ravi",
  "data": { "order_id": "DLV-2026-12-16-12", "total": 12.5 }
}
```

| Field | Notes |
|---|---|
| `event` | required. What happened, for the Activity log. Letters, digits, `.`, `_`, `-`. |
| `event_id` | required. Stable for one real-world occurrence. **This is what makes a retry safe.** |
| `customer_id` | optional. The website's own id; part of the duplicate check and the per-customer lock. |
| `phone` | required, with country code. Spaces, `+` and dashes are ignored. |
| `text` | required, up to 4096 characters. Sent exactly as written. |
| `account_id` | optional. The WhatsApp Lite number id. Omit when the company has exactly one connected number. |
| `timeline` | optional, up to 1000 characters. One plain line about what the message was for. Written on the customer's lead **after** the message is sent (see below). Omit it and nothing extra is written. |
| `data` | optional object. The same facts as fields. Kept in the log and in the timeline entry's details (the phone and name are left out of the latter). |

Text only for now (no attachments).

`GET {SetuCRM}/api/v1/website-events/{token}/whatsapp` (same header) writes nothing and answers with the company's numbers
`[{id, name, phone, status, ready}]`: use it to check the wiring and to find the `account_id`.

## The answer: given after the send

Unlike an event (accepted now, handled later), this endpoint answers **after** trying, so the website's retry logic reads the truth.

| HTTP | `error` | Meaning | Website should |
|---|---|---|---|
| 200 `status: sent` | | Sent. `message_id` is the CRM's message id, `lead_id` the linked lead when there is one. | mark done |
| 200 `status: duplicate` | | This `event_id` was already sent. Nothing was sent again. | mark done |
| 422 | `invalid` / `not_sent` | Can never work as asked (no phone, no text, number not in this account, several connected numbers and no `account_id`, site switched off, request out of date). | fail, show `message` |
| 503 + `Retry-After` | `try_again` / `in_progress` | Cannot go **yet**: number offline, logged out, gateway down. | retry later, **same `event_id`** |
| 401 / 404 / 403 | `bad_secret` / `unknown_token` / `integration_disabled` | Wiring. | fail, fix the setting |

## Guarantees

- **Never twice.** The sent message id is written to the log row before anything else can fail, and a repeat of a sent
  `event_id` answers `duplicate`. The send runs **outside** the database transaction the lead-moving code uses, so a
  later rollback can never turn into a resend.
- **Never late.** A request still unsent 2 hours after it was made is turned down as out of date: "your tiffin was
  delivered today" must not arrive tomorrow because a phone was off. (`WebsiteWhatsappDelivery::EXPIRES_AFTER_MINUTES`.)
- **One customer at a time.** Requests for the same phone are serialised by the same lock website events use.
- **AI switch.** A customer whose lead has the AI switch OFF still receives it: the tool is called with
  `human_confirmed`, because the text is the business's own wording (the website's settings or an approved campaign), not
  something an AI composed. The lead's timeline records that ("AI is off: a message action went through MCP; the agent
  stated a person supplied the text").
- **Tenant.** Always taken from the integration row, never from the payload. A number belonging to another company is refused.

## What you see

**On the lead's Timeline.** The chat already shows the words the customer read ("Sent from "Kitchen phone"…"). When the
request carries a `timeline` line, a second entry is filed right after it, as a **Website** entry like the others a
connected site reports:

> Website: Order delivered Wed, Dec 16 at 1:42 PM — Veg Lunch ×1 — total $12.50 — delivered by Ravi — WhatsApp sent from "Kitchen phone"

- Written once per request, only after the message is out. A repeat of a sent `event_id` (`duplicate`) writes nothing, and a
  sweep that finds a sent message whose line is missing writes it once.
- It goes on the lead the chat is linked to; if the chat is not linked, on the lead found by the customer's phone. A customer
  who is not a lead has no timeline: the message still goes out and nothing is written.
- It can never disturb the send: a problem writing it is logged and dropped, and never fails or repeats the message.
- The entry's details (`meta`) hold the website's event name, the `data` object, the message id and the number.

Every request is a row in the integration's **Activity** (`event` = `whatsapp.send`; `payload.about` holds the website's own
event name). Statuses: `processed` (sent), `ignored` (turned down on purpose, with the reason), `queued` (waiting to be
retried), `failed`.

## Side effects worth knowing

- Sending through the tool as the company admin makes a **Salesbot on that chat step aside**, exactly as when a person
  writes in the Inbox (`Engine::onHumanReply`).
- A new number gets a lead only if "outgoing" is switched on in WhatsApp Lite → lead settings (existing behaviour of the tool).
- WhatsApp Lite is an ordinary phone linked by QR, not the WhatsApp Business API. WhatsApp can restrict a number that
  sends unwanted or bursty messages: the website should pace its sends and only message people who expect it.

## Setup

1. The company needs a WhatsApp Lite number linked and **connected**.
2. The website's integration (token + secret) already exists. The website posts to the URL above.
3. Nothing in `.env`: the gateway settings the WhatsApp Lite connector already needs (`WALITE_GATEWAY_URL`,
   `WALITE_GATEWAY_KEY`) are all that is involved, and they are already set wherever WhatsApp Lite works.

Code: `app/Http/Controllers/Api/WebsiteWhatsappController.php`, `app/Services/WebsiteWhatsappDelivery.php`, the branch at the
top of `WebsiteEventProcessor::process()`, routes in `routes/api.php`. Tests: `tests/Feature/WebsiteWhatsappWebhookTest.php`
(needs MySQL: `DB_CONNECTION=mysql DB_DATABASE=setucrm_test`; it refuses to run on any database without "test" in its name).
