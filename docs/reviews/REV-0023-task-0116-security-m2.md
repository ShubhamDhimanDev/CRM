---
id: REV-0023
title: Security review - TASK-0116 M2 quotes, invoices and payments
type: review
kind: security
status: open
verdict: PASS WITH FINDINGS
owner: security-analyst
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0116, PLAN-0001, REQ-0001, DES-0009, DES-0011]
tags: [m2, security, payments]
---

# REV-0023: Security review - TASK-0116 M2 quotes, invoices and payments

## Scope

[TASK-0116](../tasks/TASK-0116-security-review-m2.md): the public quote and invoice pages, the Stripe webhook and keys, amounts, templates, PDFs, bank details, record access and the automation log.

The code was read at `0e1a281`. Everything was tried on a local copy only, never
on the test server.

## Checks run

| Check                | Command                                | Result                                                              |
| -------------------- | -------------------------------------- | ------------------------------------------------------------------- |
| Tests before         | `php artisan test --parallel`          | 1696 passed                                                         |
| Tests with the fixes | `php artisan test --parallel`          | 1718 passed                                                         |
| Types and style      | Larastan, Pint, `npm run check`, `tsc` | clean                                                               |
| PHP packages         | `composer audit`                       | 1 medium in `spomky-labs/pki-framework`, updated to 1.6.5; now none |
| Browser packages     | `npm audit`                            | none                                                                |

## Looked at and found sound

- Public links hold a long random token, looked up by its hash and encrypted, and can be withdrawn. The pages are not cached and send no referrer.
- Amounts always come from the stored invoice, never from the browser. A checkout belongs to one invoice; a payment is recorded once, under a lock.
- The Stripe webhook checks signature and age. Keys are encrypted and not shown again.
- Templates escape every value and run no code. The PDF maker loads nothing from outside and runs no script.
- Quotes, invoices, payments and their files follow the record visibility.

## Findings

| #   | Severity | Finding                                                             | Location                                  | Owner             | Fix task  | Status |
| --- | -------- | ------------------------------------------------------------------- | ----------------------------------------- | ----------------- | --------- | ------ |
| 1   | Low      | The customer pages could be shown inside a frame of another website | `AddSecurityHeaders` (REV-0021 finding 6) | backend-developer | TASK-0044 | fixed  |

## Accepted risks and recommendations

- `automation_runs.message` keeps the raw error text in the database (REV-0011 finding 7). The page hides it from everyone; the text is needed for support. Accepted, low.

## Verdict

PASS WITH FINDINGS. The finding is fixed.

## Resolution log

- 2026-12-28 - the findings marked fixed were fixed with tests in the same change.
