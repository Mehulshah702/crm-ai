# Auto call follow-ups

SetuCRM books **call follow-ups** by itself when something happens to a lead, gives each one to the right
representative, and shows it in the Telecaller app and dashboard. Code: `app/CallFollowups`.
Settings: sidebar → Call follow-ups → **Auto call follow-ups** (permission `followup.rules.manage`; the company
owner always has it, the Admin and Manager roles get it by migration).

## Rules

A rule says *when* (the trigger), *which leads* (pipeline, stage, source, priority) and *how soon* (delay). A new
rule is **off**. **Dry run** only writes to the log ("What the rules decided") so you can see who it would have
called and when; **Go live** books real follow-ups for leads created from that moment on.

| Trigger | Fires | Default |
|---|---|---|
| `lead_created` | every minute by `followups:plan`, for leads created after the rule went live | call 5 min later |
| `lead_assigned` | when a lead's owner changes (Lead observer) | call 15 min later |
| `stage_entered` | after a lead's stage changes (`LeadStageChanged`, after the old ladder is cancelled) | call N min/h/d later |
| `call_not_answered` | when an outgoing call is filed as `call_missed` (`LeadHistory` hook) | retry after 2 h, 3 calls in total |
| `lead_idle` | daily 10:20 `followups:plan --idle`, for leads with no activity for N days | |

Each decision is made **once** per (rule, lead, key): a row in `call_followup_plan_log` claims it (unique key), so
two overlapping runs cannot both book a call. Guards: the lead must be open; the lead's pipeline must not be paused;
a lead that already has an open call follow-up is skipped (logged); at most `daily_cap` automatic follow-ups per
lead per day; `per_run_cap` leads per minute so a 500-lead import is worked through gradually; business hours and
days off move a time to the next opening (`BusinessHours`).

`lead_created` is only ever found by the sweep, so leads from code that never fires a model event (WhatsApp Lite,
Social, Setu Pro calls, SetuGroups) are covered too.

### "Not answered" retries

`Planner::callNotAnswered`: the open automatic follow-up is closed through `App\Services\FollowupCompletion` with the
outcome **No answer** (status `rescheduled`, a report row) and a new one is booked (`source = rule_retry`,
`attempt_no + 1`, same person). After `max_attempts` calls the last one is completed and nothing more is booked.
A retry survives a stage change, because a Telecaller "not answered" stage rule would otherwise cancel it at once.
`FollowupCompletion` is the one place a follow-up ends with an outcome: the Complete button, the MCP report tool
and the planner all use it.

## Who gets it (`Assigner`)

First step that finds an eligible person wins. *Eligible* = in the company, not marked away, under `rep_cap` open
follow-ups (due today or overdue).

1. a manager's **pin** on the customer (wins even over the cap);
2. the lead's **owner**;
3. **history** with the customer: connected calls (`call_answered` ×3), follow-up reports (×1), earlier leads of
   the same contact (×2); the most, then the latest;
4. a **new customer**: the best score among the people responsible for the lead's pipeline, else people who have
   worked this stage, else everyone. Score = weights × (performance: answered/missed calls and won/lost leads in the
   pipeline over 90 days, each pulled towards the group's rate so a few calls do not top the list; workload: open
   follow-ups against the cap; availability: any SetuCRM activity in the last day; fairness: time since their last
   automatic assignment).

The answer always has a plain reason ("Spoke with this customer 3 times, last on 12 Nov." / "New customer. Best fit
in Sales: Asha, score 82/100 (64% of calls answered, 3 open today)."), stored in `followups.assign_reason`. A lead with
no owner gets the person as its owner (setting `move_lead`), unless it sits in an employee's pipeline they are not
responsible for. When a lead's owner changes, its open follow-ups assigned by `auto`/`owner` follow; one a manager
chose stays.

`followups` columns added: `source` (null = stage ladder; `rule`, `rule_retry`, `telecaller`), `rule_id`,
`attempt_no`, `assigned_to`, `assigned_by` (`auto`, `owner`, `manager`), `assign_reason`. `Followup::stageLadder()` is
the scope template and stage removal use, so they never delete manual, rule or Telecaller follow-ups.

## Telecaller

Switch on **Show call follow-ups in the Telecaller app and dashboard** (needs `TELECALLER_API_URL`,
`TELECALLER_API_TOKEN` and `TELECALLER_WEBHOOK_SECRET` in `.env`; the company's *SetuCRM admin email* must be set in
Telecaller). Every open call follow-up due within 7 days is sent, and later changes: `telecaller:sync-followups`
runs every minute. `FollowupPushObserver` queues a follow-up the moment it changes; the command also compares a
fingerprint of what Telecaller last got with the database, because the nightly job, the stage-change cancel and
closed-lead completion change follow-ups with bulk updates that fire no model event. Follow-ups that came from
Telecaller (`source = telecaller`, or a row in `telecaller_links`) are never sent back.

`POST {TELECALLER_API_URL}/api/v1/crm/follow-ups`, bearer token plus
`X-Setu-Timestamp` and `X-Setu-Signature: sha256=` + HMAC-SHA256(`"{timestamp}.{raw body}"`, shared secret):

```json
{ "event_id": "uuid", "sent_at": "ISO8601", "company": { "setucrm_admin_email": "admin@example.com" },
  "follow_ups": [ { "id": 123, "updated_at": "ISO8601", "status": "pending|in_progress|completed|missed|rescheduled|cancelled",
    "channel": "call|whatsapp", "message": null, "link": null,
    "title": "Call Ravi Sharma", "description": null, "priority": "high", "due_at": "ISO8601", "attempt_no": 1,
    "kind": "rule|rule_retry|stage|manual", "rule_name": "New lead call", "assign_reason": "…", "assigned_by": "auto|owner|manager",
    "lead": { "id": 9, "title": "…", "contact_name": "Ravi Sharma", "phones": ["+919876543210"], "pipeline": "Sales", "stage": "New" },
    "assignee": { "id": 5, "name": "Mehul", "phone": "9925030650" } } ] }
```

The answer is `{ "success": true, "results": [ { "id": 123, "task_id": 77, "result": "created|updated|ignored|error", "error": null } ] }`.
A failed item (or request) is retried with a back-off: 1, 2, 4 … minutes, at most every 6 hours.
`telecaller_followup_sync` keeps one row per follow-up (status `dirty|sent|failed|skipped`).

**Changes made in Telecaller** (done, cancelled, reopened, a new time, a different representative) come back as the
usual `task.*` events. Telecaller marks them `source: "setucrm"` with `external_id` = the follow-up id, and
`Receiver::pushedFollowup` updates that follow-up (not a new one). The title, priority and reason are kept, the
newer side wins (`updated_at`), a name Telecaller does not know never clears the assignee, and the change is not
pushed straight back.

## Running it

* `php artisan followups:plan` (every minute) and `followups:plan --idle` (daily 10:20), `telecaller:sync-followups`
  (every minute) are in `app/Console/Kernel.php`. Run `schedule:work` locally.
* Tests: `tests/Feature/CallFollowupsTest.php`. The migrations do not run on sqlite, so use a MySQL database of its
  own (never the working one, `RefreshDatabase` wipes it):
  `DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/bin/phpunit --filter CallFollowupsTest`.
* Kill switch: pause a rule, or switch the Telecaller option off. Nothing is deleted either way.

## Call from my phone

Each card in the "Today's Call Follow-ups" panel has **Call from my phone**. It posts to
`call-followup-dial/{followup}` (any user who can see the lead), which sends Telecaller a signed
`POST /api/v1/crm/dial` with the signed-in user's phone (Telecaller finds their phone by it), the follow-up id and
the customer's number. Telecaller queues a dial request for that person's own phone and answers with the device and
whether it was seen lately; a second click within 30 seconds reuses the same request. The app picks the request up
on its next poll (30-60 s while its service is alive) and dials at once if it is open, otherwise it shows a "Call X
now" notification that dials on one tap. Real push (Firebase) would make it instant. The user's phone number must be
on their SetuCRM profile.

## WhatsApp follow-ups

The same rules, the same assignment and the same push, for a follow-up that asks a person to **send a WhatsApp message**
instead of placing a call. A rule has a **channel** (`call`, the default, or `whatsapp`); a WhatsApp rule also has a
**message** (up to 1000 characters). Everything on this page applies to both channels unless it says otherwise.

* **Triggers.** New lead, lead assigned, stage entered and no activity work for both channels. *Call not answered* is about a
  phone call, so it only exists for call rules (the form disables it, the planner ignores it for WhatsApp).
* **The message.** `{{name}}`, `{{business_name}}`, `{{phone}}`, `{{email}}` come from the lead, as everywhere in SetuCRM;
  `{{rep_name}}` (or `{{agent}}`) is the person the follow-up is for ("our team" when nobody is). A rule with no message uses
  *"Hello {{name}}, thank you for your interest. This is {{rep_name}}. How can I help you?"*. The finished text is stored as the
  follow-up's `description`, so the person (and a manager reading the card) sees exactly what will be sent. **Preview** on a
  rule shows the message for the latest matching leads.
* **Guards are per channel.** A lead can wait for one call *and* one WhatsApp message at the same time; an open WhatsApp
  follow-up only blocks another WhatsApp one; the daily limit counts each channel on its own. A lead that somebody already
  messaged on WhatsApp in the last 7 days (an outbound `whatsapp_messages` row) does not get a first WhatsApp (the counterpart of
  "a call with this customer already connected").
* **Who gets it.** The same `Assigner`. Open follow-ups of *either* channel count towards a person's cap and workload, so
  somebody buried in calls is not also given every message. When a lead's owner changes, its open follow-ups of both
  channels follow, unless a manager chose someone.
* **Telecaller.** `channel`, `message` and `link` are part of each pushed follow-up (see the payload above). `message` is set
  only for a WhatsApp follow-up that an **auto rule** booked. On a stage-ladder or hand-made WhatsApp follow-up the description
  is a note for the team, which must never be put into a customer's chat, so `message` is `null` and the phone opens the chat
  with a plain greeting. Follow-ups of both channels use the same fingerprint scheme; a call's fingerprint is unchanged, so
  turning WhatsApp on re-sends nothing that was already sent.
* **WhatsApp from my phone.** The same button as *Call from my phone* (`POST call-followup-dial/{followup}`), on the cards of
  the WhatsApp popup. For a WhatsApp follow-up it sends Telecaller `channel: "whatsapp"` and the message; the app opens
  `https://wa.me/<number>?text=<message>` on the person's phone and they press send (WhatsApp does not let an app send for
  them). Next to it, *WhatsApp Web* opens the same chat on the computer. Marking it **sent** in Telecaller completes the follow-up
  here with the report "Marked as sent in the Telecaller app." (channel WhatsApp).
* **Not included.** SetuCRM cannot see a message sent from a phone, so nothing here closes a WhatsApp follow-up by itself and
  there is no "no reply, ask again" trigger; the person marks it sent.
