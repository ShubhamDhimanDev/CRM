---
id: REV-0019
title: QA review - TASK-0025 Invitation acceptance page
type: review
kind: qa
status: resolved
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-21
updated: 2026-12-21
related:
    [TASK-0025, TASK-0020, REV-0014, PLAN-0001, REQ-0001, DES-0003, ADR-0009]
tags: [m0, auth, invitations, ui, accessibility]
---

# REV-0019: QA review - TASK-0025 Invitation acceptance page

## Scope

[TASK-0025](../tasks/TASK-0025-invitation-acceptance-page.md) at commit
`6c2aaf8` on `dev`, checked against "Users and invitations" in
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md).

- `resources/js/pages/auth/accept-invitation.tsx`
- `tests/Feature/Modules/Platform/AcceptInvitationTest.php`
- The rest of `resources/js`, searched for registration and account-deletion
  leftovers

The backend was reviewed in
[REV-0014](REV-0014-task-0020-invitation-only-users.md). It was read again
only where the page depends on it.

## Checks run

Browser checks ran in headless Edge against the built assets, on a scratch
SQLite database that was deleted afterwards. One server ran with the local
environment and one with `APP_ENV=production`, because the password rules
differ.

| Check                   | Command                                                                                                 | Result                                                                                                                                             |
| ----------------------- | ------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Affected tests          | `php artisan test --compact tests/Feature/Modules/Platform/AcceptInvitationTest.php tests/Feature/Auth` | Passed: 58 tests, 263 assertions                                                                                                                   |
| Full gate               | `composer ci:check`, `npm run check`, `npm run types:check`                                             | Not run by this review. The main session reported all clean and 1508 tests passing on this code                                                    |
| Page states             | Browser: open, no name, unknown, expired, revoked, used, inviter deactivated, email has an account      | The first six are correct. The last two show the open form and refuse on submit (finding 3)                                                        |
| Full acceptance         | Browser: valid name and password                                                                        | Signed in, on `/dashboard`                                                                                                                         |
| Failed submit           | Browser: mismatched passwords                                                                           | Error shown and linked to the password field, passwords cleared, typed name kept. Focus: finding 4                                                 |
| Revoked while form open | Browser: revoke, then submit                                                                            | The form is replaced by the message. Focus: finding 4                                                                                              |
| Rate limit              | Browser: repeated failed submits, production environment                                                | The fifth failure gets a 429 (finding 1)                                                                                                           |
| Layout title            | Browser: "Log in" link from the page                                                                    | The login page shows its own title and description. Inertia resets layout props on a page change                                                   |
| Dark mode, phone width  | Browser: 320 px light, 375 px and 1280 px dark, long name and email                                     | No horizontal scroll; text and errors are readable                                                                                                 |
| Keyboard                | Browser: Tab from the logo                                                                              | Email, name, password, confirm, button, log in                                                                                                     |
| Token exposure          | Page state, requests and headers                                                                        | The token is only in the URL and in that page's own props and history entry. No request to another origin                                          |
| Console                 | Browser                                                                                                 | No errors except the 429 responses                                                                                                                 |
| Not checked             | -                                                                                                       | A real screen reader, a real password manager, Safari and Firefox, a real phone, the breached-password check, following the link from a real email |

## Findings

No Blocker or Major findings.

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    | Location                                                                                                                       | Owner                                  | Fix task         | Status   |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------- | ---------------- | -------- |
| 1   | Minor    | **The rate limit stops an honest user, with no explanation.** Opening the page uses one of the 10 requests a minute and each failed submit uses two, so the reload after the fifth failure gets the 429. The user sees a white overlay reading "429 Too Many Requests", with no brand, no close button and no advice to wait. The reason for that failure is never shown: after Escape the form still shows the previous error. Opening the link while limited gives the same bare page. The limit is per IP, so 11 people opening links from one office within a minute also hit it. It clears within a minute and loses no data, so it is Minor, but it is likely together with finding 2. Fix: handle 429 on the page (`onHttpException` on the `Form`) with "Too many attempts. Wait a minute and try again.", and count GET and POST separately or raise the limit. The token is 40 random characters, so a higher limit does not make guessing practical. DES-0003 sets the number, so the architect should confirm. | `app/Modules/Platform/Providers/PlatformServiceProvider.php:252`; `resources/js/pages/auth/accept-invitation.tsx:68`           | frontend-developer, software-architect | - (PM to assign) | resolved |
| 2   | Minor    | **The password rules are not shown.** Production requires 12 characters, upper and lower case, a number, a symbol and a password not found in a breach. The page passes the rules only to password managers, and errors appear one at a time. In the probe, `password1`, `passwordpassword` and `Passwordpassword` each failed for a new reason, and both fields were cleared each time. This is the first screen a new user sees. Local development has no such rules, so it does not show up there. Fix: a short hint under the password field, linked with `aria-describedby`, built from `passwordRules`. The reset-password page has the same gap.                                                                                                                                                                                                                                                                                                                                                                    | `resources/js/pages/auth/accept-invitation.tsx:113`; `app/Providers/AppServiceProvider.php:40`                                 | frontend-developer                     | - (PM to assign) | resolved |
| 3   | Minor    | **Two dead links still show the form.** When the inviter was deactivated or lost access, or the email already has an account, the page shows "Join {brand}". The user chooses a password, submits and only then reads "This invitation can no longer be accepted" or "An account with this email already exists". The form stays, so they can keep retrying, which runs into finding 1. The criterion names only expired, revoked and used links, so it is still met. Fix: hide the form once `errors.token` is set, or run the same checks in `show()`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | `resources/js/pages/auth/accept-invitation.tsx:138`; `app/Modules/Platform/Http/Controllers/AcceptInvitationController.php:33` | frontend-developer                     | - (PM to assign) | resolved |
| 4   | Minor    | **Focus and announcements after a failed submit.** (a) Submitting with the button disables it while it has focus, so focus falls to the page body and a keyboard user starts again from the top. (b) Name and password errors have no live region, so a screen reader is not told that the submit failed; only the token error has `role="alert"`. (c) If the link dies while the form is open, the whole form disappears, focus falls to the body and nothing is announced. Fix: on error, focus the first invalid field; when the form is replaced, focus the heading or put the message in an alert. (a) and (b) come from the starter pattern and probably affect the sibling auth pages, which were not tested.                                                                                                                                                                                                                                                                                                       | `resources/js/pages/auth/accept-invitation.tsx:101`, `:117`, `:143`, `:51`                                                     | frontend-developer                     | - (PM to assign) | resolved |
| 5   | Minor    | **One leftover of registration in the copy.** The email verification page says the link was sent to "the email address you provided during registration". Nobody registers any more; a user reaches this page after changing their email in the profile. Fix: "to your email address".                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | `resources/js/pages/auth/verify-email.tsx:17`                                                                                  | frontend-developer                     | - (PM to assign) | resolved |
| 6   | Minor    | **Test gaps.** No test covers an invitation without a name (`invitation.name` null, which switches the page's focus and default value), or that the page after a refused submit still carries the invitation and the error. A POST by a signed-in user is also untested. All were correct in the browser or in code, except the signed-in POST, which was not tried.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | `tests/Feature/Modules/Platform/AcceptInvitationTest.php:26`, `:173`, `:185`                                                   | tester                                 | - (PM to assign) | resolved |

## Notes

- **Signed-in visitors** are sent to the dashboard without a word, as the
  `guest` middleware in DES-0003 implies. On a shared computer, an invited
  person can land in a colleague's session and think they have joined.
  Question for the architect: show "You are signed in as ... Log out to accept
  this invitation" instead?
- `expiresAt` is sent to the page but never shown. Show it or drop it.
- The read-only email looks the same as an editable field. The reset-password
  page does the same.
- The comments in `AcceptInvitationController` and `routes/web.php` still
  say the page "is TASK-0025", as if it were not built.
- The token is in the URL path, so it appears in web server access logs, as
  already noted in REV-0014.

## Test quality

Good for the backend contract. Every unusable link state is a dataset case
with the exact message, and refusals compare full state. The component
assertion now fails if the page file is missing. The project has no browser or
component tests, so what the page renders is covered only by manual checks.

## Acceptance criteria coverage (QA)

| Criterion                                                                         | Code                                                          | Test                                                                      | Status                                 |
| --------------------------------------------------------------------------------- | ------------------------------------------------------------- | ------------------------------------------------------------------------- | -------------------------------------- |
| A valid link shows the email and a set-password form; submitting logs the user in | `accept-invitation.tsx`, `AcceptInvitationController`         | `AcceptInvitationTest` (page props, acceptance); form seen in the browser | Met                                    |
| Expired, revoked or used links show a clear message and no form                   | `accept-invitation.tsx:51`                                    | `AcceptInvitationTest` (props per state); no form seen in the browser     | Met                                    |
| `register.tsx` and all links to registration removed; no sign-up link on login    | Files deleted; search of `resources/js` and `resources/views` | `RegistrationTest` (404 on GET and POST); links by search only            | Met (one leftover sentence, finding 5) |
| `npm run check` and `npm run types:check` pass                                    | -                                                             | Reported by the main session, not rerun here                              | Met as reported                        |

## Verdict

**GO WITH FOLLOW-UPS.** Every acceptance criterion is met and the main flow
works from the link to the dashboard.

- Findings 1 and 2 should be fixed before the first client install, because
  together they affect ordinary users on their first screen.
- Findings 3-6 are for `project-manager` to place.

The task status was left `in-review`; the main session updates the task and
the board together.

## Resolution log

- 2026-12-21 - Review written; findings 1-6 open.
- 2026-12-21 - main session: finding 1, the page part: a limited submit now shows "Too
  many attempts. Wait a minute and try again." and keeps what was typed. The
  limit itself (10 a minute, GET and POST together) is unchanged and waits for
  a decision, because DES-0003 sets it; opening a link while limited still
  shows the plain 429 page.
- 2026-12-21 - main session: findings 2-6 fixed. 2: a hint in words from
  `passwordRules`, also on the reset-password page. 3: a refused submit now
  replaces the form with the reason. 4: focus moves to the first invalid
  field, or to the message when the form is replaced or the submit is limited.
  5: copy changed. 6: three cases added. The unused `expiresAt` prop and the
  outdated comments are gone. Checked in the browser with the production
  password rules, not with a screen reader. The question about signed-in
  visitors stays with `software-architect`.
- 2026-12-21 - main session: finding 1 resolved: the user chose 30 requests a
  minute; code, test and DES-0003 updated. Findings 1-6 resolved; review
  resolved.
