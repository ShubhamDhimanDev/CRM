---
id: TASK-0036
title: Add the web push notification channel
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [31]
depends_on: [TASK-0012, TASK-0033, TASK-0035]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0004, DES-0008]
tags: [m0, notifications, push]
---

# TASK-0036: Add the web push notification channel

## Description

Add web push as a notification channel using the approved web-push package, with per-install VAPID keys and per-device subscriptions.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #31. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24.

## Acceptance criteria

- [x] A command generates VAPID keys for the install; keys are not committed.
- [ ] Users can subscribe and unsubscribe a device; subscriptions are stored per user and removed when the push service reports them gone (tests with a fake).
- [x] Push is sent only when the user's preference for that type allows it.
- [x] The package is installed only after confirming the exact package name with the user if it is not `minishlink/web-push`.

## Implementation notes

- Files/areas: `composer.json`, `app/Modules/Notifications/`, `resources/js/` (subscription), `tests/Feature/Modules/Notifications/`.
- Depends on: [TASK-0012](TASK-0012-record-phase-1-package-approvals.md), [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0035](TASK-0035-pwa-manifest-service-worker.md).
- See PLAN-0001 open question 1 about the exact web-push package.

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - built. Checked once with a throwaway script and a fake push service (not kept): creating and replacing keys, adding and removing devices, refused addresses and keys, preferences, a device that is gone, which errors are tried again, and no device address in an error. A sent message was decrypted with the matching key and holds the four fields only. Existing checks pass: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build. No real push was sent and no browser was used. No tests of its own yet: postponed by the user, so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

**Set up an install** (HTTPS needed, except on `localhost`)

1. Run `php artisan notifications:vapid`. It writes the keys to `.env`; keep them in the backup.
2. Run `php artisan config:cache` and restart the queue workers.
3. Each user turns push on per device under Settings > Notifications.

Without keys push stays off and the settings page says so. On Windows, PHP needs the environment variable `OPENSSL_CONF` (the `extras\ssl\openssl.cnf` of PHP) for the command and for the queue worker.

**Built**

- **Package:** `minishlink/web-push` 11.0.1. It added eight packages and changed none; `composer audit` lists the same advisories as before.
- **Sending:** `WebPushChannel` queues one `SendPushToDevice` job per device, so trying one device again never repeats the message on the others. It is tried three times when the push service is busy or down. Status 404 or 410 deletes the device. Any other refusal fails at once.
- **Devices:** table `push_subscriptions` with encrypted keys, at most ten per user (the oldest makes room). `services.web_push.hosts` lists the accepted push services (Google, Mozilla, Microsoft, Apple), so the server cannot be pointed at another address.
- **Page:** the settings page turns push on for the current device and lists all of them. On iPhone and iPad it asks to add the CRM to the home screen first.

**Good to know**

- Signing out turns push off in that browser, so the next person does not see the messages. The device stays in the list until the next message to it is refused.
- A session that merely expires leaves push on.
- `notifications:vapid --force` replaces the keys and removes every device: they only work with the old keys.
- A browser that changes its push address by itself (rare) stops getting messages until the user turns push on again.
