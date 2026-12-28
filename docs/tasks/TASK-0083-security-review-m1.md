---
id: TASK-0083
title: Security review of M1
type: task
status: in-review
owner: security-analyst
priority: high
plan: PLAN-0001
plan_rows: [68]
depends_on: [TASK-0082]
created: 2026-12-22
updated: 2026-12-28
related: [REQ-0001, DES-0007]
tags: [m1, security, review]
---

# TASK-0083: Security review of M1

## Description

Plan row #68. Security review (REV) of the public capture endpoint and embed script, the Meta webhook, captcha, imports and exports.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #68. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #7, #8, #14.

## Acceptance criteria

- [x] A REV of type `security` covers the public endpoints, webhooks, spam protection, file uploads and downloads, CSV formula escaping and record access.
- [x] Every finding has a severity and a fix or an accepted risk.

## Implementation notes

- Files/areas: `docs/reviews/`.
- Depends on: [TASK-0082](TASK-0082-m1-tests.md).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-28 - security-analyst - reviewed in [REV-0022](../reviews/REV-0022-task-0083-security-m1.md): names from web forms are cleaned. Fixes and tests are in the same change; status `in-review`.

## Outcome

Reviewed in [REV-0022](../reviews/REV-0022-task-0083-security-m1.md).
