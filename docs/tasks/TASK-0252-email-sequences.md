---
id: TASK-0252
title: Send email sequences when a deal enters a stage
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0250]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0025]
tags: [leads, phase-2]
---

# TASK-0252: Send email sequences when a deal enters a stage

## Description

Feature #54 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0025](../designs/DES-0025-follow-up-emails.md).

## Acceptance criteria

- [x] An admin writes up to 10 emails for a stage, each with a waiting time, with a preview.
- [x] The rest is not sent when the deal leaves the stage, the customer unsubscribes or, unless switched off, replies.
- [x] A deal gets each email once, also when it enters the stage again.
- [x] Leads from a file and unfinished forms start nothing until somebody moves them.
- [x] A new sequence is off until an admin switches it on.
- [ ] Received from the test server by a real mailbox.

## Implementation notes

- Files/areas: `app/Modules/Leads` (`SaveEmailSequence`, `PlanEmailSequence`, `SendSequenceEmailStep`), `resources/js/pages/leads/admin/email-sequence*.tsx`.
- A trigger that listens to an interface made other triggers of the same event fire twice; `AutomationRegistry` now fires each once.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Leads/EmailSequencesTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.

## Outcome

Tables `email_sequences` and `email_sequence_emails`, permission `leads.email_sequence.update`, page Admin, Email sequences.
