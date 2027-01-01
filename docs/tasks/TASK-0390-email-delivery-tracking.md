---
id: TASK-0390
title: Track delivered and bounced emails
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0250]
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0039]
tags: [email, postmark, tracking, phase-2]
---

# TASK-0390: Track delivered and bounced emails

## Description

What became of an email after it was sent, the open part of #55. Design:
[DES-0039](../designs/DES-0039-email-delivery-tracking.md).

## Acceptance criteria

- [x] Admins connect Postmark with a token, which is checked. Without it emails go out as before.
- [x] Quotes, invoices, credit notes and the timeline show that an email arrived or came back, and why.
- [x] The CRM stops writing to a wrong address, tells staff, and goes on when the address is corrected or allowed again.
- [x] Campaigns count delivered and returned emails and leave wrong addresses out.
- [x] A spam complaint ends follow-up messages.
- [x] Reports without the password are refused.
- [ ] Checked with a real Postmark account.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/Postmark`, `app/Modules/Communications`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/PostmarkTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built. Checked by tests and in the browser with simulated reports of Postmark, not with a real account.

## Outcome

Admin, Connections, Postmark, with the setup steps on the page.
