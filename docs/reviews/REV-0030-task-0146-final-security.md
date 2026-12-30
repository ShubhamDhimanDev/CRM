---
id: REV-0030
title: Security review - TASK-0146 final review of Phase 1
type: review
kind: security
status: open
verdict: PASS WITH FINDINGS
owner: security-analyst
created: 2026-12-30
updated: 2026-12-30
related:
    [
        TASK-0146,
        PLAN-0001,
        REQ-0001,
        DES-0003,
        REV-0021,
        REV-0022,
        REV-0023,
        REV-0024,
        REV-0025,
    ]
tags: [m4, security]
---

# REV-0030: Security review - TASK-0146 final review of Phase 1

## Scope

[TASK-0146](../tasks/TASK-0146-final-security-review.md): the whole release. REV-0021 to REV-0025 cover the code up to `cd3c80f` (PR 13). This review reads what changed after that, up to `e3c88ce`: the customer portal, the product finder and unfinished forms, email campaigns with consent, sequences and unsubscribing, companies and vehicles, credit notes and refunds, stock and promotions, service reminders, ad spend, lead scoring and backups. It then checks sign-in, rights and packages of the whole release.

Everything was tried on a local copy with demo data. The test server got one ordinary request for the login page, to read its headers.

### Not covered: no real accounts are connected yet

These parts were read, and their tests use stand-ins. They need a check with the real account before customers use them:

- **Stripe:** paying online, the messages Stripe sends back, refunds.
- **Meta:** leads from Meta lead forms.
- **Google:** connecting a mailbox, reading and sending its email.
- **Outgoing email** through the real mail server, and the copies of backups on another server.

## Checks run

| Check                 | Command or method                                                                                                         | Result                                                       |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| Tests with the fixes  | `php artisan test --parallel`                                                                                             | 3181 passed, 13 skipped                                      |
| Types and style       | Larastan, Pint, `npm run check`, `tsc`, build                                                                             | clean                                                        |
| PHP packages          | `composer audit`                                                                                                          | 7 advisories in 4 packages; now none                         |
| Browser packages      | `npm audit`                                                                                                               | 1 high, in the build tool; now none                          |
| Records of colleagues | An agent and a technician opened every contact, deal, quote, invoice, booking and task                                    | only their own opened                                        |
| Changes by others     | An agent and a technician sent every kind of change without content, and about 30 with content, to records of a colleague | none accepted                                                |
| Without signing in    | Every address of the CRM                                                                                                  | only the public pages answered                               |
| Pages in a browser    | About 150 pages as the Owner, with the new content policy                                                                 | nothing blocked, except outside files of the bare `/up` page |
| Secrets               | Search of the whole git history for keys of Stripe, Google, Meta, GitHub, AWS and Slack                                   | only made-up values in tests                                 |

## Looked at and found sound

- **Portal:** links are random, stored as a hash, work once and for 30 minutes. The answer does not tell whether an address is known. A customer reaches only the documents of contacts with exactly their address.
- **Public forms and product finder:** limits on size and number, no cost, stock or article number in the answers, and texts are never read as HTML. A form cannot change an existing contact.
- **Campaigns:** agreement belongs to an address, unsubscribing always wins, and a sender reaches only contacts they may see.
- **Refunds and credit notes:** locked while they are made, so an amount cannot be paid back twice.
- **Files:** photos and signatures are made anew from the upload and stay on the private disk. Backups are outside the public folder.
- **Claude connection:** goes through the same rights as the pages.
- **Raw SQL** uses bound values or constants only.

## Findings

| #   | Severity | Finding                                                                                                                                                                  | Location                                       | Owner             | Fix task  | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------- | ----------------- | --------- | ------ |
| 1   | Medium   | Known problems in `egulias/email-validator`, `league/commonmark`, `masterminds/html5` and `nette/utils`. The email problem could not be used through the CRM's checks    | `composer.lock`                                | backend-developer | TASK-0146 | fixed  |
| 2   | Medium   | No content policy: if a script ever got into a page, the browser would run it                                                                                            | `AddSecurityHeaders`                           | backend-developer | TASK-0146 | fixed  |
| 3   | Low      | Browsers were not told to stay on HTTPS                                                                                                                                  | `AddSecurityHeaders`                           | backend-developer | TASK-0146 | fixed  |
| 4   | Low      | "Forgot password" and "reset password" had no limit for one address, and one address could try passwords on many accounts                                                | `FortifyServiceProvider`, `config/fortify.php` | backend-developer | TASK-0146 | fixed  |
| 5   | Low      | Known problems in the build tool `vite-plus`. It is not part of the installed CRM                                                                                        | `package.json`                                 | devops-engineer   | TASK-0146 | fixed  |
| 6   | Low      | Staff who may edit a contact but not see its invoices could put their own email address on it and then enter the portal as that customer. The change is in the audit log | `ContactRequest`, `app/Modules/Portal`         | backend-developer | TASK-0146 | fixed  |

## Accepted risks and recommendations

- The content policy allows inline styles, because the interface components add them, and pictures from any HTTPS address, for previews of emails.
- The HTTPS rule lasts 30 days in a browser. An install that loses its certificate cannot be opened by those browsers until it is renewed.
- An agreement to marketing emails comes from one tick, without a confirming email, so somebody can tick it for another person's address. Unsubscribing always works.
- An email the CRM sends by itself, such as a payment reminder, goes to the address the contact has at that moment, also while that address waits for approval in the portal. The change is in the audit log.
- The two workflows on GitHub pin different versions of the same setup steps. Bring them in line with the next update.
- The server key for the deploy (REV-0025) was not looked at again.

## Verdict

PASS WITH FINDINGS. All findings are fixed. Stripe, Meta, Google and real email need a check once they are connected.

## Resolution log

- 2026-12-30 - findings 1 to 5 were fixed in the same change, with tests for 2, 3 and 4.
- 2026-12-30 - finding 6: the user chose to close the gap. A changed address opens the portal only after an approval (DES-0031 P13), with tests for editing, merging, importing and erasing.
