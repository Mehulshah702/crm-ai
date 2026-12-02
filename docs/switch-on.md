# Switching the bulk gate on

Branch `feature/bulk-gate-webhooks-v2`. After deploying, **nothing changes** until you turn switches on. Every new feature needs its global switch in `.env` **and**, for most of them, the company's own switch on Super admin → **Delivery health** → the company. Rate limiting is global only, with a per-company limit.

## 1. Deploy

1. Merge and deploy as usual.
2. Run `php artisan migrate`. These 10 migrations each add a new table, or new nullable/defaulted columns to an existing table. Each has a working rollback.

| Migration | Adds |
|---|---|
| `2026_11_28_100000_create_change_events_table` | `change_events` (the change log) |
| `2026_11_28_100100_add_v2_columns_to_webhook_endpoints` | `api_version` (default 1 = v1) and the v2 settings |
| `2026_11_28_100200_add_origin_to_webhook_deliveries` | `origin`, `bulk_batch_id` (only used to pick a queue) |
| `2026_11_28_100300_create_webhook_v2_items_table` | v2 outbox |
| `2026_11_28_100400_create_webhook_v2_sends_table` | v2 requests |
| `2026_11_28_100500_create_webhook_v2_bulk_batches_table` | Bulk batches awaiting `bulk.completed` |
| `2026_11_28_100600_create_bulk_jobs_table` | Bulk lane jobs |
| `2026_11_28_100700_create_bulk_job_items_table` | Bulk lane items |
| `2026_11_28_100800_add_bulk_batch_id_to_contact_import_batches` | `bulk_batch_id` |
| `2026_11_28_100900_create_rate_limit_tables` | `rate_limit_buckets`, `rate_limit_hits` |

   Adding columns to `webhook_deliveries` and `webhook_endpoints` is an online change on MariaDB 10.3+ / MySQL 8.

3. Run `php artisan config:clear` (or `optimize:clear`).
4. Check that the scheduler runs every minute (`schedule:run`, see DEPLOY-LIVE.md). Every new worker and command is started by it, and only when its switch is on.

## 2. What is behind which switch

### Global (`.env`)

| Switch | Default | Turns on |
|---|---|---|
| `CHANGE_LOG_ENABLED` | false | Writing the change log (for companies with **Change log** on) |
| `WEBHOOKS_V2_ENABLED` | false | Webhooks v2; `webhooks:v2-pump` every minute; `QUEUE_WEBHOOK_V2_WORKERS` (2) workers on `webhooks-v2` |
| `BULK_LANE_ENABLED` | false | Bulk lane; `bulk:work` × `BULK_LANE_WORKERS` (1) every minute |
| `WEBHOOKS_BULK_QUEUE` | `webhooks-bulk` | v1 webhooks made by bulk work go to this queue, with `QUEUE_WEBHOOK_BULK_WORKERS` (1) workers. Bodies are unchanged. Set empty to keep them on the normal queue. See DEPLOY-LIVE.md, "Webhook lanes". |
| `RATE_LIMIT_MODE` | off | `observe`: headers and counting only; `enforce`: 429 |
| `RATE_LIMIT_STORE` | database | `redis` if production has Redis |
| `OPS_ALERTS_ENABLED` | false | `ops:delivery-health` every 5 min, alert emails |
| `OPS_ALERT_EMAILS` | empty | Alert recipients (empty = every super admin) |

Not behind any switch (always on after deploy):

- the `get_leads_batch` MCP tool (read only);
- the Delivery health page;
- the daily `changes:purge` at 02:40 (it only deletes rows older than 30 days in the new tables);
- tagging bulk work with origin and batch id. This only matters once the change log or the bulk queue is on.

### Per company (Super admin → Delivery health → the company)

| Switch | Needs global | Turns on for this company |
|---|---|---|
| Change log `change_log.enabled` | `CHANGE_LOG_ENABLED` | `sync_changes` / `GET /api/v2/changes`; needed by webhooks v2 |
| Webhooks v2 `webhooks_v2.enabled` | `WEBHOOKS_V2_ENABLED` (+ change log) | The "Webhooks v2" section on its webhook form |
| `bulk_lane.api` | `BULK_LANE_ENABLED` | `bulk_submit` / `bulk_status` / `bulk_result` / `bulk_cancel`, `/api/v2/bulk` |
| `bulk_lane.bulk_messages` | `BULK_LANE_ENABLED` | Campaigns run in the lane |
| `bulk_lane.bulk_moves` | `BULK_LANE_ENABLED` | Board bulk actions over 200 leads run in the lane |
| `bulk_lane.telecaller` | `BULK_LANE_ENABLED` | Telecaller catch-up runs in the lane |

| Number | Default | |
|---|---|---|
| API / MCP calls a minute (`rate_limit.live_per_min`) | `RATE_LIMIT_LIVE_PER_MIN` (120) | This company's limit |
| Bulk lane items a minute (`bulk_lane.max_items_per_min`) | `BULK_LANE_COMPANY_MAX_ITEMS_PER_MIN` (600) | This company's lane cap |

### Per webhook (Admin → Webhooks → edit)

Format v1/v2, delivery (single/batch), batch interval and size, imports/syncs (`per_record`/`summary`), signature header, v2 events. See [webhooks-v2.md](webhooks-v2.md).

### Other settings with defaults

| Setting | Default |
|---|---|
| `CHANGE_LOG_RETENTION_DAYS` | 30 |
| `CHANGE_LOG_SETTLE_SECONDS` | 2 |
| `CHANGE_LOG_CACHE_STORE` | default cache. **Use a shared store (redis/database) with more than one app server.** |
| `CHANGE_LOG_OPEN_WRITE_STALE_SECONDS` | 300 |
| `WEBHOOKS_V2_ENDPOINT_INFLIGHT` | 2 |
| `WEBHOOKS_V2_BULK_IDLE_SECONDS` | 60 |
| `WEBHOOKS_V2_RESULT_FILE_TTL_DAYS` | 7 |
| `TELECALLER_CATCHUP_AFTER_MINUTES` | 15 |
| `TELECALLER_BATCH_IDLE_SECONDS` | 120 |
| `BULK_LANE_MAX_ITEMS_PER_MIN` | 3000 |
| `BULK_LANE_MAX_ITEMS_PER_JOB` | 10000 |
| `BULK_LANE_MAX_OPEN_JOBS` | 20 |
| `BULK_LANE_BOARD_THRESHOLD` | 200 |
| `BULK_LANE_MAX_WEBHOOK_BACKLOG` | 2000 |
| `BULK_LANE_MAX_P95_CHUNK_MS` | 20000 |
| `BULK_LANE_MAX_DB_THREADS_RUNNING` | 25 |
| `BULK_LANE_PAUSE_SECONDS` | 2 |
| `BULK_LANE_RESULT_TTL_HOURS` | 72 |
| `RATE_LIMIT_LIVE_PER_MIN` | 120 |
| `RATE_LIMIT_BULK_PER_MIN` | 30 |
| `OPS_ALERT_DELAY_SECONDS` | 300 |
| `OPS_ALERT_FAILURES_PER_HOUR` | 50 |
| `OPS_ALERT_COOLDOWN_MINUTES` | 60 |

## 3. Suggested order for the first account (the one Spark uses)

1. **Stop the jam for everyone, with no change for any receiver.**
   - Set `WEBHOOKS_BULK_QUEUE=webhooks-bulk` and `OPS_ALERTS_ENABLED=true`.
   - Watch Delivery health for a day.
2. **See traffic before limiting it.**
   - Set `RATE_LIMIT_MODE=observe`.
   - After a week, check the "Rate-limit hits today" column. If Spark would have been refused, raise its "API / MCP calls a minute" on its page before going further.
3. **Change log for Spark's account.**
   - Set `CHANGE_LOG_ENABLED=true`, then on Spark's account page tick **Change log**.
   - Spark can now use `sync_changes` instead of polling `list_leads`, and `get_leads_batch` instead of many `get_lead` calls.
4. **Webhooks v2 for Spark's webhook.**
   - Set `WEBHOOKS_V2_ENABLED=true` and tick **Webhooks v2** on the account page.
   - Better: add a **second** webhook for Spark on v2 (batch, summary, signature v2) and run it next to the v1 one until Spark's receiver handles it. Then switch the v1 one off.
5. **Bulk lane.**
   - Set `BULK_LANE_ENABLED=true`.
   - Tick `bulk_lane.api` for Spark's account.
   - Then, one at a time and watching Delivery health: `bulk_lane.telecaller`, `bulk_lane.bulk_moves`, `bulk_lane.bulk_messages`.
6. **Enforce limits.** When step 2's numbers look right, set `RATE_LIMIT_MODE=enforce`.

## 4. Rolling back

- **Per company:** untick its switches. The next request or job behaves exactly as before.
- **Globally:** set the switch in `.env` back to false (or empty) and run `config:clear`.
- **Webhooks:** a webhook set back to "Classic (v1)" gets v1 delivery again at once.
- **In-flight work** (v2 sends, bulk jobs) simply stops being picked up when its global switch is off. It is kept in its tables and continues if the switch is turned on again.
- **Schema:** `php artisan migrate:rollback --step=10` removes every table and column of the bulk gate. Only do this after the switches are off.

## 5. Not part of this work

- `GET /api/v1/leads` is **public**. It returns every company's leads, including PAN and Aadhaar. It was found during the review (docs/PLAN-bulk-gate.md §0) and has not been changed here. It needs its own fix.
- There is no lead merge feature; `lead.merged` is reserved.
