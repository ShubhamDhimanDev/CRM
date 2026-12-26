---
id: TASK-0122
title: Sync inbound email and match it to contacts
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [92]
depends_on: [TASK-0121]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0004, DES-0012]
tags: [m3, communications, mailbox]
---

# TASK-0122: Sync inbound email and match it to contacts

## Description

Plan row #92. Replies and emails of known contacts are read from the connected mailbox and logged on the contact and deal. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #92. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #52.

## Acceptance criteria

- [x] `communications:sync-mailboxes` runs every 2 minutes and continues from the stored cursor.
- [x] Emails of known contacts are logged once on the matching contact and deal; all others are not stored.
- [x] A cursor that Google no longer accepts is replaced without losing or doubling emails.
- [x] Inbound email counts as contact as the design says.

## Implementation notes

- Files/areas: `app/Modules/Communications/`.
- Depends on: [TASK-0121](TASK-0121-mailbox-google-connection-sending.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built: `communications:sync-mailboxes`, `SyncMailbox`, `ReadMailbox`, `MatchParticipants`, `StoreEmail` and the timeline entries; reading again after a cursor Google no longer knows; contact merge and deletion guard. Follows [DES-0012](../designs/DES-0012-mailbox-two-way-email.md) with its amendment.
- 2026-12-26 - main session - Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass. The flow was tried in a throwaway test with a faked Google. Not tried with a real Google account, on MySQL or in a browser. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

Reads the connected mailboxes every 2 minutes and logs emails of known contacts once, on the contact and the deal. Of all other emails nothing is stored.
