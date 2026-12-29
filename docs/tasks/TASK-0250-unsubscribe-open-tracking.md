---
id: TASK-0250
title: Add unsubscribe and open tracking to emails
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0025]
tags: [email, phase-2]
---

# TASK-0250: Add unsubscribe and open tracking to emails

## Description

Feature #55 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0025](../designs/DES-0025-follow-up-emails.md).

## Acceptance criteria

- [x] Every follow-up email says who sends it and has an unsubscribe link; mail programs show their own button (RFC 8058).
- [x] Opening the link changes nothing; the button on the page unsubscribes.
- [x] After that no follow-up email is sent, also not one that waits in the queue or goes to another contact with the address. Quotes, invoices and bookings are.
- [x] Staff see the choice on the contact page and change it; the timeline and audit log note it.
- [x] The first opening of an email stands on the timeline. Tracking can be switched off.
- [ ] Delivery tracking: waits for an email provider that reports delivered and bounced emails.
- [ ] Unsubscribed from a real mailbox on the test server.

## Implementation notes

- Files/areas: `app/Modules/Communications`, `resources/js/pages/communications/public/unsubscribe.tsx`, `resources/js/components/communications/contact-marketing-panel.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Communications`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.

## Outcome

Table `marketing_opt_outs`, new columns of `customer_messages`, settings group `communications.follow_up`, permission `communications.settings.update`.
