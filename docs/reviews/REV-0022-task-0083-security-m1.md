---
id: REV-0022
title: Security review - TASK-0083 M1 leads, contacts and deals
type: review
kind: security
status: open
verdict: PASS WITH FINDINGS
owner: security-analyst
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0083, PLAN-0001, REQ-0001, DES-0007]
tags: [m1, security, leads]
---

# REV-0022: Security review - TASK-0083 M1 leads, contacts and deals

## Scope

[TASK-0083](../tasks/TASK-0083-security-review-m1.md): the public capture address and embed script, the Meta webhook, captcha, imports and exports, contacts, deals, the timeline and search.

The code was read at `0e1a281`. Everything was tried on a local copy only, never
on the test server.

## Checks run

| Check                | Command                                | Result                                                                                                                                                      |
| -------------------- | -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests before         | `php artisan test --parallel`          | 1696 passed                                                                                                                                                 |
| Tests with the fixes | `php artisan test --parallel`          | 1718 passed                                                                                                                                                 |
| Types and style      | Larastan, Pint, `npm run check`, `tsc` | clean                                                                                                                                                       |
| PHP packages         | `composer audit`                       | 1 medium in `spomky-labs/pki-framework`, updated to 1.6.5; now none                                                                                         |
| 2                    | Medium                                 | A form or ad lead that matched a contact filled in the details that contact lacked, without anybody checking them; they are now shown with the enquiry only | `CaptureLead`, `FindOrCreateContact` | backend-developer | TASK-0083 | fixed |
| Browser packages     | `npm audit`                            | none                                                                                                                                                        |

## Looked at and found sound

- The capture address limits size, number of fields and rate, and tells a sender nothing about stored contacts.
- The embed script writes text only, never HTML; its settings are escaped.
- The Meta webhook checks its signature and handles each lead once.
- Import and export files belong to the user who made them; downloads need a signed, short-lived link. CSV cells that a spreadsheet would run as a formula are escaped.
- Lists, search, duplicates and exports use the same record visibility.

## Findings

| #   | Severity | Finding                                                                                                                                                     | Location        | Owner             | Fix task  | Status |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------- | ----------------- | --------- | ------ |
| 1   | Medium   | A web address typed as a name in a form was repeated in the acknowledgement email; it now goes into the message, and a dot in a name gets a space behind it | `MapFormFields` | backend-developer | TASK-0083 | fixed  |

## Accepted risks and recommendations

- What the timeline of a shared contact shows (DES-0007) was given to the user to confirm.
- Without a connected captcha provider, forms are protected by the honeypot and rate limits only. This is logged.

## Verdict

PASS WITH FINDINGS. The findings are fixed; one design choice waits for the user.

## Resolution log

- 2026-12-28 - the findings marked fixed were fixed with tests in the same change.
