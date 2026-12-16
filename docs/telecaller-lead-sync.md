# Leads → Telecaller

A company's pipeline leads are sent to the Telecaller app, so the people who call see the same customers, stages and owners
as SetuCRM. SetuCRM is the source of truth for what it sends; what the callers do in Telecaller still comes back through the
Telecaller sync (`docs/telecaller-sync.md`). The receiving side, with the exact request and response, is section 12 of
Telecaller's `docs/setucrm-integration.md`. Follow-ups are pushed the same way (`docs/call-followups.md`).

## Turning it on

1. `.env`: `TELECALLER_API_URL`, `TELECALLER_API_TOKEN` and `TELECALLER_WEBHOOK_SECRET` (the same three values the follow-up push uses).
2. The company exists in Telecaller with **this company's SetuCRM admin email** (Telecaller → Companies → Edit).
3. **Integrations → Telecaller sync → Send pipeline leads to Telecaller**, tick it, Save.

Every lead then goes out within a minute (1,000 a minute). To send everything by hand, or one company, or to start over:

```
php artisan telecaller:sync-leads                 # what the one-minute run would do now
php artisan telecaller:sync-leads --admin=2 --full   # look at every lead of company 2 (only what changed is sent)
php artisan telecaller:sync-leads --resend        # forget what Telecaller accepted: every lead goes again, WITH its status
```

No new cron entry: the existing `telecaller:sync-followups` (every minute) sends leads first, then follow-ups, so Telecaller has the
lead with its owner before a follow-up for it arrives. `telecaller:sync-leads --full` also runs every night at 03:30 as a safety net.

## What is sent

One Telecaller lead per **phone number** (Telecaller keeps one lead per number; SetuCRM already refuses two leads with the same number
in a company). Leads of **Data Source** mirror pipelines are not sent; a lead with no phone with 6 or more digits is skipped until it has one.

| Telecaller shows | From SetuCRM |
|---|---|
| Name | the contact's name, else the lead's title |
| Phones | the contact's phones (the first is the lead's number; any of them finds the lead) |
| E-mail, company, city | the contact's first e-mail, first company, city |
| Source | the lead's source |
| Pipeline › Stage | the lead's pipeline and stage |
| Status | the stage, by the table below, **only when the stage changed** |
| Owner | the lead's owner, found in Telecaller by the **same phone number** (last 10 digits) |

**Owner not in Telecaller.** A lead whose owner has no phone saved in SetuCRM, or is not (yet) a Telecaller user with that phone, is
sent without an owner and sits in Telecaller's **shared pool** (every representative and manager of the company sees it). Telecaller keeps the
owner's phone on the lead, so the moment that person is added in Telecaller with the same phone, the pool leads waiting for them become theirs
(no new push needed). If the owner has **no phone in SetuCRM** there is nothing to match: add the phone to the user in SetuCRM; the leads are
re-sent by the nightly `--full` run (or run `telecaller:sync-leads --full` yourself), and then match as above.

## Stage → status

Telecaller has six fixed statuses; SetuCRM has any stages. The mapping is by stage **name** (case and spaces do not matter), so the same
stage in every pipeline of a company behaves the same. A company's own choices (Integrations → Telecaller sync, "Which Telecaller status
each stage shows as") win; then the defaults; then keywords ("closed lost" → Lost, "won" → Converted…); a stage nothing matches is
**Leave as it is**: it never changes the status Telecaller already shows.

| Stage | Status | Stage | Status |
|---|---|---|---|
| DATABASE | New | ORDER STARTED | Converted |
| CNR | New | REGULAR CUSTOMER | Converted |
| INITIAL CONTACT | Contacted | IRREGULAR CUSTOMER | Converted |
| DISCUSSION | Interested | PURCHASE LATER | Follow-up |
| SAMPLE REQUEST | Interested | NOT INTERESTED | Lost |
| PI GENERATED | Interested | EXTRA DATABASE | New |

The status is sent **only when the lead's stage changed** since Telecaller last heard of it (and for a lead Telecaller has never had).
So a status a representative chose in Telecaller — "Follow-up" on a lead that sits in CNR — is not put back by an edit of the lead's name
or owner in SetuCRM; it changes when the stage changes. The other direction is the Telecaller sync's existing "Lead status set in Telecaller"
rules (a status moves the lead to a stage, "only forward").

## How it works

- `telecaller_lead_sync`: one row per lead (`dirty | sent | failed | skipped`), with a hash of what Telecaller last accepted and the stage it last
  heard of. The same lead changing five times is sent once; a lead whose payload did not change since the last send is not sent again.
- Queued by: the observers (a lead; its contact, phones, e-mails or companies), the one-minute catch-up (leads Telecaller has never been sent,
  and leads changed since the last catch-up, which finds bulk updates and imports that fire no model event), and `--full` / `--resend`.
- A failed send is retried after 1, 2, 4 … minutes (6 hours at most). A lead Telecaller `skipped` (e.g. its number belongs to another lead
  there) is not retried until it changes. Counts and the last problem are on the settings page.
- Deleting a lead (also for good) tells Telecaller to remove it, but only if Telecaller ever had it. A restored lead is sent again.
- **No loop.** A change that arrives from Telecaller (a caller's status moves the lead's stage, a manager reassigns it) is a normal change here,
  so it queues one push back. That push is idempotent (same content, same hash: nothing sent; or one update that says what Telecaller already shows),
  and Telecaller writes what it receives from a push without sending any event, so nothing circles. `LeadPusher::muted()` is there if a future
  receiver path needs to change leads silently.

## Tests

`tests/Unit/TelecallerLeadSyncTest.php` (MySQL: `DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/TelecallerLeadSyncTest.php`)
and, on the Telecaller side, `tests/Feature/SetuCrmInboundLeadsTest.php`.
