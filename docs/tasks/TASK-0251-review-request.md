---
id: TASK-0251
title: Ask for a review after a job
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0250]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0025]
tags: [scheduling, phase-2]
---

# TASK-0251: Ask for a review after a job

## Description

Feature #57 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0025](../designs/DES-0025-follow-up-emails.md).

## Acceptance criteria

- [x] The customer gets an email at 10:00 on the day after the job was marked done.
- [x] The review link is a setting; nobody is asked while it is empty.
- [x] A customer is not asked again within the days that are set (180).
- [ ] Received from the test server by a real mailbox.

## Implementation notes

- Files/areas: rule `scheduling.review_request` and template `review_request` of the mobile-service pack, `ReviewCanBeAsked`, `JobCompletedTrigger`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling/ReviewRequestTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.
- 2026-12-29 - user - the review link of the test site is postponed, so no review request goes out there yet.

## Outcome

`crm:upgrade` adds the rule and the text to existing installs. An admin enters the link under Reviews and tracking.
