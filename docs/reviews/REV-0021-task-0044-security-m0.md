---
id: REV-0021
title: Security review - TASK-0044 M0 foundations
type: review
kind: security
status: open
verdict: PASS WITH FINDINGS
owner: security-analyst
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0044, PLAN-0001, REQ-0001, ADR-0009, DES-0003, DES-0004]
tags: [m0, security]
---

# REV-0021: Security review - TASK-0044 M0 foundations

## Scope

[TASK-0044](../tasks/TASK-0044-security-review-m0.md): sign-in, invitations, roles and record visibility, settings, the audit log, stored credentials, webhooks, uploads, push messages and packages.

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

- `Gate::before` runs the module check before the Owner rule; policies and `visibleTo` agree, and the Owner role cannot be given away by a non-owner.
- Invitation links are random, stored as a hash, used once and expire. Registration is off.
- Provider credentials are encrypted, never sent to the browser, and left out of logs and the audit log.
- Webhooks check the signature on the raw body, have a size and rate limit, and are handled once.
- The logo upload checks the real image type; SVG is refused. Push addresses must belong to a known push service.
- Raw SQL uses bound values or constants only.

## Findings

| #   | Severity | Finding                                                                                                        | Location                                              | Owner             | Fix task  | Status |
| --- | -------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | ----------------- | --------- | ------ |
| 1   | Medium   | A changed or reset password did not end sessions open in other browsers                                        | `bootstrap/app.php`                                   | backend-developer | TASK-0044 | fixed  |
| 2   | Medium   | A user could change their own email address without entering their password                                    | `ProfileUpdateRequest`, `settings/profile.tsx`        | backend-developer | TASK-0044 | fixed  |
| 3   | Medium   | The link in the reset email took its address from the request; it now always uses `APP_URL`                    | `FortifyServiceProvider`                              | backend-developer | TASK-0044 | fixed  |
| 4   | Medium   | The strong password rules applied only where `APP_ENV=production`; now everywhere except `local` and `testing` | `AppServiceProvider`                                  | backend-developer | TASK-0044 | fixed  |
| 5   | Low      | The answers and timing of login and "forgot password" differed for unknown accounts                            | `FortifyServiceProvider`, `PasswordResetLinkResponse` | backend-developer | TASK-0044 | fixed  |
| 6   | Low      | No headers against framing and content sniffing                                                                | `AddSecurityHeaders`                                  | backend-developer | TASK-0044 | fixed  |
| 7   | Medium   | Advisory for `spomky-labs/pki-framework` (used by passkeys)                                                    | `composer.lock`                                       | backend-developer | TASK-0044 | fixed  |

## Accepted risks and recommendations

- Recommended for the final review (TASK-0146): a Content-Security-Policy, and HSTS on the web server.
- The reset email is sent during the request, so its duration can still differ slightly. Low; a queued email would close it.

## Verdict

PASS WITH FINDINGS. All findings are fixed.

## Resolution log

- 2026-12-28 - the findings marked fixed were fixed with tests in the same change.
