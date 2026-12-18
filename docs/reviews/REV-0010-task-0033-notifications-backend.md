---
id: REV-0010
title: QA review - TASK-0033 Notifications backend and per-user preferences
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-15
related:
    [TASK-0033, PLAN-0001, DES-0008, DES-0001, DES-0002, DES-0003, REQ-0001]
tags: [m0, notifications]
---

# REV-0010: QA review - TASK-0033 Notifications backend and per-user preferences

## Scope

[TASK-0033](../tasks/TASK-0033-notifications-backend-preferences.md), checked
against [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md)
("Staff notifications", "Notification centre", N4, queues and scheduler) and
[DES-0001](../designs/DES-0001-module-map-phase-1.md) (D4, module table,
dependency matrix, URL and route-name conventions). The change was uncommitted
on `dev` (last commit `e463472`) at review time, built in parallel with five
other tasks.

- `app/Modules/Notifications/` (module definition, provider, registries,
  `Actions/{NotifyUsers,UpdateNotificationPreferences}.php`, data, enum,
  models, migrations, factories, controllers, form request, routes)
- `resources/views/mail/layouts/branded.blade.php`,
  `resources/views/mail/notifications/{staff,staff-text}.blade.php`
- `app/Http/Middleware/HandleInertiaRequests.php` (shared
  `notifications.unreadCount`), `bootstrap/providers.php`
- Tests: `tests/Feature/Modules/Notifications/` (6 files and fixtures)

Throwaway probes (written in `tests/Feature/`, run, then deleted) exercised
the idempotency lock under a rolled-back transaction, a subject with no
policy, a `javascript:` link, the two Inertia routes with the built Vite
manifest, and oversized or duplicated preference lists. The app was not
walked in the browser: there are no pages yet (TASK-0034).

## Checks run

| Check                   | Command                                                    | Result                                                                                                       |
| ----------------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Full suite              | `php artisan test --compact`                               | Passed: 972 tests, 3,003 assertions                                                                          |
| Static analysis         | `composer types:check`                                     | Passed: PHPStan level 7, 0 errors                                                                            |
| PHP style               | `composer lint:check`                                      | Passed (Pint)                                                                                                |
| CI mirror (PowerShell)  | `composer ci:check`                                        | Passed: `vp check` (no warnings), `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 972 passed (3,003 assertions) |
| Probe: rollback + retry | throwaway Pest probe                                       | Retry with the same key sent 0, stored 0 (finding 1)                                                         |
| Probe: Inertia routes   | throwaway Pest probe, `GET /notifications` and preferences | Both 500 `ViewException` (Vite manifest has no page) (finding 2)                                             |
| Docs format             | `npx vp check --fix` on the edited docs, `npm run check`   | Passed                                                                                                       |

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | Location                                                                                                       | Owner                                 | Fix task       | Status |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------- | -------------- | ------ |
| 1   | Major    | The idempotency lock is taken before the caller's transaction commits. When that transaction rolls back, the queued notification is discarded (`afterCommit`) but the `notify:{key}` lock stays for 24 hours, so the retry sends nothing. Probe: `NotifyUsers` inside `DB::transaction` that throws, then the same call again: retry returned 0, 0 rows stored. This is the N4 path itself: `RunScheduledAction` runs `Action::handle()` in a transaction and retries on failure. Fix: take the lock and send inside `DB::afterCommit()` (runs at once when no transaction is open), or release the lock on rollback; add a rollback-then-retry test. | `app/Modules/Notifications/Actions/NotifyUsers.php:60`                                                         | backend-developer, tester             | PM to schedule | open   |
| 2   | Minor    | `GET /notifications` and `GET /settings/notifications` return 500 today (`Unable to locate file in Vite manifest: resources/js/pages/notifications/index.tsx`), because the pages arrive in TASK-0034. Nothing links to them yet, so only a typed URL reaches them. TASK-0034 must land before any release, or the routes stay unregistered until then. The tests use `withoutVite()` and `component(..., false)`, which hides this.                                                                                                                                                                                                                  | `app/Modules/Notifications/routes/web.php:20,27`                                                               | project-manager, frontend-developer   | TASK-0034      | open   |
| 3   | Minor    | The subject check is fail-closed: a subject whose class has no policy and no `view` gate reaches only the active Owner, through `PermissionGate::before` (probe: Owner yes, Admin and agent no). This is the right default but silent: a module that forgets its policy drops every alert without an error. Fix: when `Gate::getPolicyFor($subject)` is null and no `view` ability is defined, throw outside production (or log a warning), and add a test that pins the behaviour. Also record in DES-0008 that the check is the subject's `view` policy, not `RecordVisibility` as written.                                                         | `app/Modules/Notifications/Actions/NotifyUsers.php:106`                                                        | backend-developer, software-architect | PM to schedule | open   |
| 4   | Minor    | The lock key is `notify:{key}` for every type, so two types that use the same key (for example `deal:42`) block each other. Fix: include the type, `notify:{type}:{key}`, or document that keys must start with the type key.                                                                                                                                                                                                                                                                                                                                                                                                                         | `app/Modules/Notifications/Actions/NotifyUsers.php:60`                                                         | backend-developer                     | PM to schedule | open   |
| 5   | Minor    | The preferences request has no upper bound: a list of 5,000 entries was accepted (302) and processed in one transaction. Fix: `max:` on `preferences` (active types times two configurable channels, or a fixed 500).                                                                                                                                                                                                                                                                                                                                                                                                                                 | `app/Modules/Notifications/Http/Requests/UpdateNotificationPreferencesRequest.php:27`                          | backend-developer                     | PM to schedule | open   |
| 6   | Minor    | Pruning runs at 03:00 in `app.timezone` (UTC); DES-0008 says "daily 03:00 install time". Fix: set the schedule's timezone from `platform.regional.timezone` (with TASK-0038's clock helper), or amend DES-0008 to UTC.                                                                                                                                                                                                                                                                                                                                                                                                                                | `app/Modules/Notifications/Providers/NotificationsServiceProvider.php:51`                                      | backend-developer, software-architect | TASK-0038      | open   |
| 7   | Minor    | `/settings/notifications` breaks DES-0001's `/<key>/...` prefix rule, and `notifications.index`, `notifications.read`, `notifications.read-all`, `notifications.unread-count` lack the `<resource>` part of `<key>.<resource>.<action>`. Recommendation: accept the URL (personal settings live under `/settings/*` with the settings layout, which `app.tsx` picks by the `settings/` page prefix) and record the exception in DES-0001; decide the route names before TASK-0034 generates Wayfinder imports from them.                                                                                                                              | `app/Modules/Notifications/routes/web.php:20-28`                                                               | software-architect                    | -              | open   |
| 8   | Minor    | `NotificationData::$url` is not validated. Mail is safe (`url('javascript:alert(1)')` becomes `http://<app>/javascript:alert(1)`), but the list endpoint returns the stored value raw. Fix: accept only a path starting with `/` or an absolute URL on the app host, or make TASK-0034 render only same-origin links.                                                                                                                                                                                                                                                                                                                                 | `app/Modules/Notifications/Data/NotificationData.php:51`, `Http/Controllers/NotificationController.php:44`     | backend-developer, frontend-developer | TASK-0034      | open   |
| 9   | Minor    | The preferences page lists every type of an enabled module, not only types the user can receive (DES-0008: "types of enabled modules the user can receive"), so an agent sees billing alerts. `NotificationType` has no recipient permission to filter by. Fix: an optional `permission` on the type, filtered in `NotificationPreferences::forUser()`.                                                                                                                                                                                                                                                                                               | `app/Modules/Notifications/Queries/NotificationPreferences.php:60`                                             | backend-developer                     | PM to schedule | open   |
| 10  | Minor    | `notification_preferences.user_id` is `restrictOnDelete`, so the starter kit's self-service account deletion fails with a 500 after logging the user out for anyone who saved a preference. The project already uses restrict FKs to `users` (audit, settings, invitations), and TASK-0020 replaces self-service deletion. No change here; TASK-0020 must cover it.                                                                                                                                                                                                                                                                                   | `app/Modules/Notifications/Database/Migrations/2026_12_15_111451_create_notification_preferences_table.php:21` | project-manager                       | TASK-0020      | open   |
| 11  | Minor    | Test gaps: the `afterCommit` test asserts the property, not the behaviour (no rollback test); nothing covers a subject with no policy or the Owner passing the subject check. Add both with findings 1 and 3.                                                                                                                                                                                                                                                                                                                                                                                                                                         | `tests/Feature/Modules/Notifications/NotifyUsersTest.php:121,146`                                              | tester                                | PM to schedule | open   |

## Acceptance criteria coverage (QA)

| Criterion                                                                                     | Code                                                                                                               | Test                                                                                                                                              | Status                     |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------- |
| Types registered by modules; users switch email and push per type; in-app always on           | `Contracts/NotificationTypeRegistry.php`, `Data/NotificationType.php`, `Actions/UpdateNotificationPreferences.php` | `NotificationTypeRegistryTest`, `NotificationPreferencesTest` (validation matrix incl. in-app and mandatory), `NotifyUsersTest` (channel dataset) | Met                        |
| Database notifications store title, link and subject; unread count and mark-as-read endpoints | `Notifications/StaffNotification.php`, `Http/Controllers/NotificationController.php`                               | `NotifyUsersTest` (stored row), `NotificationCentreTest` (count, list, mark one/all, other users and Owner get 404)                               | Met (pages 500, finding 2) |
| Mail layout reads brand settings (name, logo, colours, from-name)                             | `Queries/MailBrandingQuery.php`, `resources/views/mail/**`                                                         | `StaffNotificationMailTest` (brand values, fallback, change after queueing, escaping)                                                             | Met                        |
| Queued on the `notifications` queue                                                           | `StaffNotification::__construct`                                                                                   | `NotifyUsersTest` "queues every channel on the notifications queue"                                                                               | Met (finding 1, 11)        |

Points the brief asked about, verified:

- **Own-records only:** every query uses `ownedBy($user)`; another user's
  notification is a 404 for the Owner too (test with both actors). No policy
  is right here: `PermissionGate::before` would let the Owner through.
- **Preference rules:** in-app cannot be stored (enum `only`), mandatory
  channels are refused by the `after()` hook and ignored when resolving;
  only differences from defaults are stored; duplicates in one request are
  harmless (last wins).
- **NotifyUsers:** deactivated users skipped (test); `afterCommit` and the
  `notifications` queue set on the notification and carried to
  `SendQueuedNotifications` (test and probe); idempotency via a 24-hour cache
  lock works for plain repeats but not across a rollback (finding 1).
- **Mail:** HTML part escapes title, body, footer and label (`{{ }}`, test);
  the text part is unescaped by design. Colours come from validated
  `#RRGGBB` settings. Brand values are read from settings at send time, not
  `config()`, and a change after queueing is picked up (test). Only the
  sender address comes from `mail.from.address`, which is correct.
- **Core module:** yes. DES-0001 lists Notifications as core, and modules
  depend on it hard (`NotifyUsers`); disabling it would silence security
  notices.

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria are met and the full gate passes.
Finding 1 must be fixed before the first caller passes an idempotency key
(the first module alert or automation action in M1); finding 2 is closed by
TASK-0034 before any release. The rest are minor and listed for
`project-manager` to schedule.

## Resolution log

- 2026-12-15 - Review opened.
