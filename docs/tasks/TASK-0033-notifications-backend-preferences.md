---
id: TASK-0033
title: Build the notifications backend and per-user preferences
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [28]
depends_on: [TASK-0010, TASK-0016]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0004, ADR-0005]
tags: [m0, notifications]
---

# TASK-0033: Build the notifications backend and per-user preferences

## Description

Implement staff notifications from the TASK-0010 DES: database notifications, a notification type registry, per-user channel preferences, and the branded mail layout.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #28. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24, #27.

## Acceptance criteria

- [x] Notification types are registered by modules; each user can turn email and push on or off per type (in-app always on).
- [x] Database notifications store a title, a link and the subject; unread count and mark-as-read endpoints exist (feature tests).
- [x] Mail notifications use a layout that reads brand settings (name, logo, colours, from-name).
- [x] Notifications are queued on the `notifications` queue.

## Implementation notes

- Files/areas: `app/Modules/Notifications/`, `resources/views/` (mail layout), `tests/Feature/Modules/Notifications/`.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- Read `search-docs` for Laravel 13 notification channels.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-15 - backend-developer - started: status `in-progress`. Design source is DES-0008 "Staff notifications" (the brief named DES-0010, which is the scheduling design; DES-0008 is the TASK-0010 design this task links to).
- 2026-12-15 - backend-developer - built the `notifications` module (core, hard on Platform): type and channel registries, `NotifyUsers`, per-user preferences, notification centre endpoints, branded mail layout, `notifications` and `notification_preferences` migrations, daily pruning; unread count shared with Inertia. Results: `php artisan test --compact tests/Feature/Modules/Notifications` 54 passed (181 assertions); `tests/Unit/Architecture` 36 passed; `vendor/bin/pint --format agent` on the touched files passed; `composer types:check` first failed with 4 errors, all in other tasks' in-flight Platform files (`StoreBrandImage`, `HasCustomFields`, `StoreBrandImageRequest`), none in this task's files; a later `composer ci:check` passed in full (vp check, tsc, Pint, PHPStan 0 errors, 970 tests passed). An earlier full-suite run had 20 failures in Platform tests that listed the registered modules exactly; another developer's in-flight edits to those tests (filtering to the fixture modules) fixed them, and the re-run passed. `php artisan wayfinder:generate --with-form` regenerated the (git-ignored) routes and actions. Status `in-review`.
- 2026-12-15 - qa-lead - reviewed in [REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md): verdict GO WITH FOLLOW-UPS. Gate: `php artisan test --compact` 972 passed, `composer types:check` 0 errors, `composer lint:check` passed, `composer ci:check` (PowerShell) passed. 1 Major (idempotency lock survives a rolled-back transaction, so the retry sends nothing; fix before the first caller passes a key) and 10 Minor findings listed for `project-manager`. Status left `in-review` as instructed; the main session or `project-manager` moves it.
- 2026-12-17 - backend-developer - fixed REV-0010 findings 1, 3, 4 and 5; status stays `in-review`. (1) `NotifyUsers` releases the idempotency lock when the caller's transaction rolls back (`DB::afterRollBack`) or when sending throws, so a retry sends. (4) The lock key is now `notify:{type}:{key}`. (3) A subject with no policy and no `view` ability still reaches only the Owner, and a warning is now logged in every environment. (5) The preferences list accepts at most one entry per choosable type and channel pair (`max:`). Four new tests (rollback then retry, keys kept apart per type, warning for a subject with no policy, oversized list) each failed with their fix reverted and pass with it. `php artisan test --compact tests/Feature/Modules/Notifications`: 58 passed (196 assertions). Pint on my files: fixed formatting. `composer types:check`: the first run crashed writing PHPStan's result cache (access denied, another process held it); the retry passed with 0 errors. `composer ci:check` stopped at `vp check` on formatting in three other-task files (`resources/js/pages/platform/admin/settings/{business,payment-terms,regional}.tsx`); the rest of the chain was run directly and passed: `tsc --noEmit` clean, Pint passed, PHPStan 0 errors, Pest 1,001 passed (3,064 assertions). Findings 2 and 6-11 are left as follow-ups per the coordinator.
- 2026-12-17 - backend-developer - renamed four route names per the [DES-0001 amendment 2026-12-17](../designs/DES-0001-module-map-phase-1.md#amendment-2026-12-17-personal-settings-pages-and-route-names) (REV-0010 finding 7): `notifications.index`, `notifications.unread-count`, `notifications.read-all` and `notifications.read` now start with `notifications.notifications.`; URLs and the `notifications.preferences.*` names are unchanged. Updated `NotificationCentreTest`; no other PHP, view or `resources/js` code used the old names. `php artisan wayfinder:generate --with-form` regenerated the output: `index`, `unreadCount`, `readAll` and `read` are now in `@/routes/notifications/notifications`. Pruning stays at 03:00 UTC, as the design now says. Gate: Pint on my files passed; `composer types:check` 0 errors; Notifications tests 58 passed; `composer ci:check` passed in full (vp check, tsc, Pint, PHPStan 0 errors, Pest 1,003 passed, 3,073 assertions).
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0010) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0010.

## Outcome

Module `app/Modules/Notifications/` (key `notifications`, core, depends hard on `platform`), registered in `bootstrap/providers.php`.

- **Public surface:** `Contracts\NotificationTypeRegistry` (modules register `Data\NotificationType`: key `<module>.<name>`, label, description, channels, defaults, mandatory), `Contracts\NotificationChannelRegistry` (`database` and `mail` registered; push is registered by TASK-0036), `Actions\NotifyUsers::handle(string $typeKey, iterable $users, NotificationData $data, ?string $idempotencyKey = null): int`, `Actions\UpdateNotificationPreferences`, `Data\NotificationData`, `Data\MailBranding`, `Enums\NotificationChannel`, `Queries\NotificationPreferences`, `Queries\MailBrandingQuery`, `Models\Notification`, `Models\NotificationPreference`.
- **Sending:** `NotifyUsers` skips types of disabled modules, repeats of an idempotency key (24-hour cache lock `notify:{type}:{key}`, released when the caller's transaction rolls back), deactivated users, and users who cannot `view` the subject. It then queues one `Notifications\StaffNotification` per user on the `notifications` queue, after commit, through the channels resolved from the type defaults and the user's stored overrides. In-app and mandatory channels are always on; a channel with no registered driver is skipped.
- **Data:** migrations `2026_12_15_111450_create_notifications_table` (DES-0008 index on notifiable type, id, `read_at`, `created_at`) and `2026_12_15_111451_create_notification_preferences_table` (unique user, type and channel; FK `restrictOnDelete`). Only overrides of type defaults are stored. `model:prune` runs daily at 03:00 on one server and removes read rows older than 90 days and all rows older than 180 days.
- **Mail:** `resources/views/mail/layouts/branded.blade.php` (brand name, logo, primary and accent colours with black or white foregrounds by WCAG contrast, email footer), `resources/views/mail/notifications/staff.blade.php` and `staff-text.blade.php`; the sender name comes from the email settings (falling back to the brand name).
- **Routes** (`auth`, `verified`, `module:notifications`): `GET /notifications` `notifications.notifications.index` (Inertia `notifications/index`), `GET /notifications/unread-count` `notifications.notifications.unread-count` (JSON `{count}`), `PATCH /notifications/read-all` `notifications.notifications.read-all`, `PATCH /notifications/{notification}/read` `notifications.notifications.read` (uuid), `GET /settings/notifications` `notifications.preferences.edit` (Inertia `settings/notifications`), `PATCH /settings/notifications` `notifications.preferences.update`. Every query is limited to the signed-in user's own rows, so another user's notification is a 404, even for the Owner.
- **Shared prop:** `notifications.unreadCount` on signed-in pages (`app/Http/Middleware/HandleInertiaRequests.php`).
- **Tests** (`tests/Feature/Modules/Notifications/`): `NotifyUsersTest`, `NotificationTypeRegistryTest`, `NotificationCentreTest`, `NotificationPreferencesTest`, `StaffNotificationMailTest`, `PruneNotificationsTest`, with fixtures in `Fixtures/`.
- **Left for later:** the page components (TASK-0034), the web push channel and `push_subscriptions` (TASK-0036), and registering each module's own types (owning modules' tasks).
