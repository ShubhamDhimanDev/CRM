---
id: TASK-0120
title: Design two-way email with a connected mailbox
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [92]
depends_on: [TASK-0031, TASK-0092]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0004, DES-0007, DES-0008, DES-0012]
tags: [m3, communications, mailbox, design]
---

# TASK-0120: Design two-way email with a connected mailbox

## Description

Plan row #92. DES-0004 fixes the provider contract and the OAuth connection, but no design has the tables, the matching of inbound email, what is stored of an email, or who may read it. Those choices touch customer privacy, so the user approves the design before anything is built. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) and [DES-0007](../designs/DES-0007-crm-core-domain-schema.md) and [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #92. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #52.

## Acceptance criteria

- [x] A DES document covers tables, sending, sync, matching, threads, attachments, visibility, retention and disconnecting.
- [x] Inbound HTML and attachments have a safe way to be stored and shown.
- [x] Open questions for the user are listed with a recommendation each.
- [x] The user approved the design.

## Implementation notes

- The Google scopes that are asked for decide which review Google wants; name them.
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0092](TASK-0092-customer-message-sending.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - wrote [DES-0012](../designs/DES-0012-mailbox-two-way-email.md) as a draft, for software-architect. The Google scopes, limits and rules in it were read in Google's documentation. Seven questions wait for the user; TASK-0121 to TASK-0123 start after the approval.
- 2026-12-26 - main session - the user approved the design with all seven recommended answers; status `done`.

## Outcome

[DES-0012](../designs/DES-0012-mailbox-two-way-email.md), approved by the user on 2026-12-26 with the recommended answers.
