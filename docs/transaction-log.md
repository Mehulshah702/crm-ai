# Transaction log

Super admin → **Transaction logs** (`/superadmin/transaction-logs`). One row for every request that comes into SetuCRM, every call SetuCRM makes out, every email sent and every failed queue job, tied together by a **trace id** so one transaction can be read from start to finish. Only super admins can open it.

## Switching it on

It is **off by default**. Add to `.env`, then run `php artisan config:clear` (and `config:cache` on a server that caches config):

```
TXLOG_ENABLED=true
```

Run `php artisan migrate` first: it adds `transaction_logs` and `transaction_log_bodies`. With the switch off nothing is recorded and the page says so.

This release also adds routes and a sidebar link. On a server that caches routes, run `php artisan route:clear && php artisan route:cache` (as the web user) after pulling, or every super-admin page fails with `Route [superadmin.transaction-logs.index] not defined`.

Switching it off again is the same line with `false`. The tables and old rows stay until the hourly purge removes them (24 hours after they were written).

## What is logged

| What | How | Detail kept |
|---|---|---|
| Incoming API / webhook / MCP calls (`api/*`, `walite/webhook`, `social/webhook/*`, Google sign-in callbacks) | middleware, every method | headers, query, body, response (cut at 16 KB; MCP at 4 KB in / 2 KB out) |
| Things people do in the app (saves: POST / PUT / PATCH / DELETE) | same middleware | who, route, status, request body (4 KB); response only if JSON |
| Page views in the app (GET) | **not logged** unless `TXLOG_UI_GETS=true` | |
| Calls SetuCRM makes out (WhatsApp, SMS, AI, Meta, Gmail, customers' webhooks v1 and v2 ...) | one hook on Laravel's `Http` client | headers, query, body, response, time, error |
| Emails sent | mail event | recipients, subject, attachment count. **Never the body.** |
| Queue jobs | queue events | failed ones by default (`TXLOG_JOBS=all` for every job). The calls a job makes are always logged. |
| Records touched (leads, contacts, notes, follow-ups created / changed / deleted) | model observers | model, id, action, names of changed fields (no values) |

Never logged: the transaction-log pages themselves, `up`, assets.

### The trace id
Every logged response carries `X-Setu-Trace-Id`. A job queued by a request keeps that trace id **and the person and company behind it**, so a WhatsApp campaign sent from a queue worker still shows under the employee who started it. Search by trace id on the list page, or open any row: the bottom of the detail page lists everything in the same trace in time order.

### What each row shows
Time and duration · direction (in / out / job) · integration (Telecaller, MSG91, Meta, MCP ...) · company · who did it (a person, an outside system, or SetuCRM itself) · method, host, path, route · status and result · request / response size · IP and user agent · attempt number · whether a webhook's signature was valid · bulk-gate origin and batch · a one-line summary · the error · the related record (e.g. `telecaller_events #55`).

## Filters on the list page

Time (15 m … 90 d, or custom) · **company** · **employee / user** (the list narrows to the chosen company) · done by (person / outside system / SetuCRM) · direction · type · integration · result (succeeded / any problem / 4xx / 5xx / failed) · status (`4xx` or `404`) · method · IP · trace id · slow only (≥ N ms) · entry points only · free-text search (URL, summary, person, error) · **rows per page** (25 / 50 / 100 / 200 / 500, default 50; it is kept when you page through and when you click a filter link). A summary strip and a top-8 breakdown by integration, company and employee follow the filters. **Export CSV** gives the same filtered rows (up to 10,000).

"No company" lists requests SetuCRM could not tie to a company: unknown senders, bad tokens, bad signatures.

## What is hidden
Passwords, tokens, API keys, secrets, OTPs, PAN / Aadhaar fields, signatures, `Authorization`, cookies and CSRF tokens are masked before anything is stored (`App\TransactionLog\Redactor`). Secrets inside a URL path (`/webhooks/receive/{secret}`) and sensitive query parameters (`?access_token=`, `?key=`) are masked. Customer data (names, phone numbers, lead fields) **is** kept, because reading it is the point; that is why the page is super-admin only.

## Keeping it small
`php artisan txlog:purge` runs **every hour** and deletes everything older than **24 hours** (`TXLOG_RETENTION_HOURS`, default 24) from both tables, `transaction_logs` and `transaction_log_bodies`: the row and its headers / bodies, failed calls included. It then counts again and, if anything old is still there, the run fails and a warning goes to `laravel.log`. Every run writes one line there (`[TransactionLog] hourly purge check ok ...` with the counts removed), so `grep "hourly purge" storage/logs/laravel*.log` shows each hourly check. It needs the normal Laravel scheduler cron (`* * * * * php artisan schedule:run`). To run it by hand: `php artisan txlog:purge` (or `--hours=6`).

## Logging can never hurt what it logs
Rows are written after the response has gone out, never inside a database transaction (a rollback would delete them), and every failure is swallowed (one warning a minute in `laravel.log`). If the tables are missing it backs off for a minute.

## For developers
Handlers can enrich the row with one-liners that do nothing when logging is off:

```php
TxLog::company($adminId);                  // the company this belongs to
TxLog::summary('Telecaller call.created'); // the line shown in the list
TxLog::signature($ok);                     // webhook signature check result
TxLog::ref('telecaller_events', $id);      // the row in another table with more detail
```

An outgoing call can describe itself: `Http::withOptions(['setu_log' => ['integration' => 'customer-webhook', 'company_id' => 7, 'ref_type' => 'webhook_deliveries', 'ref_id' => 5, 'attempt' => 2, 'summary' => '…']])`. Use `['skip' => true]` to leave one call out.

New integrations: add the path (incoming) or host (outgoing) to `config/transactionlog.php` (`inbound`, `hosts`, `labels`).

## Known gaps
- Google Sheets / Drive calls use raw Guzzle and are not captured yet.
- Meta (Facebook / Instagram) webhooks are logged but not yet tied to a company.
- Artisan commands and the scheduler are not logged as transactions of their own, only the calls they make (each as its own trace).
- A repeated read-only MCP poll is one row per call (no hourly roll-up yet). Only 24 hours are kept, so the tables stay small; lower `TXLOG_RETENTION_HOURS` if MCP volume is very large.
- "Records touched" are the changes attempted; one inside a transaction that later rolled back is still listed.
