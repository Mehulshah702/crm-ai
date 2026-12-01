# Auto follow-ups (call and WhatsApp)

SetuCRM books **call and WhatsApp follow-ups** by itself for every lead, gives each one to the right
representative, and shows it in the Telecaller app and dashboard. Code: `app/CallFollowups`.
Page: sidebar → Call follow-ups → **Auto follow-ups** (permission `followup.rules.manage`; the company
owner always has it, the Admin and Manager roles get it by migration). The page shows the built-in rules (read only),
calling hours, assignment, the Telecaller switch, pinned customers and the log of what was decided.

## Built in: nobody writes rules

The rules are **built in**. The system writes them for every company (`Services\BuiltInRules`, rows marked `is_system`)
and nobody has to: `followups:plan` makes sure every company has them **every minute**, so a company created tomorrow has
them tomorrow. They cannot be created, edited or deleted on the page (403). The code that let a person write rules is kept,
switched off, until it is removed on purpose (`SettingsController::ruleData()`, `resources/views/callfollowups/rule-form.blade.php`).

### Per-company switches (OFF by default)

Each built-in rule only books anything while the company has switched it on. The switches are columns of
`call_followup_settings`, all **off** by default (migration `2026_12_01_200000_…` also paused every built-in rule row
that was already written):

| Setting | Rule |
|---|---|
| `builtin_new_lead_whatsapp` | Built-in: new lead - WhatsApp |
| `builtin_new_lead_call` | Built-in: new lead - call |
| `builtin_call_not_answered_retry` | Built-in: call not answered - retry |

MCP tools: `get_builtin_followup_rules` and `update_builtin_followup_rules(admin_email, builtin_new_lead_whatsapp?,
builtin_new_lead_call?, builtin_call_not_answered_retry?)`. The rule rows are still written for every company; their
`is_active` follows the switch (`BuiltInRules::ensureAll`, every minute) and the Planner checks the switch again before it books
anything (`BuiltInRules::allows`). Switching a rule off stops new bookings; follow-ups it already booked stay. Switching one on
works from that moment (`activated_at`), and older open leads are caught up gradually. Manual follow-ups and rules written by hand
are never touched by the switches.

| Built-in rule | Does |
|---|---|
| Built-in: new lead - call | a call follow-up, due at once (inside calling hours), priority high |
| Built-in: new lead - WhatsApp | a WhatsApp follow-up with the built-in message (`CallFollowupRule::DEFAULT_MESSAGE`), due at once, priority high |
| Built-in: call not answered - retry | the same person calls again after 2 hours, 3 calls in all |

They name **no pipeline, stage or source**, so each covers all of a company's pipelines and nothing depends on ids (which differ
between databases). A rule written by hand before (not marked built in) is left exactly as it is and does not stop the built-in
ones; on the page it can only be paused or deleted. `php artisan followups:install-rules [--admin=id|email ...]` writes the
built-in rules at once (right after a deploy); it only adds what is missing.

### Which leads, and how fast

* **New leads**: `followups:plan` (every minute) looks at a lead once it is 3 seconds old (`Planner::NEW_LEAD_SETTLE_SECONDS`), so its
  follow-ups exist within about a minute, for leads from every source, including code that never fires a model event
  (WhatsApp Lite, Social, Setu Pro calls, SetuGroups). `per_run_cap` leads per minute, so a 500-lead import is worked through gradually.
* **Open leads that were already there** (`Planner::sweepBackfill`, the "catch-up"): newest first, `BACKFILL_PER_RUN` (5) leads per
  company per rule per minute, using the same rules and the same way of picking the person (history with the customer first).
  It is gentle on purpose: only inside calling hours; only while the people have room under the cap of open follow-ups (every open one
  counts, whatever its date); never a lead that already has an open follow-up of that kind; a lead somebody spoke to in the last
  3 days gets no call, one messaged in the last 7 days gets no WhatsApp; a lead nobody can be found for is skipped (logged). It stops
  by itself when every open lead has been looked at once.
* **Never** for a lead whose contact has **no phone number** (a WhatsApp group saved as a lead, a contact typed in without one):
  there is nobody to call. The new-lead sweep logs it as skipped with that reason; the catch-up does not even look at it.
* Not included on purpose: leads with no activity for N days (`lead_idle`), a lead that enters a stage, a lead that is reassigned.
  The engine still understands those triggers, but no built-in rule uses them.

Each decision is made **once** per (rule, lead, key): a row in `call_followup_plan_log` claims it (unique key), so
two overlapping runs cannot both book a call. Guards: the lead must be open; the lead's pipeline must not be paused;
a lead that already has an open follow-up of that kind is skipped (logged); at most `daily_cap` automatic follow-ups per
lead per day; business hours and days off move a time to the next opening (`BusinessHours`).

### Triggers the engine understands

| Trigger | Fires | Used by a built-in rule |
|---|---|---|
| `lead_created` | every minute by `followups:plan`, for leads created after the rule was written | yes (call, WhatsApp) |
| `call_not_answered` | when an outgoing call is filed as `call_missed` (`LeadHistory` hook) | yes (retry) |
| `lead_assigned` | when a lead's owner changes (Lead observer) | no |
| `stage_entered` | after a lead's stage changes (`LeadStageChanged`, after the old ladder is cancelled) | no |
| `lead_idle` | daily 10:20 `followups:plan --idle`, for leads with no activity for N days | no |
| `lead_backfill` | the catch-up above (the planner's own name, never a rule's trigger) | yes (through the new-lead rules) |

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

## Follow-ups nobody called yet

A follow-up that was due yesterday or earlier and was never done must not vanish.

* **Today's list** (the call and WhatsApp popups, `admin.followup.today`) shows today's active follow-ups **and every earlier one
  that is still open** (`pending` or `in_progress` with a date before today), oldest first, each marked in red "Overdue · was due
  23 Nov, 3:00 PM". The list holds up to 200. Leads in a paused pipeline stay out (their follow-ups are frozen). Done, cancelled
  and already-missed ones are not shown: a missed one has been carried to today as a new follow-up.
* **The nightly job** (`followups-manage --sync`, 00:01) turns every open follow-up with a past date into `missed` and books a copy
  for today at the same time of day, for the same person. This includes a follow-up still `pending` with a past date (its day
  came while the job did not run): before, only `in_progress` ones were carried, so those stayed `pending` for ever, in no list.
  Run `php artisan followups-manage --sync` once after deploying to carry the ones already stuck; it books one copy per stuck follow-up.
* **Telecaller** receives every open follow-up due up to 7 days ahead with no lower limit, so overdue ones are in the app's and the
  dashboard's *Overdue* tab already.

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
* Kill switch: per company, `update_builtin_followup_rules` with the three switches false (or
  `UPDATE call_followup_settings SET builtin_new_lead_call = 0, builtin_new_lead_whatsapp = 0, builtin_call_not_answered_retry = 0`).
  Do not set `call_followup_rules.is_active` by hand: it is brought back in step with the switches every minute. For everything at
  once, `AUTO_FOLLOWUPS=false`. The Telecaller option (Show call follow-ups in the Telecaller app)
  stops only the push to the app. Nothing is deleted either way.

## Call from my phone

Each card in the "Today's Call Follow-ups" panel has a call button. It posts to `call-followup-dial/{followup}` (any user who
can see the lead), which sends Telecaller a signed `POST /api/v1/crm/dial` with the customer's number, the follow-up id, who
asked (`user`) and **whose phone may take the call** (`candidates`, best first). Telecaller queues a dial request for the
best of those phones and answers with the person, the device and whether it is connected; a second click within 30 seconds
reuses the same request. Telecaller finds each person's phone by their phone number, so every caller needs one on their
SetuCRM profile and as a person in Telecaller.

| Who clicks | Whose phone rings | Button |
|---|---|---|
| An **employee** | Their own. They need their phone number on their profile. | Call from my phone |
| The **admin** (account owner) or a user with the **Manager** role | An **employee's**: the person the follow-up is for, else the lead's owner, else the other employees by id, the first whose phone is connected (Telecaller chooses). Managers and the owner are not in that list while there are employees; a company with none rings its other managers instead. The asker needs no phone. | Call from employee's phone |
| The admin or manager of a company with **nobody else** | Their own. | Call from employee's phone |

The employee's phone does not need the app open: while the Telecaller app's service is alive (it starts with the phone and
shows the "Call sync active" notification) the app asks for dial requests every ~15 seconds and **places the call by itself**,
screen on or off, as long as the app has the Phone permission. Without that permission, or if the call cannot be placed, the
phone shows a "Call X now" notification and one tap dials. A request is good for 3 minutes. The button answers in plain words
under the card: whose phone it went to ("Sent to Nikul's Redmi 9A. It will dial in a moment."), or what to fix (an employee
with no phone number on their profile, a number Telecaller does not know, an app that never signed in, a phone not online
lately). Real push (Firebase) would make it instant when the service has been killed.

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
