---
id: TASK-0123
title: Build the mailbox connection page and the email composer
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [94]
depends_on: [TASK-0121, TASK-0122]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0004, DES-0012]
tags: [m3, communications, mailbox, ui]
---

# TASK-0123: Build the mailbox connection page and the email composer

## Description

Plan row #94. The pages to connect a mailbox, to write an email from a contact or deal, and to read a conversation. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #94. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #52.

## Acceptance criteria

- [x] A user connects and disconnects their mailbox in their settings and sees its state.
- [x] An email can be written and answered from a contact and a deal, with a template or without.
- [x] Inbound HTML cannot run scripts, load remote images unasked or change the page.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/`, `resources/js/components/`.
- Depends on: [TASK-0121](TASK-0121-mailbox-google-connection-sending.md), [TASK-0122](TASK-0122-mailbox-inbound-sync.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built: Settings > Mailbox, the record panel with the conversations and the composer, the content frame with its policy, attachments as downloads, and the number of connected users on the setup page of the provider. Follows [DES-0012](../designs/DES-0012-mailbox-two-way-email.md) with its amendment.
- 2026-12-26 - main session - Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass. The flow was tried in a throwaway test with a faked Google. Not tried with a real Google account, on MySQL or in a browser. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

A settings page to connect and disconnect, and an "Emails" part on the contact and deal page with the conversations, answers, templates, files, moving and privacy. The formatted version of an email is shown in a frame without rights.
