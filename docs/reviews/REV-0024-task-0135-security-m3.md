---
id: REV-0024
title: Security review - TASK-0135 M3 mailboxes and bookings
type: review
kind: security
status: resolved
verdict: PASS
owner: security-analyst
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0135, PLAN-0001, REQ-0001, DES-0004, DES-0010, DES-0012]
tags: [m3, security, email, scheduling]
---

# REV-0024: Security review - TASK-0135 M3 mailboxes and bookings

## Scope

[TASK-0135](../tasks/TASK-0135-security-review-m3.md): mailbox sign-in and tokens, inbound email and attachments, the SMS contract, and who sees bookings.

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

- The Google sign-in is bound to the user's session with state and PKCE. Tokens are encrypted and removed on disconnect.
- Email HTML is shown in a sandboxed frame without scripts and without access to the CRM; pictures from outside stay off until the user asks.
- Attachments are always downloads, and follow the visibility of the email. Private conversations stay with their owner.
- The SMS contract stores no message text in logs and falls back to email.
- Bookings follow the record visibility. The calendar shows other people's bookings as busy, without details; technicians see their own jobs and change only their own blocked times.

## Findings

None in this part.

## Accepted risks and recommendations

- Not tried with a real Google account yet (TASK-0121).

## Verdict

PASS. Nothing to fix was found in this part; the shared findings are in REV-0021.

## Resolution log

- 2026-12-28 - nothing to resolve.
