---
id: TASK-0088
title: Build the gap-free numbering service
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [75]
depends_on: [TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009, DES-0002, DES-0006]
tags: [m2, platform, numbering]
---

# TASK-0088: Build the gap-free numbering service

## Description

Plan row #75. Numbers for quotes and invoices, given out without gaps. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (T5, Numbering) and [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering) (P6).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #75. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41, #44.

## Acceptance criteria

- [x] Modules register a sequence with key, label and default pattern in `NumberSequenceRegistry`; a missing row is created when first needed.
- [x] `NextNumber` works only inside the caller's transaction, locks the sequence row, starts again in a new period, and gives no number when the transaction is rolled back.
- [x] Patterns accept `{SEQ}`, `{SEQ:n}`, `{YYYY}`, `{YY}`, `{MM}` and plain text; dates use the install timezone; a pattern whose longest number exceeds 50 characters is refused.
- [x] `UpdateNumberSequence` changes pattern and reset period and may only raise the next number; it needs `platform.commerce_settings.update` and is audited.
- [x] The pack section `sequences` seeds the patterns.

## Implementation notes

- Files/areas: `app/Modules/Platform/Actions/NextNumber.php`, `app/Modules/Platform/Database/PackSeeders/`.
- The admin page is TASK-0113. Two numbers at the same moment can only be tested on MySQL (TASK-0115).
- Depends on: [TASK-0085](TASK-0085-communications-catalogue-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0085 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built `NumberSequenceRegistry`, `SequencePattern`, `NextNumber`, `UpdateNumberSequence` and the core pack section `sequences`; Quotes registers `quotes.quote` (`Q-{SEQ:5}`) and Billing `billing.invoice` (`INV-{SEQ:5}`). Design changes recorded in DES-0009: no date argument, a reset needs its period in the pattern, a highest next number. Checked with a throwaway test (counting and rollback, no transaction, new month and year in the install timezone, a clock that goes back, switching a reset on, 12 refused settings, permission, audit, pack); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. Not tried on MySQL. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Platform/Actions/NextNumber.php`, `app/Modules/Platform/Actions/UpdateNumberSequence.php`, `app/Modules/Platform/Contracts/NumberSequenceRegistry.php`, `app/Modules/Platform/Data/SequencePattern.php`, `app/Modules/Platform/Database/PackSeeders/SequencesSeeder.php`, `app/Modules/Platform/Packs/core/sequences.php`.

Notes for the next tasks:

- Take a number with `app(NextNumber::class)->handle(Quote::NUMBER_SEQUENCE)` or `Invoice::NUMBER_SEQUENCE`, as the last lock in the transaction that stores the document, with `attempts: 3`.
- The number is dated at the moment it is taken, not by the document's issue date.
- Numbers may contain `/`: PDF and download names must replace it.
- TASK-0113 registers the settings section and shows an example with `SequencePattern::render()`. It lists only sequences whose module is on.
- Existing installs get the two rows with the next `crm:upgrade`; without it the first document creates its row.
- Two numbers at the same moment can only be checked on MySQL (TASK-0115).
