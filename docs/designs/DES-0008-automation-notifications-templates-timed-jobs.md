---
id: DES-0008
title: Automation engine, staff notifications, message templates, timed jobs and queues
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-11
updated: 2026-12-29
related:
    [
        TASK-0010,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0004,
        DES-0006,
        DES-0007,
        ADR-0004,
        ADR-0006,
        ADR-0007,
        ADR-0009,
        REV-0010,
        REV-0011,
    ]
amended_by:
    [
        DES-0010,
        DES-0011,
        REV-0011,
        REV-0010,
        TASK-0067,
        TASK-0066,
        TASK-0065,
        TASK-0081,
        TASK-0085,
        TASK-0091,
        TASK-0092,
        TASK-0098,
        TASK-0101,
        TASK-0111,
        TASK-0112,
        TASK-0093,
        TASK-0114,
        TASK-0124,
        TASK-0125,
        TASK-0126,
        TASK-0127,
        TASK-0119,
        TASK-0133,
        TASK-0140,
    ]
superseded_by:
tags:
    [
        automation,
        notifications,
        templates,
        merge-fields,
        scheduler,
        queues,
        timezone,
    ]
---

# DES-0008: Automation engine, staff notifications, message templates, timed jobs and queues

> **Amended 2026-12-11 by [DES-0010](DES-0010-scheduling-bookings.md):**
> `ReplanScheduledActions` re-plans only steps tied to a declared anchor
> (for example `booking.starts_at`); steps anchored on the trigger time are
> not repeated.
>
> **Amended 2026-12-11 by [DES-0011](DES-0011-invoices-payments-gateways.md):**
> new notification types `billing.invoice_review`, `billing.refund_detected`
> and `billing.overpayment`.
>
> **Amended 2026-12-17 by [REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md)
> (finding 2):** how the `automation.rule_failed` alert is sent: an
> Automation listener calls `NotifyUsers`, recipients are the active
> holders of `automation.rule.update` (Owners included), there is no
> subject, and the throttle is one alert per rule per UTC hour. See also
> DES-0001's new `automation -> notifications` edge.
>
> **Amended 2026-12-17 by [REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md)
> (finding 6):** `model:prune` and the other housekeeping entries run at
> fixed UTC times ("daily 03:00 UTC"), not at install time. Details for
> both:
> [Amendment 2026-12-17](#amendment-2026-12-17-rule-failed-alert-and-housekeeping-time-zone).
>
> **Amended 2026-12-23 by [TASK-0067](../tasks/TASK-0067-new-lead-alert.md):**
> `leads.new_lead_assigned` is not sent to somebody who entered the deal for
> themselves, nor for imported leads. Its listener runs on the
> `notifications` queue instead of `default`, so an alert does not wait
> behind leads that still have to be processed.
>
> **Amended 2026-12-23 by [TASK-0066](../tasks/TASK-0066-csv-export.md):**
> Notifications registers and sends `platform.export_finished` (in-app, email on,
> push off until turned on) when Platform dispatches `ExportFinished`, because
> Platform does not know Notifications. Its link is a signed download that works
> for the requester only.
>
> **Amended 2026-12-23 by [TASK-0065](../tasks/TASK-0065-csv-import.md):**
> `platform.import_finished` (in-app, email on, push off until turned on)
> tells the user who ran an import its counts, with a link to the report. The
> scheduler also runs `platform:prune-imports` daily at 03:00.
>
> **Amended 2026-12-23 by [TASK-0081](../tasks/TASK-0081-import-export-ui.md):**
> the link of `platform.import_finished` opens the page of the import, which has
> the counts and the report, instead of downloading the report.
>
> **Amended 2026-12-23 by [TASK-0091](../tasks/TASK-0091-template-library-backend.md)
> (template library built):** a definition also names its `subject` (the model
> it is about) and a `records` closure that gives the record of each
> namespace; `deal.*` and `lead.*` both read a `Deal`. A provider has
> `recordClass()`, `values(?object $record)` and `samples()`; `samples()`
> replaces the sample per field, and there is no `Clock` argument, because
> `MergeValueFormatter` writes times in the install timezone. `payment.*` reads
> `Billing\Data\ReceivedPayment`, which the sender passes, as Billing does not
> know Payments. Values go into the finished HTML, not into the Markdown, so
> customer data cannot add formatting or links. Only a field of type `url` can
> be the target of a link; saving refuses others. Not offered as fields:
> `invoice.status` and a PDF link (the PDF is attached), and `invoice.pay_url`,
> which TASK-0106 adds with the online payment. An email text has at most
> 10,000 characters, an SMS text 1,000. A template of a switched-off module is
> hidden; its namespaces need no hiding, as only its own templates use them.
> The texts of `quote_sent`, `invoice_sent`, `payment_receipt` and
> `invoice_overdue` are in the packs `generic` and `mobile-service`, record key
> `<key>:<channel>`. The segment counter for SMS belongs to the editor
> (TASK-0093).
>
> **Amended 2026-12-23 by [TASK-0092](../tasks/TASK-0092-customer-message-sending.md)
> (sending built, email only):** `SendCustomerMessage` takes one
> `Data\OutgoingMessage` (`template`, `subject`, `contact`, `context`,
> `records`, `attachments`, `idempotencyKey`, `sender`). `customer_messages`
> gains `html` (the finished email) and `attachments` (JSON list of path and
> name); `body` is the plain text. `body` and `html` are encrypted, because
> they hold the address of the public link. A template that is switched off or
> has no text also gives a `skipped` message. The timeline gets a second type,
> `communications.email_not_sent`, for a skipped message and for one that
> failed; the entry `email_sent` is written when the message is queued, so a
> failed email has both. The job `SendCustomerEmail` tries 3 times (after 1 and
> 5 minutes) and keeps only a reason of its own with the code of the mail
> server, never its text. It runs at least once: a worker that stops right
> after the mail server took the email sends it again. The rule step
> `communications.send_customer_message` takes the parameter `template` and
> every record a registered template is about; its timeline is the deal's. With
> SMS (plan row 91) the second channel needs its own idempotency key, as the key
> is unique per message. `CustomerMessageSent` is not published yet: nothing
> listens to it.
>
> **Amended 2026-12-24 by [TASK-0098](../tasks/TASK-0098-quote-sending-pdf.md)
> (sending quotes):** `OutgoingMessage` takes a `note`, what the sender writes
> for this customer. It is plain text and prints in a block above the template,
> so it also reaches customers of an install whose admin rewrote the template.
> `customer_messages` gains `about_type` and `about_id` (indexed with `id`),
> the record a message was written for, for example the quote;
> `Queries\LastMessageAbout` gives the page of that record the state of its
> last email. The trigger `quotes.quote_sent` is registered; the condition
> `quotes.quote_is_open` and the rule `quotes.follow_up_tasks` stay with plan
> row 97.
>
> **Amended 2026-12-24 by [TASK-0101](../tasks/TASK-0101-quote-acceptance-backend.md)
> (quote acceptance alert built):** "team managers" are the active users marked
> as manager of the deal's team or of a team above it (`team_user.is_manager`,
> set on the user form), not everyone with the `manager` role in these teams:
> DES-0003 made that mark for escalation and team alerts. When neither the owner
> nor a team manager can be told of an accepted quote, everyone who may send
> quotes is.
>
> **Amended 2026-12-25 by [TASK-0111](../tasks/TASK-0111-overdue-reminders.md)
> (overdue reminders built; answers REV-0018 question 1):**
>
> - **After an outage only the latest reminder goes out** (user decision
>   2026-12-25). A timed step can have `latest_only`: it is skipped
>   (`skipped_guard`, the run log names the later step) when a later step of the
>   rule with the same action, subject and anchor time is due as well. It is a
>   choice per step, because other steps, such as marking an invoice overdue,
>   must always run.
> - The steps of a rule are dispatched only when all of them are stored, so a
>   late evaluation finds the later steps too.
> - The pack section `automation` has its seeder; a rule waits while a trigger,
>   condition or action it uses does not exist. The packs `generic` and
>   `mobile-service` ship `billing.overdue_reminders`; its customer and accounts
>   steps are `latest_only`.
>
> **Amended 2026-12-25 by [TASK-0112](../tasks/TASK-0112-automation-rules-page.md)
> (rules page and log built):**
>
> - Amended 2026-12-29 by TASK-0142: a trigger may implement `IgnoresEvents` to say,
>   from the event alone, that nothing needs to be queued.
> - `Trigger`, `RecurringTrigger`, `Condition` and `Action` have a `label()`, a
>   trigger names its anchors (`anchorLabel()`), and an action lists the
>   parameters administrators may change (`paramFields()`). A parameter without a
>   field stays as the pack made it. Extensions that add to the registry must
>   have these methods too.
> - The run log is a page of its own, `/admin/automation/log`, because managers
>   may see it but not the rules. It never shows a stored message: a failure gets
>   one general sentence, a skipped step its reason in words (REV-0011 finding 7).
>   A record is named only for a viewer who may view it.
> - `RecordType` has an optional `title` and `url`, read by
>   `Platform\Queries\RecordReferences`; quotes and invoices are record types now.
> - A waiting time that comes from a setting is shown, not changed.
> - Not built yet: the "Scheduled" panel on the deal page.
>
> **Amended 2026-12-25 by [TASK-0093](../tasks/TASK-0093-template-editor-ui.md)
> (template pages built):** the library is at `/admin/communications/templates`,
> one editor page per template and channel. The preview follows the typing and
> stands in a sandboxed frame. It offers sample values or one of the 25 newest
> records the admin may view, from the `title` of the record type; a namespace
> that the record does not give, such as `payment`, keeps its samples. A message
> without a text can be written on the same page. The segment counter for SMS
> moves to plan row 91, because no template is sent by SMS yet.
>
> **Amended 2026-12-26 by [TASK-0114](../tasks/TASK-0114-staff-deal-task-alerts.md)
> (alerts for won deals, handed-over deals and assigned tasks built):**
>
> - `pipelines.deal_won` goes to the managers of the deal's team (as amended by
>   TASK-0101) and to the holders of the role `accounts`
>   (`Platform\Queries\RoleHolders`), as far as they may view the deal. When there
>   are none, the Owners get it. Who won the deal is never told.
> - `pipelines.deal_assigned` and `activities.task_assigned` are sent only when a
>   user gives the deal or task to somebody else. An owner chosen by the
>   assignment rules gives `leads.new_lead_assigned` alone, and a task created by
>   an automation rule gives no alert, because one rule can plan several at once.
> - Both use the id of their queued job as idempotency key: a retry sends nothing
>   again, but giving a deal back and forth does.
> - All three also support the channel the table does not name, off by default, so
>   users can switch it on.
>
> **Amended 2026-12-26 by [TASK-0124](../tasks/TASK-0124-lead-acknowledgement-email.md)
> to [TASK-0127](../tasks/TASK-0127-daily-agenda-email.md) (rules around leads,
> quotes and tasks built):**
>
> - `leads.lead_captured` does not fire for an enquiry that joins an open deal or
>   for an imported lead, so the condition `leads.is_new_deal` is not needed. A new
>   condition `leads.sent_by_customer` keeps leads typed in by staff from getting
>   an acknowledgement.
> - The core pack has the acknowledgement, the generic pack the follow-up tasks.
> - `activities.create_task` works for every record whose timeline has an owner,
>   and for parts of one, such as a quote of a deal.
>
> **Amended 2026-12-26 by [TASK-0119](../tasks/TASK-0119-sms-channel-contract.md)
> (SMS contract built):**
>
> - Adapters are found by the container tag of `Contracts\MessageChannel`, not in
>   a registry of Communications. The adapter gets a `Data\TextMessage` with a
>   reference that stays the same for every try.
> - The email keeps the idempotency key of the caller; the SMS gets one made from
>   it. `SendCustomerMessage` returns the email, or the SMS when there is no email.
> - A note of the sender and attachments go with the email only.
> - An SMS has the timeline types `communications.sms_sent` and `sms_not_sent`.
> - Templates declare the channel `sms` where it makes sense; an SMS without a
>   text is hidden on the template pages while no SMS service is connected.
>
> **Amended 2026-12-26 by [TASK-0140](../tasks/TASK-0140-planned-steps-deal-panel.md)
> (planned steps on the deal page built):** the panel is registered by Pipelines
> and also shows the steps of the quotes, invoices and jobs of the deal. Their
> modules name them in `Automation\Contracts\RecordSubjects`.

## Context & goals

Designs the engines behind every timed or event-driven behaviour of Phase 1
([TASK-0010](../tasks/TASK-0010-design-automation-notifications-timed-jobs.md),
plan row #8; SOW #24, #26, #27, #29, #30, #31, #49, #53):

- **Automation** (core): registry of triggers, conditions and actions;
  rules as data; timed steps with configurable offsets; idempotency; run
  log; skipping disabled modules.
- **Notifications** (core): staff notification types, channels (in-app,
  mail, web push; SMS later), per-user preferences, notification centre.
- **Communications templates** (core): email and SMS templates as data with
  a merge-field registry, validation and pack seeding; the outbound
  customer-message entry point used by rules.
- **Time rules**: UTC storage, install timezone, business days, DST.
- **Queue layout and scheduler entries** (ADR-0004 section 6).

Boundaries from [DES-0001](DES-0001-module-map-phase-1.md) D4: Automation
and Notifications are engines and own no business behaviour. The module
whose domain it is registers the trigger, condition, action, notification
type, template or merge fields (capability owners per DES-0001). Events and
records come from [DES-0007](DES-0007-crm-core-domain-schema.md); pack
sections `automation`, `templates` and `settings` from
[DES-0006](DES-0006-install-upgrade-pack-format.md); timezone and business
days from `platform.regional` ([DES-0002](DES-0002-platform-settings-admin-registries.md)).
Phase 1 customer messages are email only (REQ-0001 C2); SMS arrives through
the `MessageChannel` contract ([DES-0004](DES-0004-integration-adapters-webhooks.md)).

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                                                                         | Why                                                                                                                                                                                                           |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| N1  | **Timed work is a database table swept every minute** (`scheduled_actions` + `automation:sweep`), not delayed queue jobs.                                                                                                                                                                                                                                                        | Delays of days to months survive deploys and queue changes (S2 Redis), pending work is visible and cancellable by subject, and the payload is data rather than serialized code. One indexed query per minute. |
| N2  | Rejected: delayed jobs (`->delay()`): cannot be listed or cancelled by subject, payloads tie to class versions across `crm:upgrade`, and some drivers cap the delay. Rejected: a scan per feature ("find invoices 3 days overdue"): each module would build its own scheduler and once-only bookkeeping.                                                                         | -                                                                                                                                                                                                             |
| N3  | **Rules are data with stable keys**, seeded by packs (`automation` section); Phase 1 admins can switch rules on and off and edit step offsets and parameters, and see the run log. **Building new rules from scratch in the UI is Phase 2+.**                                                                                                                                    | Meets #29/#31/#49 configurability and ADR-0006 (packs and extensions add rules) without a full rule builder.                                                                                                  |
| N4  | **Every step runs at least once and every action is idempotent**: each scheduled step has a unique `idempotency_key`; actions pass a key derived from it to the effect (task `origin_ref`, customer message key, notification key).                                                                                                                                              | Worker retries and a doubled scheduler cannot duplicate tasks, emails or alerts (TASK-0038 test).                                                                                                             |
| N5  | **The run-time guard is authoritative; cancellation is tidy-up.** Conditions are evaluated when a step is scheduled and again when it runs; each action also has a guard (for example "booking still scheduled and start unchanged"). Owning modules additionally cancel or re-plan pending steps from their own listeners (`CancelScheduledActions`, `ReplanScheduledActions`). | A missed cancellation can never send a wrong reminder; the pending list stays accurate for admins.                                                                                                            |
| N6  | **Offsets are wall-clock in the install timezone for days and weeks, elapsed time for minutes and hours**, with optional "business days" and "at local time"; all stored times are UTC.                                                                                                                                                                                          | "3 days after at 09:00" stays 09:00 across DST; "2 hours before" stays 2 real hours.                                                                                                                          |
| N7  | **Offsets may reference a setting** (`{"setting": "leads.escalation.minutes"}`) instead of a literal.                                                                                                                                                                                                                                                                            | Keeps DES-0006/DES-0007 timings that live in settings (escalation minutes, agenda time) the single source, edited on the module's settings page.                                                              |
| N8  | **Recurring triggers** (for example the daily agenda) use the same sweep: Automation stores the next occurrence per recurring trigger in `automation_schedules`.                                                                                                                                                                                                                 | One timing mechanism; a missed minute (server restart) still fires once on the next sweep.                                                                                                                    |
| N9  | **Staff alerts are code, customer messages and timed tasks are rules.** A module sends staff alerts directly with `NotifyUsers` (users control them through preferences); customer messages and follow-up tasks are rule actions (admins control them per rule).                                                                                                                 | Matches DES-0001 cross-module rules; avoids double switches for the same alert.                                                                                                                               |
| N10 | **Notification types are registered by modules**; the in-app (database) channel is always on, mail and push are per-user per-type preferences; an extra channel (staff SMS, Phase 2) is registered by Communications into the Notifications channel registry.                                                                                                                    | Respects the dependency matrix (Notifications depends only on Platform).                                                                                                                                      |
| N11 | **Templates use a small own merge-tag syntax** `{{ namespace.field }}` with an optional fallback `{{ contact.first_name \| "there" }}`, rendered by a Communications renderer (no Blade or Twig for admin-entered content); email bodies are Markdown inside the branded layout.                                                                                                 | Safe (no code execution), validatable on save (#53), no new dependency (Laravel's `Str::markdown`).                                                                                                           |
| N12 | **One worker per install at S1 serving all named queues in priority order**; dedicated workers per queue from S2.                                                                                                                                                                                                                                                                | Fits a single small VPS (ADR-0004 S1) while queue names are fixed from day one.                                                                                                                               |

## Domain model

```mermaid
erDiagram
    AUTOMATION_RULE ||--o{ SCHEDULED_ACTION : "plans steps"
    AUTOMATION_RULE ||--o{ AUTOMATION_RUN : "logs"
    SCHEDULED_ACTION ||--o{ AUTOMATION_RUN : "attempts"
    AUTOMATION_SCHEDULE ||--o{ AUTOMATION_RUN : "fires recurring trigger"
    USER ||--o{ NOTIFICATION : "receives"
    USER ||--o{ NOTIFICATION_PREFERENCE : "overrides"
    USER ||--o{ PUSH_SUBSCRIPTION : "devices"
    MESSAGE_TEMPLATE ||--o{ CUSTOMER_MESSAGE : "rendered as"
    CONTACT ||--o{ CUSTOMER_MESSAGE : "receives"
```

`SCHEDULED_ACTION.subject` and `AUTOMATION_RUN.subject` are morph
references (aliases such as `pipelines.deal`, `quotes.quote`).

## Database schema

> **Draft by `software-architect`, for `database-engineer` confirmation.**
> The task does not assign a schema section to `database-engineer`; these
> engine tables follow the conventions confirmed in the DES-0003, DES-0005
> and DES-0007 reviews (FKs to `users`/`teams` `restrictOnDelete`, FK
> columns indexed explicitly, no DB enums, partial indexes or CHECK
> constraints, JSON only for unfiltered data, UTC, `dateTime` for far-future
> values, reserved words such as `key` quoted, index keys within 3,072
> bytes, morph aliases, archive instead of delete). `database-engineer`
> confirms them in the build tasks (TASK-0033, TASK-0037, TASK-0038, plan
> row 71).

### Automation (module `automation`)

| Table                  | Column                      | Type                                | Null | Index / FK                                         | Notes                                                                                                           |
| ---------------------- | --------------------------- | ----------------------------------- | ---- | -------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `automation_rules`     | `id`                        | bigint unsigned increment           | no   | PK                                                 |                                                                                                                 |
| `automation_rules`     | `key`                       | string(64)                          | no   | unique                                             | Slug, for example `quotes.follow_up_tasks`; pack record key                                                     |
| `automation_rules`     | `name`                      | string(100)                         | no   |                                                    |                                                                                                                 |
| `automation_rules`     | `description`               | string(255)                         | yes  |                                                    |                                                                                                                 |
| `automation_rules`     | `trigger`                   | string(100)                         | no   | index (`trigger`, `is_active`)                     | Trigger key from the registry                                                                                   |
| `automation_rules`     | `conditions`                | json                                | yes  |                                                    | List of `{condition, params}`, all must pass                                                                    |
| `automation_rules`     | `steps`                     | json                                | no   |                                                    | List of `{key, action, params, offset}` (offset format below); step `key` is a slug unique within the rule      |
| `automation_rules`     | `is_active`                 | boolean                             | no   |                                                    | Deactivating cancels the rule's pending steps                                                                   |
| `automation_rules`     | `archived_at`               | timestamp                           | yes  |                                                    |                                                                                                                 |
| `automation_rules`     | `updated_by`                | foreignId -> `users.id`             | yes  | index; FK `restrictOnDelete`                       | Null when seeded                                                                                                |
| `automation_rules`     | timestamps                  |                                     |      |                                                    |                                                                                                                 |
| `scheduled_actions`    | `id`                        | bigint unsigned increment           | no   | PK                                                 |                                                                                                                 |
| `scheduled_actions`    | `rule_id`                   | foreignId -> `automation_rules.id`  | no   | index (`rule_id`, `status`); FK `restrictOnDelete` |                                                                                                                 |
| `scheduled_actions`    | `step`                      | string(64)                          | no   |                                                    | Step key                                                                                                        |
| `scheduled_actions`    | `action`                    | string(100)                         | no   |                                                    | Action key (copied so the run log stays readable after rule edits)                                              |
| `scheduled_actions`    | `subject_type`              | string(100)                         | no   | index (`subject_type`, `subject_id`, `status`)     | Morph alias                                                                                                     |
| `scheduled_actions`    | `subject_id`                | bigint unsigned                     | no   |                                                    |                                                                                                                 |
| `scheduled_actions`    | `due_at`                    | datetime                            | no   | index (`status`, `due_at`)                         | UTC; the sweep's query                                                                                          |
| `scheduled_actions`    | `status`                    | string(12)                          | no   |                                                    | `ScheduledActionStatus`: `pending`, `queued`, `running`, `done`, `skipped`, `cancelled`, `failed`               |
| `scheduled_actions`    | `idempotency_key`           | string(191)                         | no   | unique                                             | `<rule key>:<step key>:<subject alias>:<subject id>:<anchor>`                                                   |
| `scheduled_actions`    | `context`                   | json                                | yes  |                                                    | Trigger data (event ids, anchor time, params snapshot)                                                          |
| `scheduled_actions`    | `attempts`                  | unsigned tinyint                    | no   |                                                    | `default(0)`                                                                                                    |
| `scheduled_actions`    | `claimed_at`, `finished_at` | datetime                            | yes  |                                                    |                                                                                                                 |
| `scheduled_actions`    | timestamps                  |                                     |      |                                                    | `done`/`skipped`/`cancelled` rows pruned after 90 days                                                          |
| `automation_schedules` | `id`                        | bigint unsigned increment           | no   | PK                                                 | One row per recurring trigger                                                                                   |
| `automation_schedules` | `trigger`                   | string(100)                         | no   | unique                                             |                                                                                                                 |
| `automation_schedules` | `next_run_at`               | datetime                            | no   | index                                              | UTC                                                                                                             |
| `automation_schedules` | `last_run_at`               | datetime                            | yes  |                                                    |                                                                                                                 |
| `automation_schedules` | timestamps                  |                                     |      |                                                    |                                                                                                                 |
| `automation_runs`      | `id`                        | bigint unsigned increment           | no   | PK                                                 | Run log, append-only                                                                                            |
| `automation_runs`      | `rule_id`                   | foreignId -> `automation_rules.id`  | no   | index (`rule_id`, `id`); FK `restrictOnDelete`     |                                                                                                                 |
| `automation_runs`      | `scheduled_action_id`       | foreignId -> `scheduled_actions.id` | yes  | index; FK `nullOnDelete`                           | Null after the scheduled row is pruned                                                                          |
| `automation_runs`      | `step`, `action`            | string(64), string(100)             | no   |                                                    |                                                                                                                 |
| `automation_runs`      | `subject_type`              | string(100)                         | yes  | index (`subject_type`, `subject_id`, `id`)         |                                                                                                                 |
| `automation_runs`      | `subject_id`                | bigint unsigned                     | yes  |                                                    |                                                                                                                 |
| `automation_runs`      | `outcome`                   | string(30)                          | no   | index (`outcome`, `id`)                            | `succeeded`, `skipped_condition`, `skipped_guard`, `skipped_module_disabled`, `skipped_rule_inactive`, `failed` |
| `automation_runs`      | `message`                   | string(1000)                        | yes  |                                                    | Sanitised error or skip reason                                                                                  |
| `automation_runs`      | `duration_ms`               | unsigned integer                    | yes  |                                                    |                                                                                                                 |
| `automation_runs`      | `ran_at`                    | datetime(3)                         | no   |                                                    | Pruned after 90 days                                                                                            |

`automation_runs.scheduled_action_id` is the one `nullOnDelete` FK: the
pruned row is engine bookkeeping, not a user or team, and the run row keeps
its own copy of the step, action and subject.

### Notifications (module `notifications`)

| Table                      | Column                             | Type                         | Null | Index / FK                                                          | Notes                                                                    |
| -------------------------- | ---------------------------------- | ---------------------------- | ---- | ------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `notifications`            | `id`                               | uuid                         | no   | PK                                                                  | Laravel's database notifications table                                   |
| `notifications`            | `type`                             | string(255)                  | no   |                                                                     | Notification class (Laravel default)                                     |
| `notifications`            | `notifiable_type`, `notifiable_id` | string(100), bigint unsigned | no   | index (`notifiable_type`, `notifiable_id`, `read_at`, `created_at`) | User morph alias (DES-0003 A9); unread count and list                    |
| `notifications`            | `data`                             | json                         | no   |                                                                     | `{type_key, title, body, url, subject_type, subject_id}`; never filtered |
| `notifications`            | `read_at`                          | timestamp                    | yes  |                                                                     |                                                                          |
| `notifications`            | timestamps                         |                              |      |                                                                     | Read rows pruned after 90 days, all after 180 days                       |
| `notification_preferences` | `id`                               | bigint unsigned increment    | no   | PK                                                                  | Only overrides of the type defaults are stored                           |
| `notification_preferences` | `user_id`                          | foreignId -> `users.id`      | no   | unique (`user_id`, `type`, `channel`); FK `restrictOnDelete`        |                                                                          |
| `notification_preferences` | `type`                             | string(100)                  | no   |                                                                     | Type key                                                                 |
| `notification_preferences` | `channel`                          | string(20)                   | no   |                                                                     | `mail`, `push` (later `sms`)                                             |
| `notification_preferences` | `enabled`                          | boolean                      | no   |                                                                     |                                                                          |
| `notification_preferences` | timestamps                         |                              |      |                                                                     |                                                                          |
| `push_subscriptions`       | `id`                               | bigint unsigned increment    | no   | PK                                                                  | One per browser/device                                                   |
| `push_subscriptions`       | `user_id`                          | foreignId -> `users.id`      | no   | index; FK `restrictOnDelete`                                        |                                                                          |
| `push_subscriptions`       | `endpoint`                         | text                         | no   |                                                                     | Push service URL (can exceed index limits)                               |
| `push_subscriptions`       | `endpoint_hash`                    | char(64)                     | no   | unique                                                              | SHA-256 of the endpoint                                                  |
| `push_subscriptions`       | `public_key`, `auth_token`         | text                         | no   |                                                                     | `encrypted` cast                                                         |
| `push_subscriptions`       | `content_encoding`                 | string(20)                   | no   |                                                                     | `aes128gcm`                                                              |
| `push_subscriptions`       | `user_agent`                       | string(255)                  | yes  |                                                                     | Device label in the preferences page                                     |
| `push_subscriptions`       | `last_used_at`                     | datetime                     | yes  |                                                                     | Deleted when the push service answers 404/410                            |
| `push_subscriptions`       | timestamps                         |                              |      |                                                                     |                                                                          |

### Communications templates and outbound log (module `communications`)

> **Amended 2026-12-23 by [TASK-0085](../tasks/TASK-0085-communications-catalogue-schema.md)
> (tables built; the draft is confirmed with two changes):**
> `customer_messages.to_address` may be null, because a `skipped` message has
> no address; `idempotency_key` is compared exactly (`utf8mb4_bin` on MySQL),
> like `tasks.origin_ref`. Morph aliases: `communications.template` and
> `communications.message`. The channel enum is `Enums\ChannelType`, because
> `MessageChannel` is the adapter contract.

| Table               | Column                       | Type                         | Null | Index / FK                                        | Notes                                                                                |
| ------------------- | ---------------------------- | ---------------------------- | ---- | ------------------------------------------------- | ------------------------------------------------------------------------------------ |
| `message_templates` | `id`                         | bigint unsigned increment    | no   | PK                                                |                                                                                      |
| `message_templates` | `key`                        | string(64)                   | no   | unique (`key`, `channel`)                         | Registered template key, for example `booking_reminder_24h`                          |
| `message_templates` | `channel`                    | string(10)                   | no   |                                                   | `email`, `sms`                                                                       |
| `message_templates` | `name`                       | string(100)                  | no   |                                                   |                                                                                      |
| `message_templates` | `subject`                    | string(255)                  | yes  |                                                   | Email only; may contain merge tags                                                   |
| `message_templates` | `body`                       | text                         | no   |                                                   | Email: Markdown with merge tags; SMS: plain text with merge tags                     |
| `message_templates` | `is_active`                  | boolean                      | no   |                                                   | Inactive: rules using it skip with `skipped_guard`                                   |
| `message_templates` | `archived_at`                | timestamp                    | yes  |                                                   |                                                                                      |
| `message_templates` | `updated_by`                 | foreignId -> `users.id`      | yes  | index; FK `restrictOnDelete`                      | Null when seeded                                                                     |
| `message_templates` | timestamps                   |                              |      |                                                   |                                                                                      |
| `customer_messages` | `id`                         | bigint unsigned increment    | no   | PK                                                | Outbound customer messages (the mailbox/inbound schema is designed with plan row 92) |
| `customer_messages` | `idempotency_key`            | string(191)                  | yes  | unique                                            | From the automation step or the sending Action; several NULLs allowed                |
| `customer_messages` | `template_key`               | string(64)                   | yes  |                                                   | Null for composed messages                                                           |
| `customer_messages` | `channel`                    | string(10)                   | no   |                                                   | `email`, `sms`                                                                       |
| `customer_messages` | `contact_id`                 | foreignId -> `contacts.id`   | no   | index (`contact_id`, `id`); FK `restrictOnDelete` | Re-pointed on contact merge                                                          |
| `customer_messages` | `context_type`, `context_id` | string(100), bigint unsigned | yes  | index (`context_type`, `context_id`, `id`)        | Usually the deal                                                                     |
| `customer_messages` | `to_address`                 | string(255)                  | no   |                                                   | Email or E.164 number at send time                                                   |
| `customer_messages` | `subject`                    | string(255)                  | yes  |                                                   | Rendered                                                                             |
| `customer_messages` | `body`                       | mediumText                   | no   |                                                   | Rendered (for the timeline and resend)                                               |
| `customer_messages` | `status`                     | string(12)                   | no   | index (`status`, `id`)                            | `queued`, `sent`, `failed`, `skipped`                                                |
| `customer_messages` | `provider_message_id`        | string(191)                  | yes  |                                                   |                                                                                      |
| `customer_messages` | `error`                      | string(1000)                 | yes  |                                                   |                                                                                      |
| `customer_messages` | `sent_by`                    | foreignId -> `users.id`      | yes  | index; FK `restrictOnDelete`                      | Null when sent by automation                                                         |
| `customer_messages` | `sent_at`                    | datetime                     | yes  |                                                   |                                                                                      |
| `customer_messages` | timestamps                   |                              |      |                                                   |                                                                                      |

## Application structure

### Automation registry (TASK-0037)

Registered from each owning module's provider into
`App\Modules\Automation\Contracts\AutomationRegistry`:

| Kind              | Contract           | Declares                                                                                                                                                                                                                                 |
| ----------------- | ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Event trigger     | `Trigger`          | `key()`, `module()`, `event()` (event class), `subject(event): Model` alias + id, `anchors(): list<string>` (times a step may be relative to, for example `booking.starts_at`), `anchorTime(subject, anchor)`                            |
| Recurring trigger | `RecurringTrigger` | `key()`, `module()`, `nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable` (reads its settings), the subject is its own `automation_schedules` row (alias `automation.schedule`) and the anchor is the occurrence time |
| Condition         | `Condition`        | `key()`, `module()`, `paramRules()`, `passes(Model $subject, array $params, array $context): bool`                                                                                                                                       |
| Action            | `Action`           | `key()`, `module()`, `subjectTypes()`, `paramRules()`, `guard(subject, params, context): bool`, `handle(subject, params, ActionContext): void` (`ActionContext` carries the idempotency key and actor `system`)                          |

Automation listens generically to each registered trigger event (one queued
listener on the `automation` queue; Automation never imports producer
classes, DES-0001). Registry lookups and active rules per trigger are cached
under `automation:rules:{version}`; any rule change bumps the version after
commit.

**Rule evaluation** (`EvaluateTrigger`, queued):

1. Skip if the trigger's module is disabled.
2. Load active rules for the trigger key; for each rule check its
   conditions against the subject.
3. For each step: compute `due_at` from the offset (below); insert the
   `scheduled_actions` row with `insertOrIgnore` on `idempotency_key`
   (a re-delivered event creates nothing new).
4. Steps whose `due_at` is now or past are dispatched at once
   (`RunScheduledAction`); later steps wait for the sweep.

**Sweep** (`automation:sweep`, every minute, `withoutOverlapping()`,
`onOneServer()`):

1. Recurring triggers: for `automation_schedules` rows with
   `next_run_at <= now`, set `last_run_at` and the next occurrence in one
   conditional update (`WHERE next_run_at = <read value>`), then fire the
   trigger like an event.
2. Due steps: select up to 500 ids `WHERE status = 'pending' AND due_at <= now`
   ordered by `due_at`; claim each with `UPDATE ... SET status = 'queued',
   claimed_at = now WHERE id = ? AND status = 'pending'`; dispatch
   `RunScheduledAction` only when the update changed one row.
3. Reset rows stuck in `queued`/`running` for more than 15 minutes to
   `pending` (crashed worker); action idempotency (N4) makes the re-run safe.

**Running a step** (`RunScheduledAction`, `automation` queue, 3 tries,
backoff 1, 5, 15 minutes): claim `queued` -> `running`; skip with an outcome
if the rule is inactive, any involved module (trigger, condition, action) is
disabled, a condition fails or the guard fails; otherwise `handle()`. Write
one `automation_runs` row per attempt. After the last failed try: status
`failed`, event `AutomationRuleFailed`, notification
`automation.rule_failed` to holders of `automation.rule.update` (at most
once per rule per hour).

**Cancelling and re-planning** (public Actions):
`CancelScheduledActions(subject, ?ruleKey)` sets pending steps to
`cancelled`; `ReplanScheduledActions(subject, triggerKey)` cancels and
re-evaluates the trigger with the new anchor (for example a rescheduled
booking). Owning modules call them from their own listeners (Quotes on
`DealWon`/`DealLost`, Scheduling on `BookingCancelled`/`BookingRescheduled`,
Billing on `InvoicePaid`/`InvoiceVoided`). Deactivating a rule cancels its
pending steps; editing a rule affects only steps scheduled afterwards.

### Offsets, timezone and business days (TASK-0038)

```json
{ "value": 3, "unit": "days", "direction": "after", "anchor": "invoice.due_on", "at": "09:00", "business_days": false }
{ "value": { "setting": "leads.escalation.minutes" }, "unit": "minutes", "direction": "after", "anchor": "trigger" }
```

| Rule                  | Design                                                                                                                                                                                                                 |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Storage               | Every stored time is UTC (`app.timezone` stays `UTC`)                                                                                                                                                                  |
| Install timezone      | `platform.regional.timezone` (IANA); business days `platform.regional.business_days`                                                                                                                                   |
| Anchor                | `trigger` (event time) or a declared anchor; date-only anchors (`invoice.due_on`, `Y-m-d`) mean 00:00 local of that date                                                                                               |
| `minutes`, `hours`    | Elapsed time added to the UTC instant (2 hours before a 09:00 booking is always 2 real hours)                                                                                                                          |
| `days`, `weeks`       | Calendar arithmetic on the local date and wall-clock time, then converted to UTC (3 days after 10:00 is 10:00 local even across a DST change)                                                                          |
| `business_days`       | With `days`: count only business days; a result on a non-business day without `business_days` stays where it falls                                                                                                     |
| `at`                  | Optional local time of day applied after the day arithmetic (follow-up tasks "day 1 at 09:00")                                                                                                                         |
| DST gaps and overlaps | A local time that does not exist (spring forward) moves forward to the first valid minute; an ambiguous one (fall back) uses the first occurrence                                                                      |
| Past due              | A step whose computed time is already past when scheduled runs at once, unless it is a "before" step whose anchor has also passed (then `skipped_guard`, for example a 24 h reminder for a booking made 3 hours ahead) |
| Timezone change       | Pending steps keep their UTC time; recurring triggers recompute `next_run_at`                                                                                                                                          |

One helper, `App\Modules\Automation\Contracts\Clock` (implemented with
`CarbonImmutable` and the install timezone): `now()`, `toLocal()`,
`startOfLocalDay()`, `atLocalTime(date, 'HH:MM')`, `addBusinessDays()`,
`isBusinessDay()`, `localDayBounds(date)` (also used by the dashboard and
"My tasks"). Tests cover both DST boundaries of a southern- and a
northern-hemisphere timezone.

### Phase 1 triggers, actions and rules

| Owner          | Triggers (key -> event / anchors)                                                                  | Actions                                                                                                                                                                 |
| -------------- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Leads          | `leads.lead_captured` -> `LeadCaptured` (subject deal)                                             | `leads.escalate_response` (guard: `first_contacted_at` null, deal open, `escalated_at` null; alerts the team manager(s), reassigns when `leads.escalation.reassign`)    |
| Pipelines      | `pipelines.deal_won`, `pipelines.deal_lost`, `pipelines.deal_stage_changed`                        | -                                                                                                                                                                       |
| Activities     | `activities.daily_agenda` (recurring: `activities.agenda.send_at` on business days)                | `activities.create_task` (title, type, owner: deal owner, due offset), `activities.send_daily_agendas` (fans out one job per user with open tasks due today or overdue) |
| Communications | -                                                                                                  | `communications.send_customer_message` (template key; guard: template active, contact reachable)                                                                        |
| Quotes         | `quotes.quote_sent` (subject quote)                                                                | -                                                                                                                                                                       |
| Scheduling     | `scheduling.booking_created` (anchor `booking.starts_at`), recurring next-day job list (TASK-0011) | -                                                                                                                                                                       |
| Billing        | `billing.invoice_issued` (anchor `invoice.due_on`)                                                 | `billing.mark_overdue`, `billing.alert_accounts_overdue` (notification `billing.invoice_overdue`)                                                                       |

Conditions in Phase 1: `pipelines.deal_is_open`, `leads.is_new_deal`,
`leads.channel_is`, `communications.contact_reachable` (has an email, or a phone and an SMS adapter), `quotes.quote_is_open`,
`scheduling.booking_is_scheduled`, `billing.invoice_is_unpaid`. Every
condition and action above is built by its owning module's task. There
is no generic "notify" action: Automation and Notifications have no edge
to each other (DES-0001), so staff alerts inside rules are module actions
that call `NotifyUsers` (for example `billing.alert_accounts_overdue`).

Rules seeded by packs (DES-0006 `automation` section; the record key is the
rule key):

| Rule key                          | Pack                           | Trigger                      | Conditions                                       | Steps                                                                                                                                             |
| --------------------------------- | ------------------------------ | ---------------------------- | ------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `leads.acknowledge_new_lead`      | core                           | `leads.lead_captured`        | `leads.is_new_deal`                              | send `lead_acknowledgement` now                                                                                                                   |
| `leads.response_escalation`       | core                           | `leads.lead_captured`        | `leads.is_new_deal`                              | `leads.escalate_response` after `{setting: leads.escalation.minutes}` minutes (only when `leads.escalation.enabled`)                              |
| `activities.daily_agenda`         | core                           | `activities.daily_agenda`    | -                                                | `activities.send_daily_agendas` now                                                                                                               |
| `quotes.follow_up_tasks`          | mobile-service (generic: same) | `quotes.quote_sent`          | `quotes.quote_is_open`, `pipelines.deal_is_open` | create call task after 1, 3, 7 days at 09:00 (business days)                                                                                      |
| `scheduling.booking_confirmation` | mobile-service                 | `scheduling.booking_created` | `communications.contact_reachable`               | send `booking_confirmation` now                                                                                                                   |
| `scheduling.booking_reminders`    | mobile-service                 | `scheduling.booking_created` | `scheduling.booking_is_scheduled`                | send `booking_reminder_24h` 24 hours before, `booking_reminder_2h` 2 hours before `booking.starts_at`                                             |
| `billing.overdue_reminders`       | mobile-service (generic: same) | `billing.invoice_issued`     | `billing.invoice_is_unpaid`                      | `billing.mark_overdue` 1 day after due; send `invoice_overdue` and `billing.alert_accounts_overdue` 3, 7, 14 days after `invoice.due_on` at 09:00 |

Rules of modules that do not exist yet stay pending in the pack (DES-0006)
until their module ships them. Win-back (Phase 3) and lifecycle reminders
(Phase 3) are later rules on the same engine.

### Staff notifications (TASK-0033, TASK-0034, TASK-0036)

`App\Modules\Notifications\Contracts\NotificationTypeRegistry`:

| Field                  | Meaning                                                                             |
| ---------------------- | ----------------------------------------------------------------------------------- |
| `key`, `module`        | For example `leads.new_lead_assigned`                                               |
| `label`, `description` | Shown on the preferences page, grouped by module                                    |
| `channels`             | Channels the type supports (`database`, `mail`, `push`)                             |
| `defaults`             | Default on/off for `mail` and `push`                                                |
| `mandatory`            | Channels the user cannot turn off (for example mail for `platform.security_notice`) |

`Actions\NotifyUsers(string $typeKey, iterable $users, NotificationData $data, ?string $idempotencyKey)`:
filters deactivated users and users who cannot view the subject
(`RecordVisibility`), resolves channels from type defaults plus the user's
overrides, skips types of disabled modules, and sends one queued Laravel
notification (`notifications` queue, `afterCommit`). With an idempotency
key, a cache lock `notify:{key}` held for 24 hours prevents duplicates.

| Channel    | Implementation                                                                                                                                                  |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `database` | Laravel database channel; always on; title, body, URL, subject                                                                                                  |
| `mail`     | Laravel mail channel with the branded Markdown layout (brand name, logo, colours, from-name from DES-0002 settings)                                             |
| `push`     | Custom channel on `minishlink/web-push` (approved); VAPID keys in `.env` generated by `notifications:vapid` (TASK-0036); payload `{title, body, url, tag}` only |
| `sms`      | Phase 2 (#25): registered by Communications when a `MessageChannel` adapter exists; not offered in Phase 1                                                      |

Phase 1 types (registered by the owning module):

| Key                                   | Owner          | Recipients                                  | Default channels   |
| ------------------------------------- | -------------- | ------------------------------------------- | ------------------ |
| `leads.new_lead_assigned`             | Leads          | Assignee (#24)                              | in-app, mail, push |
| `leads.response_escalated`            | Leads          | Managers of the deal's team (#26)           | in-app, mail, push |
| `pipelines.deal_assigned`             | Pipelines      | New owner (manual reassignment)             | in-app, push       |
| `pipelines.deal_won`                  | Pipelines      | Team managers and `accounts` (#34)          | in-app, mail       |
| `activities.task_assigned`            | Activities     | Assignee when not the creator               | in-app, push       |
| `activities.daily_agenda`             | Activities     | Each user with tasks (#30)                  | mail only          |
| `quotes.quote_accepted`               | Quotes         | Deal owner and team managers (#42)          | in-app, mail, push |
| `billing.invoice_paid`                | Billing        | `accounts` (A2)                             | in-app, mail       |
| `billing.invoice_overdue`             | Billing        | `accounts` (#49)                            | in-app, mail       |
| `scheduling.next_day_jobs`            | Scheduling     | Each technician (TASK-0011)                 | mail, push         |
| `communications.mailbox_disconnected` | Communications | Mailbox owner                               | in-app, mail       |
| `integrations.connection_failed`      | Integrations   | Holders of `integrations.connection.update` | in-app, mail       |
| `automation.rule_failed`              | Automation     | Holders of `automation.rule.update`         | in-app, mail       |

"Team managers" = users holding the `manager` role who are members of the
deal's team or an ancestor team (Platform `Queries\TeamManagers`).

**Notification centre:** unread count as a shared Inertia prop computed on
each request from the `(notifiable, read_at)` index; list page with cursor
pagination; mark one / all read (`PATCH`). Preferences page lists types of
enabled modules the user can receive.

### Templates and merge fields (plan rows 71, 72)

| Piece                    | Design                                                                                                                                                                                                                                                                                                                                                                                                                        |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Template definitions     | Registered by the owning module in `Communications\Contracts\TemplateRegistry`: `key`, `label`, `module`, `channels` (`email`, `sms`), `namespaces` available (for example `brand`, `contact`, `deal`, `booking`). Content is data in `message_templates`, seeded by packs                                                                                                                                                    |
| Merge-field providers    | `MergeFieldProviderRegistry`: a provider declares a namespace, its fields (`key`, `label`, `type`, `sample`), and `values(Model $record, Clock): array`. Communications provides `brand.*` (settings) and `contact.*`; Leads provides `deal.*` and `lead.*` (Pipelines has no edge to Communications, DES-0001); Quotes `quote.*` (including `quote.accept_url`), Scheduling `booking.*`, Billing `invoice.*` and `payment.*` |
| Syntax                   | `{{ namespace.field }}` and `{{ namespace.field \| "fallback" }}`; nothing else (no loops, conditions or code)                                                                                                                                                                                                                                                                                                                |
| Validation on save (#53) | Parse the subject and body; reject unknown namespaces for that template key, unknown fields and malformed tags with the exact tag in the error                                                                                                                                                                                                                                                                                |
| Rendering                | Values formatted by type in the install locale and timezone (dates, money); values HTML-escaped for email; email Markdown rendered with `Str::markdown` (HTML input escaped) inside the branded mail layout; SMS plain text with a segment counter in the editor                                                                                                                                                              |
| Preview                  | Renders with provider `sample` values, or with a chosen real record the editor can view                                                                                                                                                                                                                                                                                                                                       |
| Seeding                  | Pack `templates` section: items `{key, channel, name, subject, body}`; record key `<key>:<channel>`; created only when missing (DES-0006)                                                                                                                                                                                                                                                                                     |
| Permissions              | `communications.template.update` (admin), audited                                                                                                                                                                                                                                                                                                                                                                             |

**Sending** (`Actions\SendCustomerMessage(templateKey, Contact, context, ?idempotencyKey, ?User sender)`):

1. Returns the existing `customer_messages` row when the idempotency key
   was used before.
2. Channel choice: email when the template has an active email variant and
   the contact has an email; additionally SMS when an active SMS variant
   exists, a `MessageChannel` adapter is connected and the contact has
   `phone_e164`. Without an email address, SMS alone when available. With
   no reachable channel: row `skipped`, timeline entry "not sent: no email
   address".
3. Renders, stores `queued` rows, records the timeline entry
   (`communications.email_sent`, counts as contact only when sent by a
   user), dispatches sending (mail on `notifications`, SMS through the
   adapter on `integrations`), and updates `sent`/`failed`.

### Queues and scheduler

| Queue           | Work                                                                                           |
| --------------- | ---------------------------------------------------------------------------------------------- |
| `webhooks`      | Inbound provider calls (`ProcessWebhookCall`, DES-0004)                                        |
| `notifications` | Staff notifications (all channels), daily agenda emails, customer emails                       |
| `default`       | Lead submission processing (DES-0007), quick listeners, PDF rendering for user-triggered sends |
| `automation`    | `EvaluateTrigger`, `RunScheduledAction`, agenda fan-out                                        |
| `integrations`  | Outbound provider calls: SMS adapter, mailbox sync, Meta lead fetch, Stripe calls (DES-0004)   |
| `imports`       | CSV imports, large `crm:upgrade` back-fills (DES-0006)                                         |
| `reports`       | Queued CSV exports, heavy report queries                                                       |

- **S1:** one worker (supervisor/systemd) `queue:work --queue=webhooks,notifications,default,automation,integrations,imports,reports --sleep=1 --tries=3 --max-time=3600`;
  `--sleep=1` keeps the new-lead alert within 10 s (p95, #24). **S2+:**
  one or more workers per queue (ADR-0004 section 6).
- Every job sets its queue explicitly; listeners and notifications use
  `afterCommit`.

Scheduler entries (one cron `schedule:run` per minute; registered by module
providers):

| Command                                                             | Owner          | Frequency                         |
| ------------------------------------------------------------------- | -------------- | --------------------------------- |
| `automation:sweep`                                                  | Automation     | every minute, without overlapping |
| `model:prune` (runs, notifications, submissions, scheduled actions) | each module    | daily 03:00 install time          |
| `communications:sync-mailboxes`                                     | Communications | every 2 minutes (plan row 92)     |
| `queue:prune-failed --hours=720`                                    | Platform       | daily                             |
| `platform:prune-exports`                                            | Platform       | daily (DES-0007 7-day expiry)     |

### Admin and permissions

| Permission                       | Grants                                                                                                                                              |
| -------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `automation.rule.update`         | Admin page `/admin/automation/rules`: list, activate/deactivate, edit step offsets and parameters (validated by the action's `paramRules`), audited |
| `automation.run.view`            | Run log and pending steps per rule and per record (also a "Scheduled" panel on the deal page through the panel registry)                            |
| `communications.template.update` | Template library and editor with preview                                                                                                            |
| (none)                           | Users manage their own notification preferences and push devices                                                                                    |

Default grants: `admin` all three; `manager` `automation.run.view`.

## Request / data flow

```mermaid
sequenceDiagram
  participant Q as Quotes (SendQuote)
  participant E as EvaluateTrigger (automation queue)
  participant DB as scheduled_actions
  participant S as automation:sweep (cron)
  participant R as RunScheduledAction
  participant A as Activities create_task
  Q-->>E: QuoteSent (after commit)
  E->>DB: insertOrIgnore 3 steps (day 1, 3, 7 at 09:00 local -> UTC)
  Note over Q,DB: Deal won -> Quotes listener -> CancelScheduledActions(quote)
  S->>DB: claim due pending rows
  S-->>R: dispatch (automation queue)
  R->>R: rule active? modules enabled? conditions + guard
  R->>A: handle (origin = quotes.follow_up_tasks, origin_ref = idempotency key)
  R->>DB: done + automation_runs row
```

## Authorization & tenancy

- Single-brand install (ADR-0004); one install timezone.
- Automation runs as actor `system`; effects are audited by the Actions it
  calls with `actor_label` = rule key.
- Staff notifications are sent only to users who can view the subject at
  send time; the notification link re-checks access when opened.
- Disabled modules: their triggers, conditions, actions, notification types,
  templates and merge-field namespaces are skipped or hidden (ADR-0009
  section 5); pending steps of a disabled module are skipped when due, not
  kept.

## Performance & scale

| Concern      | Design                                                                                                                                     |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Sweep        | One query on (`status`, `due_at`) per minute, at most 500 claims per run; the next sweep takes the rest                                    |
| Volume       | S1 estimate: under 50 steps per new deal lifetime; `scheduled_actions` and `automation_runs` pruned after 90 days                          |
| Agenda       | Fan-out job per user on `notifications`; one indexed query per user on `tasks (owner_id, status, due_at)`                                  |
| Alerts       | Capture -> `LeadCaptured` -> listener -> notification: three queue hops with `--sleep=1`, within the 10 s budget (#24); TASK-0033 measures |
| Unread count | Index (`notifiable_type`, `notifiable_id`, `read_at`, `created_at`); cached per user for 30 s if profiling shows need                      |
| S2/S3        | Redis queue and locks (`onOneServer` and the notify lock need a shared cache); dedicated `automation` and `notifications` workers          |

## Open questions

- **Quiet hours for customer messages.** A 2-hour reminder for a 07:00
  booking is sent at 05:00. Recommendation: add an optional "not before /
  not after" local window per rule step in a later minor release; Phase 1
  sends at the computed time (email only).
- **Daily agenda time per user** (instead of one install-wide time) is not
  required by the SOW; deferred.

## Amendment 2026-12-17: Rule-failed alert and housekeeping time zone

**Status:** decided by `software-architect` on 2026-12-17 to resolve
[REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md)
finding 2 and
[REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md)
finding 6. Neither changes what a client sees against this approved
design. The alert's recipients are the ones already listed, and pruning
times are not visible to users. The text above is unchanged; where it
differs, this section wins.

### The `automation.rule_failed` alert

Replaces "notification `automation.rule_failed` to holders of
`automation.rule.update` (at most once per rule per hour)" under "Running
a step", and the matching row of the Phase 1 types table. The dependency
it needs is in
[DES-0001, amendment 2026-12-17](DES-0001-module-map-phase-1.md#amendment-2026-12-17-automation-sends-its-own-failure-alert).

| Piece      | Design                                                                                                                                                                                                                                                                                                                                                                        |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Type       | Registered by Automation in its provider: `automation.rule_failed`, module `automation`, label "Automation rule failed", channels `database` and `mail`, mail on by default, no mandatory channel                                                                                                                                                                             |
| Sender     | `App\Modules\Automation\Listeners\NotifyRuleFailed` on `AutomationRuleFailed`: queued on `automation`, `afterCommit`. It loads the rule and the run by id, and does nothing if the rule no longer exists                                                                                                                                                                      |
| Recipients | **Active holders of `automation.rule.update`**: users with a role that grants it, plus every active Owner (an active Owner holds everything, DES-0003), from Platform `Queries\PermissionHolders`. With the default roles: Owners and Admins. Holders of only `automation.run.view` (Managers by default) are not included: they can read the run log but cannot fix the rule |
| Content    | Title "Automation rule failed: {rule name}". Body: the step's action label, the record type and id, and that it failed after its last try. The URL is the rules admin page once it exists, otherwise none. **No exception message**: it can contain SQL and values (REV-0011 finding 7), so it stays in the run log                                                           |
| Subject    | None. Recipients are chosen by permission, and `AutomationRule` has no `view` policy. With the rule as subject, `NotifyUsers`' fail-closed subject check would leave only the Owner                                                                                                                                                                                           |
| Throttle   | Idempotency key `rule:{rule id}:{UTC hour as YmdH}`. `NotifyUsers` holds the lock `notify:{type}:{key}` for 24 hours (REV-0010 finding 4), so each rule sends at most one alert per UTC clock hour. Two alerts can arrive minutes apart across an hour boundary; that is accepted. Every failure is still in the run log                                                      |

### Housekeeping schedule time zone

Replaces "daily 03:00 install time" in the scheduler table with **"daily
03:00 UTC"**.

**Rule.** Entries in Laravel's scheduler run on UTC times (`app.timezone`,
which stays `UTC`). Housekeeping entries are `model:prune`,
`queue:prune-failed` and `platform:prune-exports`. Work that users see at a
local time (daily agenda, reminders, recurring triggers) is never a
scheduler entry with a time zone. Automation plans it into UTC `due_at` /
`next_run_at` with `Clock`, and `automation:sweep` runs it every minute.

| Option                                      | Verdict                                                                                                                                                                                                                                                                                                                                          |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **UTC** (the code today)                    | **Chosen.** Users never see when pruning runs. It matches the existing Platform entries. Building the schedule reads no settings, so it also works before `crm:install` has created the settings table. A timezone change needs no reload. Notifications needs no `Clock`, which would now be a dependency cycle (DES-0001 amendment 2026-12-17) |
| Install time (`platform.regional.timezone`) | Rejected: every `schedule:run` would read settings, it needs a fallback when settings are missing, and it gains nothing a user notices                                                                                                                                                                                                           |

Cost: on installs far from UTC, pruning can run during business hours.
At S1-S2 volumes, `model:prune` deletes in chunks of 1,000 rows and
finishes in seconds. Revisit at S3 only if monitoring shows it.

### Code changes

| File                                                                   | Change                                                                                                                       | Who and when                                                                                     |
| ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Automation and Platform files listed in DES-0001's amendment           | Type, listener, `PermissionHolders`, dependency                                                                              | `backend-developer` and `tester`, REV-0011 finding 2 follow-up, before the first rule ships (M1) |
| `app/Modules/Notifications/Providers/NotificationsServiceProvider.php` | None. `dailyAt('03:00')` in UTC is correct; optionally say "03:00 UTC (DES-0008 amendment 2026-12-17)" in a comment          | -                                                                                                |
| TASK-0038 (Automation prune of runs and scheduled actions)             | Register its `model:prune` at `dailyAt('03:00')` UTC too. The REV-0010 finding 6 work moved to TASK-0038 is no longer needed | `backend-developer`, TASK-0038                                                                   |
