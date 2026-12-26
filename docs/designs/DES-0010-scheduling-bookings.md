---
id: DES-0010
title: Scheduling - technicians, business hours, booking windows, bookings and the calendar
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-11
updated: 2026-12-26
related:
    [
        TASK-0011,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0006,
        DES-0007,
        DES-0008,
        DES-0009,
        ADR-0004,
        ADR-0007,
        ADR-0009,
    ]
amended_by:
    [
        TASK-0118,
        TASK-0128,
        TASK-0129,
        TASK-0130,
        TASK-0131,
        TASK-0132,
        TASK-0133,
    ]
superseded_by:
tags: [scheduling, bookings, calendar, technicians, reminders]
---

# DES-0010: Scheduling - technicians, business hours, booking windows, bookings and the calendar

> **Amended 2026-12-26 by [TASK-0118](../tasks/TASK-0118-scheduling-schema.md) and
> [TASK-0128](../tasks/TASK-0128-technicians-hours-windows.md) to
> [TASK-0133](../tasks/TASK-0133-booking-messages-reminders.md) (built):**
>
> - The default business hours are Monday to Friday 09:00 to 17:00. They do not
>   follow the business days of the regional settings.
> - Booking and moving a job are pages (`scheduling/book`, `scheduling/move`), not
>   a dialog: the free times of a week need the room. A free window in the
>   calendar opens a small dialog for the time and the deal and goes on there.
> - The server writes every date and time in the timezone of the business, so
>   `date-fns` and `@date-fns/tz` are not needed.
> - The list for technicians is made every evening for the next day, not only
>   before open days, because a job can stand on a day that was closed later.
> - The customer gets a message about a move only when the time changed, and none
>   about a cancelled job whose time had passed.
> - Completing a job stops its reminders too.
> - `job_completed` is offered as invoice trigger while Scheduling is switched on.
>   It works for open and for won deals.
> - The role field technician lost the default permission to see own deals (B5).

## Context & goals

Designs the optional Scheduling module for
[TASK-0011](../tasks/TASK-0011-design-scheduling-bookings.md) (plan row #9;
SOW #31, #43, #58; gates plan rows 99-101):

- technician resources, business hours, booking windows and conflict
  rules;
- bookings linked to deals, cancel and reschedule (with reminder effects),
  and the job-completed Action that can trigger invoicing;
- calendar queries by day, week and technician, with `own` visibility for
  field technicians.

Fixed by earlier designs: Scheduling may depend on Platform, Automation,
Notifications, Contacts, Activities, Communications, Pipelines (H, E) and
Leads ([DES-0001](DES-0001-module-map-phase-1.md) matrix); it cannot
depend on Quotes or Billing. Deals, contacts, visibility and the timeline
come from [DES-0007](DES-0007-crm-core-domain-schema.md); reminders,
templates, the install `Clock` and idempotency from
[DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md);
pack timings from [DES-0006](DES-0006-install-upgrade-pack-format.md)
(business hours 07:00-18:00, Mon-Sat, 2-hour windows).

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                            | Why                                                                                                                                                                                                                                          |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| B1  | **A technician is a user** with a `technicians` row (colour, order, active). `bookings.technician_id` references `users.id` directly.                                                                                                                                                               | Field technicians sign in; `own` visibility can use the column directly (DES-0003 owner columns).                                                                                                                                            |
| B2  | **Booking windows are a fixed daily grid**: from each day's opening time, consecutive windows of `length_minutes` (default 120) until closing. A booking covers 1 to `max_windows_per_booking` consecutive windows on one day.                                                                      | Matches "2-hour windows" (#58); a customer is told a window, not an exact minute; longer jobs still fit.                                                                                                                                     |
| B3  | **A technician is required on every booking in Phase 1**; dispatch of unassigned jobs is Phase 2 (#59).                                                                                                                                                                                             | The calendar is by technician and conflicts are per technician.                                                                                                                                                                              |
| B4  | **Conflict rule: per technician and window, at most `capacity_per_technician` scheduled bookings (default 1)**, and never inside a technician block, a closed date or outside business hours. Checked under a lock on the technician's `technicians` row.                                           | No double booking even with two users booking the same window at once.                                                                                                                                                                       |
| B5  | **Field technicians see job details through the booking, not through the deal.** The booking page shows the contact's name, phone and service address, the job notes, the deal title and the deal's custom fields, read-only. Technicians get no `pipelines.deal.view` permission.                  | Pipelines cannot depend on Scheduling, so a "deals of my bookings" visibility rule would need a new contract; the booking already carries what the job needs. Replaces DES-0007's note that Scheduling adds deal visibility for technicians. |
| B6  | **Bookings are never deleted; they are cancelled**, and completed bookings are final.                                                                                                                                                                                                               | Referenced by reminders, timeline, audit and invoices.                                                                                                                                                                                       |
| B7  | **Reminders follow DES-0008**: reminder steps are anchored on `booking.starts_at`; reschedule re-plans only steps anchored on `booking.starts_at` (the confirmation, anchored on the trigger, is not repeated); cancel cancels pending steps; the run-time guard checks status and the anchor time. | Exactly-once reminders that follow the latest time (#31).                                                                                                                                                                                    |
| B8  | **Job completed** (`CompleteJob`) is the only way to complete a booking; it publishes `JobCompleted`, which Billing consumes for the "job completed" invoice trigger (TASK-0009).                                                                                                                   | One event drives the stage move and the invoice trigger; Scheduling never calls Billing (matrix).                                                                                                                                            |
| B9  | **Calendar data is loaded per visible range** (day or week) through an Inertia partial reload; bookings the user cannot view appear as anonymous "busy" blocks for users who can create bookings.                                                                                                   | Users booking a window must see availability without seeing other agents' customers.                                                                                                                                                         |

## Domain model

```mermaid
erDiagram
    USER ||--o| TECHNICIAN : "is bookable as"
    USER ||--o{ TECHNICIAN_BLOCK : "unavailable"
    USER ||--o{ BOOKING : "assigned (technician_id)"
    DEAL ||--o{ BOOKING : "scheduled for"
    CONTACT ||--o{ BOOKING : "customer"
    USER ||--o{ BOOKING : "owns (owner_id, from deal)"
    TEAM ||--o{ BOOKING : "scopes (team_id)"
```

### Booking lifecycle

```mermaid
stateDiagram-v2
    [*] --> Scheduled: CreateBooking (deal open, free window)
    Scheduled --> Scheduled: RescheduleBooking (new window and/or technician)
    Scheduled --> Completed: CompleteJob
    Scheduled --> Cancelled: CancelBooking / DealLost / DealDeleted
    Completed --> [*]
    Cancelled --> [*]
```

| Transition   | Action (Scheduling)                                                           | Rules                                                                                                                                                                                        | Effects                                                                                                                                                                                                                                                                                                   |
| ------------ | ----------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| create       | `CreateBooking(deal, technician, date, firstWindow, windows, address, notes)` | `scheduling.booking.create` + view access to the deal; deal open; active technician; window grid, hours, closed dates, blocks and capacity (B4); not in the past; `lead_time_minutes` notice | Copies contact, owner, team from the deal; address defaults from the deal's lead attribution / contact; `AdvanceDealToPurpose(deal, 'scheduling.booked')`; timeline `scheduling.booked`; notification `scheduling.booking_assigned` to the technician; `BookingCreated` (confirmation and reminder rules) |
| reschedule   | `RescheduleBooking(booking, technician, date, firstWindow, windows)`          | `scheduling.booking.update` on the booking; status scheduled; same checks excluding the booking itself                                                                                       | `reschedule_count + 1`; timeline with old and new times; `ReplanScheduledActions(booking, 'scheduling.booking_created')` re-plans reminders (B7); notification to the old and new technician; `BookingRescheduled`                                                                                        |
| cancel       | `CancelBooking(booking, reason)`                                              | `scheduling.booking.update`; status scheduled                                                                                                                                                | `CancelScheduledActions(booking)`; timeline; notification to the technician; `BookingCancelled`. The deal's stage does not move back                                                                                                                                                                      |
| complete     | `CompleteJob(booking, note)`                                                  | `scheduling.booking.complete` on the booking; status scheduled; from the booking's local date onwards; idempotent (a second call is a no-op)                                                 | `completed_at`, `completed_by`, note; `AdvanceDealToPurpose(deal, 'scheduling.job_completed')`; timeline `scheduling.job_completed` (counts as contact); `JobCompleted` (Billing invoice trigger)                                                                                                         |
| deal lost    | Listener on `DealLost`                                                        | -                                                                                                                                                                                            | Cancels the deal's scheduled bookings with reason `deal_lost` (same effects as cancel, actor `system`)                                                                                                                                                                                                    |
| deal deleted | Listener on `DealDeleted` (Pipelines, deal soft-deleted)                      | -                                                                                                                                                                                            | Cancels the deal's scheduled bookings with reason `deal_deleted` (same effects as cancel, including `CancelScheduledActions`; actor `system`)                                                                                                                                                             |

## Database schema

> **2026-12-11 - database-engineer - schema reviewed:** confirmed the
> architect's draft (DES-0003/0005/0007 conventions; cancel instead of
> delete). Non-behavioural corrections: the overlap query's lower bound is
> a fixed one day (bookings never span days, B2) instead of the current
> `max_windows_per_booking` setting, which may have been larger when older
> bookings were made; the overlap, capacity and block checks run as
> **locking reads**, because under MySQL's REPEATABLE READ a plain `SELECT`
> after the technician lock can read a snapshot taken earlier in the
> transaction and miss a competing booking; reschedules to another
> technician lock both technician rows in `user_id` order; the `status`
> index ends with `id`; added notes on SQLite, the reminder anchor
> comparison, calendar and block range queries and key sizes. Migrations:
> `app/Modules/Scheduling/Database/Migrations` (plan row 99).
>
> **2026-12-11 - software-architect - user decisions applied:** the user
> approved the recommended answer to the review question on deleted deals
> (now resolved): Pipelines publishes `DealDeleted` when a deal is
> soft-deleted, and Scheduling cancels that deal's scheduled bookings with
> actor `system` and reason `deal_deleted`, cancelling pending reminders
> through `CancelScheduledActions` (DES-0008), exactly as for a lost deal.
> No schema change.

| Table               | Column                           | Type                       | Null | Index / FK                                                            | Notes                                                                                           |
| ------------------- | -------------------------------- | -------------------------- | ---- | --------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `technicians`       | `id`                             | bigint unsigned increment  | no   | PK                                                                    |                                                                                                 |
| `technicians`       | `user_id`                        | foreignId -> `users.id`    | no   | unique; FK `restrictOnDelete`                                         | One row per bookable user; the row is the lock target for B4                                    |
| `technicians`       | `colour`                         | string(7)                  | yes  |                                                                       | `#RRGGBB` on the calendar                                                                       |
| `technicians`       | `position`                       | unsigned integer           | no   |                                                                       | `default(0)`; calendar row order                                                                |
| `technicians`       | `is_active`                      | boolean                    | no   |                                                                       | `default(true)`; inactive technicians cannot get new bookings; a deactivated user is inactive   |
| `technicians`       | timestamps                       |                            |      |                                                                       |                                                                                                 |
| `technician_blocks` | `id`                             | bigint unsigned increment  | no   | PK                                                                    | Leave, training, vehicle service                                                                |
| `technician_blocks` | `user_id`                        | foreignId -> `users.id`    | no   | index (`user_id`, `starts_at`); FK `restrictOnDelete`                 |                                                                                                 |
| `technician_blocks` | `starts_at`, `ends_at`           | datetime                   | no   |                                                                       | UTC                                                                                             |
| `technician_blocks` | `reason`                         | string(255)                | yes  |                                                                       |                                                                                                 |
| `technician_blocks` | `created_by`                     | foreignId -> `users.id`    | yes  | index; FK `restrictOnDelete`                                          |                                                                                                 |
| `technician_blocks` | timestamps                       |                            |      |                                                                       | Blocks are configuration and may be deleted (audited)                                           |
| `bookings`          | `id`                             | bigint unsigned increment  | no   | PK                                                                    |                                                                                                 |
| `bookings`          | `deal_id`                        | foreignId -> `deals.id`    | no   | index (`deal_id`, `status`); FK `restrictOnDelete`                    |                                                                                                 |
| `bookings`          | `contact_id`                     | foreignId -> `contacts.id` | no   | index; FK `restrictOnDelete`                                          | Re-pointed on contact merge                                                                     |
| `bookings`          | `technician_id`                  | foreignId -> `users.id`    | no   | index (`technician_id`, `status`, `starts_at`); FK `restrictOnDelete` | Conflict check and technician calendar; an "own" column (B1)                                    |
| `bookings`          | `owner_id`                       | foreignId -> `users.id`    | yes  | index (`owner_id`, `starts_at`, `id`); FK `restrictOnDelete`          | Copied from the deal; follows `DealOwnerChanged` while scheduled                                |
| `bookings`          | `team_id`                        | foreignId -> `teams.id`    | yes  | index (`team_id`, `starts_at`, `id`); FK `restrictOnDelete`           |                                                                                                 |
| `bookings`          | `status`                         | string(12)                 | no   | index (`status`, `starts_at`, `id`)                                   | `BookingStatus`: `scheduled`, `completed`, `cancelled`; digest and "scheduled but past" queries |
| `bookings`          | `starts_at`, `ends_at`           | datetime                   | no   | index (`starts_at`, `id`)                                             | UTC; window boundaries                                                                          |
| `bookings`          | `local_date`                     | date                       | no   |                                                                       | `Y-m-d` in the install timezone at booking time; display and "from the booking day" rule        |
| `bookings`          | `address_line1`, `address_line2` | string(255)                | yes  |                                                                       | Service address (defaults from the lead attribution or contact)                                 |
| `bookings`          | `locality`                       | string(100)                | yes  |                                                                       |                                                                                                 |
| `bookings`          | `postcode`                       | string(20)                 | yes  |                                                                       |                                                                                                 |
| `bookings`          | `notes`                          | text                       | yes  |                                                                       | Job notes for the technician                                                                    |
| `bookings`          | `completion_note`                | text                       | yes  |                                                                       |                                                                                                 |
| `bookings`          | `completed_at`, `cancelled_at`   | datetime                   | yes  |                                                                       |                                                                                                 |
| `bookings`          | `completed_by`, `cancelled_by`   | foreignId -> `users.id`    | yes  | index each; FK `restrictOnDelete`                                     | Null when done by the system                                                                    |
| `bookings`          | `cancel_reason`                  | string(255)                | yes  |                                                                       | Free text, `deal_lost` or `deal_deleted`                                                        |
| `bookings`          | `reschedule_count`               | unsigned smallint          | no   |                                                                       | `default(0)`                                                                                    |
| `bookings`          | `created_by`                     | foreignId -> `users.id`    | yes  | index; FK `restrictOnDelete`                                          |                                                                                                 |
| `bookings`          | timestamps                       |                            |      |                                                                       | No soft delete (B6)                                                                             |

**Overlap query** (B4), inside the transaction after locking the
technician row: `technician_id = ? AND status = 'scheduled' AND starts_at <
:end AND starts_at >= :start - 1 day AND ends_at > :start`. The lower bound
on `starts_at` is a fixed one day because bookings never span days (B2); it
must not be derived from the current `max_windows_per_booking`, which may
have been larger when older bookings were made. It keeps the query a range
scan on (`technician_id`, `status`, `starts_at`). Blocks use the same
pattern on (`user_id`, `starts_at`) with the 31-day maximum block length,
enforced when a block is saved.

**Locking and isolation** (database-engineer review):

| Topic                 | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Lock target           | `SELECT ... FROM technicians WHERE user_id = ? FOR UPDATE` locks one record through the unique `user_id` index. Every Action that creates, reschedules or re-activates a booking for that technician takes it first.                                                                                                                                                                                                                                                                            |
| Locking reads         | MySQL runs transactions in REPEATABLE READ: a plain `SELECT` reads the snapshot created by the transaction's **first** read, which may come before the technician lock (for example loading the deal). A competing booking committed in between would then be invisible and the window double-booked. So the overlap count and the block check use `lockForUpdate()` as well (locking reads always see the latest committed rows); the gap locks they take are on this technician's range only. |
| Two technicians       | A reschedule to another technician locks both `technicians` rows in ascending `user_id` order, so two crossing reschedules cannot deadlock. The transaction uses `DB::transaction(..., attempts: 3)` for any remaining deadlock.                                                                                                                                                                                                                                                                |
| Lock order and length | Technician rows first, then the booking and deal updates; notifications, timeline fan-out and reminder planning run after commit. The lock is held for a few short queries.                                                                                                                                                                                                                                                                                                                     |
| SQLite (dev, tests)   | `lockForUpdate()` is a no-op and SQLite allows one writer: a concurrent booking waits for the busy timeout or fails with "database is locked", never double-books. Concurrency tests (two parallel bookings of one window) run on MySQL only (plan row 99/108).                                                                                                                                                                                                                                 |

**Query notes:**

- **Calendar:** day and week views filter `starts_at` in the UTC bounds of
  the local range (bookings never span days, so `starts_at` alone is
  enough). `all` scope uses (`starts_at`, `id`); `own` uses the `owner_id`
  index or (`technician_id`, `status`, `starts_at`) with
  `status IN ('scheduled', 'completed')`; `team` uses (`team_id`,
  `starts_at`, `id`). Busy blocks reuse the same range.
- **Blocks on the calendar:** `user_id IN (shown technicians) AND starts_at
  < :end AND starts_at >= :start - 31 days AND ends_at > :start` on
  (`user_id`, `starts_at`).
- **Reminder guard (B7):** the anchor stored in the step context and
  `bookings.starts_at` are both UTC with whole seconds (`datetime`), so the
  guard compares them as UTC instants (Carbon equality), never as
  formatted local strings.
- **Key sizes:** all keys are integers, dates and `status`; the widest is
  (`technician_id`, `status`, `starts_at`) at 61 bytes.

**Morph aliases:** `scheduling.booking`, `scheduling.technician`,
`scheduling.technician_block`.

## Application structure

### Settings (DES-0002 format)

| Group                          | Fields (defaults; the mobile-service pack values from DES-0006 in brackets)                                                                                                                  |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `scheduling.hours`             | Per weekday 1-7: `open` and `close` local times or closed (defaults: `platform.regional.business_days` 09:00-17:00 [Mon-Sat 07:00-18:00])                                                    |
| `scheduling.windows`           | `length_minutes` (120 [120]), `capacity_per_technician` (1), `max_windows_per_booking` (4), `lead_time_minutes` (60), `closed_dates` (list of `Y-m-d`, public holidays entered by the admin) |
| `scheduling.technician_digest` | `enabled` (true), `send_at` ("17:00")                                                                                                                                                        |

If `close - open` is not a multiple of the window length, the last window
ends at closing time (shorter). Changing hours or windows affects only new
bookings; existing bookings keep their times.

### Availability (`Queries\FreeWindows`)

`FreeWindows(from, to, ?technicianIds): list<{date, window_start, window_end, technician_id, remaining}>`:
build the window grid per local date (install `Clock`, DES-0008), skip
closed weekdays and `closed_dates`, subtract technician blocks and count
scheduled bookings per window and technician (one range query per call,
grouped in PHP). DST is handled by generating windows from local wall-clock
times and converting each boundary to UTC; business hours do not normally
include the 02:00-03:00 transition hour, and a window that would not exist
locally is dropped.

### Calendar (`Queries\CalendarRange`)

| View            | Query                                                                                                                                                                                     |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Day / week      | Bookings with `starts_at` in the UTC bounds of the local range (`Clock::localDayBounds`), status scheduled or completed (cancelled toggle), `visibleTo($user, 'scheduling.booking.view')` |
| By technician   | Same, filtered or grouped by `technician_id`; rows ordered by `technicians.position`                                                                                                      |
| Busy blocks     | For users with `scheduling.booking.create`: the same range without `visibleTo`, returning only `technician_id`, `starts_at`, `ends_at` for bookings they cannot view (B9)                 |
| Technician list | `GET /scheduling/my-jobs`: the technician's scheduled bookings for today and the next 7 days                                                                                              |

Route `GET /scheduling/calendar?view=week&date=2026-12-14&technicians[]=…`
(page `scheduling/calendar`); navigation uses an Inertia partial reload of
`bookings`, `busy` and `windows` only. Creating a booking opens a dialog
from a deal (deal page button) or from a free window (deal picker, open
deals visible to the user). Frontend uses the approved `date-fns` and
`@date-fns/tz`; no calendar package.

### Visibility and permissions

`Booking` implements `HasVisibility` with owner columns
`['owner_id', 'technician_id']` and team column `team_id` (DES-0003).

| Permission                               | Grants                                                |
| ---------------------------------------- | ----------------------------------------------------- |
| `scheduling.booking.view.{own,team,all}` | Calendar, booking page                                |
| `scheduling.booking.create`              | Create from a deal the user can view; see busy blocks |
| `scheduling.booking.update.{s}`          | Reschedule, cancel, edit notes and address            |
| `scheduling.booking.complete.{s}`        | `CompleteJob`                                         |
| `scheduling.technician.update`           | Technicians, blocks                                   |
| `scheduling.settings.update`             | Hours, windows, closed dates, digest                  |

Default grants (DES-0003 roles): `field_technician` view and complete
`.own` (their own jobs, through `technician_id`); `agent` view and update
`.own`, create; `manager` `.team` for all booking abilities plus
technician update; `admin` everything; `accounts` view `.all`.

### Reminders, notices and notifications

| Item                                                  | Design                                                                                                                                                                                                                                                                                                                           |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Triggers                                              | `scheduling.booking_created` (anchor `booking.starts_at`), `scheduling.booking_rescheduled`, `scheduling.booking_cancelled`, recurring `scheduling.next_day_jobs` (daily at `scheduling.technician_digest.send_at` on the day before each open day)                                                                              |
| Conditions / actions                                  | `scheduling.booking_is_scheduled` (condition); `scheduling.send_next_day_jobs` (action: one `scheduling.next_day_jobs` notification per technician with bookings on the next open day)                                                                                                                                           |
| Reminder guard                                        | The booking is `scheduled` and its `starts_at` equals the anchor stored in the step's context (a rescheduled booking's old steps skip even if a cancellation was missed)                                                                                                                                                         |
| Rules (DES-0008, pack)                                | `scheduling.booking_confirmation`, `scheduling.booking_reminders` (24 h and 2 h before) as in DES-0008; new in the mobile-service pack: `scheduling.booking_rescheduled_notice` and `scheduling.booking_cancelled_notice` (send templates `booking_rescheduled`, `booking_cancelled`), and `scheduling.technician_next_day_jobs` |
| Merge fields (`booking.*`)                            | `date` (local, long format), `window` ("9:00 am - 11:00 am"), `technician_first_name`, `address` (job notes are internal and not offered)                                                                                                                                                                                        |
| Notification types                                    | `scheduling.booking_assigned` (technician; in-app, push), `scheduling.booking_changed` (technician; in-app, push), `scheduling.next_day_jobs` (DES-0008; mail, push)                                                                                                                                                             |
| Timeline (context = deal)                             | `scheduling.booked`, `scheduling.rescheduled`, `scheduling.cancelled`, `scheduling.job_completed`                                                                                                                                                                                                                                |
| Stage purposes (registered in `StagePurposeRegistry`) | `scheduling.booked`, `scheduling.job_completed` (mapped in the mobile-service pack to Booked and Job Completed, DES-0006)                                                                                                                                                                                                        |

### Events and listeners

| Publishes                                                                                                             | Listens                                                                                                                                     |
| --------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `BookingCreated`, `BookingRescheduled(bookingId, oldStartsAt)`, `BookingCancelled`, `JobCompleted(bookingId, dealId)` | `DealLost` and `DealDeleted` (cancel bookings), `DealOwnerChanged` (owner/team of scheduled bookings), `ContactsMerged` (merge participant) |

Billing (TASK-0009) listens to `JobCompleted` for the "job completed"
invoice trigger; when Scheduling is disabled, that trigger option is
unavailable in Billing's settings (guarded dependency).

## Request / data flow

```mermaid
sequenceDiagram
  participant U as Agent
  participant S as Scheduling CreateBooking
  participant DB as MySQL
  participant P as Pipelines
  participant A as Automation
  U->>S: POST /deals/{deal}/bookings (technician, date, window)
  S->>DB: BEGIN; SELECT technicians WHERE user_id = ? FOR UPDATE
  S->>DB: overlap count, blocks, hours, closed dates
  S->>DB: INSERT booking; COMMIT
  S->>P: AdvanceDealToPurpose(deal, scheduling.booked)
  S-->>A: BookingCreated (after commit)
  A->>A: confirmation now; reminders at starts_at - 24 h and - 2 h
```

## Authorization & tenancy

- Single-brand install (ADR-0004); one install timezone for windows,
  calendar and reminders.
- Module enabled AND permission AND record in scope (ADR-0009); calendar
  and "my jobs" use `visibleTo`; busy blocks disclose only times and
  technician.
- Field technicians reach job details through bookings (B5); the booking
  page shows deal custom fields and contact details read-only.
- Audit (DES-0003): bookings, technicians, blocks and scheduling settings
  through `RecordsAudit`; completion and cancellation as business events.

## Performance & scale

- Calendar week: one range query on (`starts_at`, `id`) or the scope
  indexes, at most a few hundred rows at S1-S2.
- Conflict checks lock one technician row; contention only between users
  booking the same technician at the same moment.
- Free-window calculation is PHP over one bookings query and one blocks
  query for the visible range.
- Reminder volume: two steps per booking, swept by DES-0008.

## Knock-on changes to approved designs

| Design   | Change (for the main session to record as an amending note)                                                                                                                                                                                                           |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| DES-0007 | Field technicians do not get deal visibility through bookings (B5); the sentence "deals they are assigned to through bookings are added by Scheduling in TASK-0011" is replaced by "technicians see job details on the booking page".                                 |
| DES-0007 | Pipelines publishes `DealDeleted(dealId)` after commit when a deal is soft-deleted (`DeleteDeal`); Scheduling and Quotes listen to it                                                                                                                                 |
| DES-0008 | Clarification of `ReplanScheduledActions`: it re-plans only steps anchored on a declared anchor (for example `booking.starts_at`); steps anchored on the trigger time are not repeated (B7).                                                                          |
| DES-0006 | The mobile-service pack gains templates `booking_rescheduled` and `booking_cancelled`, the rules `scheduling.booking_rescheduled_notice`, `scheduling.booking_cancelled_notice`, `scheduling.technician_next_day_jobs`, and the `scheduling.*` settings values above. |

## Open questions

- Resolved 2026-12-11 (user decision): bookings of a deleted deal are
  cancelled (`DealDeleted`, reason `deal_deleted`).
- None blocking. Unassigned bookings and dispatch (#59) and the field
  technician mobile view (#60) are Phase 2.
