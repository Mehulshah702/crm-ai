# SetuCRM <-> Setu-SMS sync contract (separate databases)

Setu-SMS has its **own** MySQL database (`setu-sms`). SetuCRM owns people, roles, leads, contacts, pipelines and SMS templates; Setu-SMS keeps a **read-only copy with the same table names, column names and ids** and never writes to SetuCRM's database. Both websites and the phones are served by Setu-SMS, so keeping Setu-SMS in step keeps them all in step.
The same contract file lives in both repos (`setu-sms/docs/CRM-SYNC.md`, `setuCRM/docs/setu-sms-sync.md`) and the sample answers in `tests/fixtures/crm_sync/*.json` are identical in both; each side's tests must read them.

## Signing (unchanged from today)

- **Setu-SMS -> SetuCRM** (`POST {SETU_SMS_URL}/api/setusms/v1/...`): headers `X-SetuSms-Timestamp` (unix s, +-5 min) and `X-SetuSms-Signature` = hex `hmac_sha256("setusms-event.{timestamp}.{raw body}", SECRET)`. Exactly the events door's scheme (`VerifySetuSmsSignature`: 503 `disabled` when the secret is empty, 401 `bad_signature`). SECRET = `SETU_SMS_SECRET` (CRM) = `SETUCRM_SHARED_SECRET` (site).
- **SetuCRM -> Setu-SMS** (`POST {SETUCRM_URL base of the site}/api/crm/v1/...`): the existing `X-SetuCRM-Timestamp` / `X-SetuCRM-Signature` scheme, `hmac_sha256("{timestamp}.{raw body}")`, middleware `crm.signed`.
- Every body is JSON; every answer is JSON. Every call names the company: `admin_id` = the company owner's user id.

## What is copied (the mirror tables, same names and ids as SetuCRM)

| Group | Table: columns copied | Scope | Carried by |
|---|---|---|---|
| directory | `users`: id, name, email, phone, is_super_admin, admin_id, created_by, created_at, updated_at (never password, helper_token, tokens) | the owner (id = admin_id) and users with admin_id = company | `directory` |
| directory | `roles`: id, admin_id, name, guard_name, created_at, updated_at | admin_id = company | `directory` |
| directory | `permissions`: id, name, guard_name, created_at, updated_at | all (global): upsert only, never deleted | `directory` |
| directory | `role_has_permissions`: permission_id, role_id | roles of the company | `directory` |
| directory | `model_has_roles`: role_id, model_type, model_id | users of the company | `directory` |
| directory | `model_has_permissions`: permission_id, model_type, model_id | users of the company | `directory` |
| directory | `pipelines`: id, name, is_master, datasource_pipeline_id, is_paused, created_by, created_at, updated_at, admin_id | admin_id = company | `directory` |
| directory | `pipleline_stages` (sic): id, pipeline_id, master_stage_id, datasource_stage_id, name, position, is_locked, created_at, updated_at | stages of the company's pipelines | `directory` |
| directory | `pipeline_responsibles`: id, pipeline_id, responsible_id, assigned_by, created_at, updated_at | pipelines of the company | `directory` |
| directory | `setu_lead_shares`: id, admin_id, lead_id, user_id, created_at, updated_at | admin_id = company | `directory` |
| directory | `setusms_templates`: id, admin_id, name, message, created_at, updated_at | admin_id = company. **Setu-SMS templates only** (made through MCP). MSG91's `sms_templates` are never copied, and the AI hint is not either | `directory` |
| directory | `setu_settings`: id, admin_id, key, value, updated_at, only the keys `shares.enabled` | admin_id = company | `directory` |
| big | `leads`: id, contact_id, source_id, title, assigned_to, pipeline_id, stage_id, status, value, priority, created_at, updated_at, admin_id, deleted_at (not last_activity_at) | admin_id = company, soft-deleted rows included with deleted_at | `rows`, `changes` |
| big | `contacts`: id, name, source_id, created_by, created_at, updated_at, address, city, taluka, district, state, country, zip_code, admin_id, deleted_at (never pan_no, adhaar_no) | admin_id = company | `rows`, `changes` |
| big | `contact_company_phones`: id, phone, contact_id, company_id, type, created_at, updated_at | contacts of the company | `rows`, `changes` |
| big | `contact_company_emails`: id, email, contact_id, company_id, type, created_at, updated_at | contacts of the company | `rows`, `changes` |

Rows are plain objects of exactly those columns (dates as `Y-m-d H:i:s` strings in the database's own timezone, exactly as stored; numbers as numbers; `value` as the decimal string `"1500.00"`; nulls as null).
Setu-SMS creates these tables itself (its own migrations); SetuCRM never sees them. `sms_*` tables are Setu-SMS's own and are not part of this.

## Setu-SMS -> SetuCRM calls (`/api/setusms/v1/...`)

1. **`companies`** body `{}` -> `{companies:[{id, name}]}`: owner accounts (admin_id null, not super admin) whose setting `setusms.sync` is not `0`. Setu-SMS syncs exactly these.
2. **`auth/check`** (also answers `404 no_company`, `403 company_off` when the company's Setu-SMS sync is switched off, and `429 throttled` with `retry_after` seconds) body `{login, password, ip?}` -> `200 {ok:true, user:{id, name, email, phone, is_super_admin, admin_id, company_id}}` | `401 {ok:false, code:"bad_credentials"}`. `login` = an email or a phone (any format; same candidate matching the site used: email exactly, or phone by its last 10 digits, up to 5 candidates, the first whose password matches). Password checked with SetuCRM's own hashing. Setu-SMS never sees a hash. Throttled per login.
3. **`directory`** body `{admin_id, hash?}` -> `{hash, unchanged:true}` when `hash` equals the current one, else `{hash, unchanged:false, tables:{users:[...], roles:[...], permissions:[...], role_has_permissions:[...], model_has_roles:[...], model_has_permissions:[...], pipelines:[...], pipleline_stages:[...], pipeline_responsibles:[...], setu_lead_shares:[...], setusms_templates:[...], setu_settings:[...]}}` (plus, only during the hand-over below, a last key `sms_templates` that old websites read). `hash` = sha1 of the canonical JSON of the tables (rows sorted by id / primary key, keys in the order above). The whole directory in one answer.
4. **`rows`** body `{admin_id, table, after_id, limit}` (`table` in leads, contacts, contact_company_phones, contact_company_emails; `limit` <= 2000, default 1000) -> `{table, rows:[...], next_after_id}` ordered by id; `next_after_id` null when there is no more. For the first load and for repairs.
5. **`changes`** body `{admin_id, cursor, limit}` (`cursor` = **`null` or absent = "from now"**, a number = "after this `seq`" where **`0` = from the very beginning of the log**: see below; `limit` <= 2000) -> `{changes:[{seq, table, id, op}], rows:{leads:[...], contacts:[...], contact_company_phones:[...], contact_company_emails:[...]}, next_cursor, has_more, reset}`.
   `op` is `upsert` or `delete`. `rows` holds the **current** row of every upserted id (so several changes to one row collapse, and the data is never older than the answer); an upsert whose row no longer exists comes back as `delete`. Entries are ordered by `seq`; applying a page twice changes nothing. `next_cursor` is the last `seq` returned; when `has_more` is false it is the log's current end (so a quiet company's cursor keeps moving and never ages out of the 7-day retention). "From now" never answers a cursor older than the oldest retained entry minus one (otherwise the next call would `reset` forever). `reset:true` (and no changes) = the cursor is older than the log's retention (7 days) or beyond the log's end: do a full load, starting again from `cursor:null`.
   Asking with `cursor:null` (or no cursor) does not replay history: it returns `{changes:[], next_cursor:<the log's current end for this company, 0 when the log is empty>, ...}`; the full load takes that value **before** it starts and then continues from it with a NUMBER (even 0), so nothing changed during the load is missed, including the first change ever recorded.
6. **`fingerprint`** body `{admin_id}` -> `{tables:{leads:{count, hash}, contacts:{...}, contact_company_phones:{...}, contact_company_emails:{...}}}`. `hash` = `SUM(CRC32(CONCAT_WS('|', IFNULL(c1,''), IFNULL(c2,''), ...)))` over the company's rows as an integer string, with these columns per table (both sides compute it with the same SQL):
   leads: id, contact_id, title, assigned_to, pipeline_id, stage_id, status, deleted_at · contacts: id, name, deleted_at · contact_company_phones: id, contact_id, phone · contact_company_emails: id, contact_id, email.
   (Phones and emails of the company = those whose contact has admin_id = company.) Used to find what the change log missed.
7. **`render`** body `{admin_id, template_id?, message?, lead_id?, phone?, name?}` -> `{text, empty:[placeholder names that came out empty]}`: SetuCRM's own template filling (`SetuSms::renderTemplate`), the single renderer. Give **either** `template_id` (a saved template) **or** `message` (free text with `##placeholders##`, e.g. a hand-written campaign message), filled in with exactly the same rules. `lead_id` supplies the customer's data; with no lead, `phone` and `name` (the chat's name) are used for `##contact_phone##` / `##contact_name##` and everything else comes out empty. `404 no_template | no_lead`, `422` when neither `template_id` nor `message` is given.
8. **`timeline`** body `{admin_id, key, lead_id, user_id, action, description, meta?, at?}` -> `{ok:true, duplicate:false|true}`: SetuCRM writes the `lead_histories` row (action e.g. `SMS Sent` / `SMS Received`, `meta` as JSON, `created_at` = `at` or now, `user_id` may be null) and raises the lead's `last_activity_at`, **once per `key`** (the same key again answers `duplicate:true` and changes nothing; keys are kept in a table). Setu-SMS namespaces its keys with the random name of its own database: `{instance}:sms-out:{id}`, so a recreated Setu-SMS database (whose SMS numbers start again) can never collide with keys SetuCRM already holds. `404 no_lead` is final (the lead is gone).

## SetuCRM -> Setu-SMS call (`/api/crm/v1/changed`)

`POST {site}/api/crm/v1/changed` body `{admin_id, scopes:["directory"|"big"]}` -> `202 {ok:true}`. A hint that something changed: Setu-SMS syncs that company at once (after answering). Best effort: SetuCRM coalesces (at most one per company per 2 seconds), never waits more than 3 seconds, ignores failures. Nothing in the body is trusted as data; Setu-SMS always re-reads from the calls above.

## SetuCRM -> Setu-SMS calls from MCP (`/api/crm/v1/number/send`, `/api/crm/v1/campaign/*`)

Signed like every call from SetuCRM (same headers, same secret). Every body carries `admin_id` (the company) and `user_id` (the person acting: SetuCRM's MCP sends the company admin, or for `number/send` the employee whose phone sends). Setu-SMS checks that the person belongs to the company and that their role allows it.

- `number/send` `{admin_id, user_id, phone, text, ref, name?, template_id?, confirm_opted_out?}` -> `201 {queued, duplicate, message_id, thread_id, number, status, warning}` (`200` when `ref` was already sent). The SMS leaves from `user_id`'s own signed-in phone as a person's SMS (the daily cap, gap and quiet hours that bind automatic SMS do not apply; STOP does). Refusals: `403 wrong_company | no_permission`, `422 bad_number | no_phone | ...`, `409 opted_out_confirm` (until `confirm_opted_out`), **`409 is_lead {lead_id}`**: a number saved on a lead is texted through the lead (`lead/send`), never here. `template_id` is remembered only when it is one of the company's Setu-SMS templates.
- `campaign/preview` `{filters?, exclude_lead_ids?}` -> `{count, too_many, sample[]}`. `filters`: `pipeline_id`, `stage_ids[]`, `assigned_to`, `status` (open|won|lost). `exclude_lead_ids`: leads to leave out (SetuCRM sends the leads whose AI switch is off). The person's role needs "Setu-SMS: open" and "send SMS campaigns".
- `campaign/start` `{name, message, template_id?, filters?, exclude_lead_ids?}` -> `201 {campaign, audience}`; `422` when no lead matches or more than 5000 do. Nothing is queued by the call: the SMS are queued in steps by `sms:campaigns` (every minute), each from the lead's own employee's phone.
- `campaign/list` `{limit?}` (<= 50) -> `{campaigns:[{id, name, status, message, template_id, total, skipped, note, filters, created_by, created_at, finished_at, progress:{queued, sent, delivered, failed, replied, total, skipped}}]}`; `campaign/show` `{campaign_id}` -> `{campaign, progress}`; `campaign/cancel` `{campaign_id}` -> `{stopped, campaign}` (waiting SMS are cancelled, sent ones stay). `404 no_campaign` for a campaign of another company.

## Setu-SMS templates are their own thing (and the hand-over)

Setu-SMS templates live ONLY in SetuCRM's `setusms_templates`, written only by MCP tools (`create/update/delete_setusms_template`). Setu-SMS copies exactly that table (read-only) and fills nothing itself: it asks `render` (SetuCRM is the one renderer). MSG91's `sms_templates` and everything around them (providers, Bulk SMS, stage-rule SMS steps) are a different system that Setu-SMS never sees: no copy, no change nudge, and `render` answers `404 no_template` for an MSG91 template id.

**Hand-over** (the old website copied a key `sms_templates` and empties its list when the key is missing): until the new website is live, the directory answer also carries a last key `sms_templates` = the Setu-SMS templates in the OLD shape (provider "Setu-SMS (employee phones)", `template_id` null), never an MSG91 one. The new website ignores that key. Switch it off with `SETU_SMS_LEGACY_TEMPLATE_KEY=false` (or delete `Directory::legacy` and `Tables::LEGACY`) once the new website runs; the directory hash changes once and every website re-reads the directory.

## How Setu-SMS keeps current (the loop)

Per company, state in `crm_sync_state` (cursor, directory hash, last_ok_at, last_error):
- **First load / `sms:sync --full`:** read `changes` with `cursor:null` for the starting cursor, copy the directory, page `rows` for leads, contacts, phones, emails (resumable), store the cursor.
- **Every minute (`sms:sync`, scheduler) and on every nudge:** `directory` with the stored hash (apply when it changed), then `changes` from the stored cursor until `has_more` is false (apply, store the cursor; `reset` = full load).
- **Every 5 minutes:** `fingerprint`; any table that differs from the same fingerprint computed on the mirror is repaired by a full paged copy of that table (upsert everything, delete the company's local rows that SetuCRM did not send). This catches writes that never produced a change entry.
- **Deletes** arrive as `op:delete` or disappear from the directory snapshot (replace by company inside one transaction; `permissions` is upsert-only).
- **Write-backs** (`timeline`) go through the `crm_outbox` table: ordered, idempotent by `key`, retried with growing delays, kept while SetuCRM is down; `404` is final.
- **SetuCRM down:** nothing breaks; sync errors are recorded in `crm_sync_state`, sending/receiving continues on the last copy, the outbox waits. `sms:doctor` and SetuCRM's "Setu-SMS link" card show the lag.
- Setu-SMS asks live (never copied) only for: the password check at sign-in and template text.

## Assumptions both sides share

- The Spatie `model_type` is `App\Models\User` in SetuCRM and in Setu-SMS (copied as sent).
- Dates and times are `Y-m-d H:i:s` strings exactly as stored; both databases are MySQL.

## Events from Setu-SMS carry `instance`

The signed events `sms.inbound`, `sms.failed` and `sms.read` (`/api/setusms/events`, see Setu-SMS's API.md) include `instance`: the random name of the Setu-SMS database. SetuCRM keys the texts and failures it has seen by (company, instance, message number); an event without `instance` (an older Setu-SMS) keeps the old key.

## Known limits

- The change log's `seq` is an auto-increment id: two transactions can commit out of order, so an entry can appear after a later one was already read. This is rare, and the 5-minute fingerprint audit repairs it.
- SetuCRM's recorders cover its model events and the writes it already wraps in `Raw::update` / `Raw::created`; a write nobody wrapped is not logged and is found by the audit. Role or permission changes by raw SQL are not nudged and are found by the per-minute directory hash.
- `SETU_SMS_NUDGE=false` in SetuCRM's `.env` switches the push off (pull only, within a minute).
