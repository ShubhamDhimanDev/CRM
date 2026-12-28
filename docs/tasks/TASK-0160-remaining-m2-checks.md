---
id: TASK-0160
title: Cover the remaining postponed checks of M2
type: task
status: in-review
owner: tester
priority: medium
plan: PLAN-0001
plan_rows: [87]
depends_on: [TASK-0115]
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0043, TASK-0115, TASK-0161]
tags: [m2, tests]
---

# TASK-0160: Cover the remaining postponed checks of M2

## Description

[TASK-0115](TASK-0115-m2-tests.md) covers the money, the customer links and who
sees what. These checks from the activity log of
[TASK-0043](TASK-0043-foundation-test-audit.md) are still open.

## Acceptance criteria

- [x] TASK-0095: every rule of the catalogue import, and an export imported again.
- [x] TASK-0111 and TASK-0112: overdue invoices, their reminders, and the automation rules page and log per role.
- [x] TASK-0113: the commerce settings pages per role, with refused values.
- [x] TASK-0114: who is alerted about won and handed-over deals and assigned tasks.
- [x] TASK-0089: the override order of PDF views, the paper size, typed HTML and a missing logo.
- [x] TASK-0092: retries of an email, a missing attachment and the automation step.
- [x] By hand: the money pages in a browser, 360 px and 1280 px wide, and by keyboard. Done on a local install with demo data, not on staging. Real Stripe and a real mail server moved to [TASK-0161](TASK-0161-real-stripe-and-mail.md).

## Implementation notes

- Files/areas: `tests/Feature/Modules/`. Use `MoneyFixtures`, `FakeGateway`, `SameMoment` and `CommittedData`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - tester - created with what TASK-0115 leaves open; status `todo`.
- 2026-12-28 - tester - 167 tests written in 8 files. Two problems found and fixed, see the outcome. Real Stripe and mail need the user's accounts: TASK-0161 created.
- 2026-12-28 - tester - results on PHP 8.3: whole suite 2,635 tests, 0 failures on SQLite; on MariaDB 10.11.14 two page tests failed because the frontend was rebuilt during the run, and passed when run again. The new tests also pass on MySQL 8.0.46. PHP 8.4 runs in CI only.

## Outcome

Waiting for review. New tests: `ImportItemsTest`, `OverdueInvoiceTest`,
`AutomationPagesTest`, `CommerceSettingsPagesTest`, `DealAlertsTest`,
`TaskAlertsTest`, `PrintDocumentTest` and `EmailDeliveryTest`. `staffAlerts()`
and `alertedUsers()` in `tests/Helpers/StaffAlerts.php` read the alerts in the app.

- Fixed: importing an exported price list could move an item from an archived
  tax rate to a new rate with the same name, or refuse the row when two rates
  share a name. A row that names the rate the item has now changes nothing
  (`ItemImporter`).
- Fixed: most staff pages had no main heading (`h1`) for screen readers
  (`Heading`).
- As designed (DES-0011, `ReverseInvoicePayment`): when a payment that settled
  an invoice is undone, its reminders do not start again, and the invoice is
  not marked overdue. Accounts has to follow it up by hand.
- Not tested: a screen reader, staging, real Stripe and a real mail server.
