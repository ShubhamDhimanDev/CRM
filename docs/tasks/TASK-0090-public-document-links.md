---
id: TASK-0090
title: Build the public links to documents
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [76]
depends_on: [TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009]
tags: [m2, platform, public-links, security]
---

# TASK-0090: Build the public links to documents

## Description

Plan row #76. The safe link a customer gets to a quote or invoice. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (T8, Public links).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #76. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #42, #45, #46.

## Acceptance criteria

- [x] `IssuePublicLink` returns the active link of a record and purpose or creates one: a random token, stored as a hash for lookup and encrypted for sending again.
- [x] `/p/{token}` hands over to the module that registered the purpose; an unknown, expired or revoked link shows a plain page that it is no longer valid (410).
- [x] Views are counted, with first and last time, without losing any when two come at once.
- [ ] The route needs no sign-in, is limited per address, is not indexed by search engines, and the token does not reach logs or the referrer.
- [x] Links can be revoked per record and purpose; a switched-off module answers as if the link were invalid.

## Implementation notes

- Files/areas: `app/Modules/Platform/Actions/IssuePublicLink.php`, `app/Modules/Platform/Queries/ResolvePublicLink.php`, `app/Modules/Platform/routes/`.
- Depends on: [TASK-0085](TASK-0085-communications-catalogue-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0085 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built `PublicLinkRegistry`, `PublicLinkHandler`, `IssuePublicLink`, `RevokePublicLinks`, `ResolvePublicLink`, the middleware `public_link`, the page `/p/{token}` and the layout of public pages. Design changes recorded in DES-0009. The criterion on logs stays open: the app logs no token, but the web server's access log must mask `/p/...`, which belongs to the server setup (TASK-0040). Checked with a throwaway test (issuing again, revoking, expiry, an unreadable token, headers, counting, staff not counted, five reasons to refuse, a module address with the wrong purpose, the limit); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. The page was not opened in a browser; two views or two sends at once were not tried on MySQL. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Platform/Actions/IssuePublicLink.php`, `app/Modules/Platform/Actions/RevokePublicLinks.php`, `app/Modules/Platform/Actions/RecordPublicLinkView.php`, `app/Modules/Platform/Contracts/PublicLinkHandler.php`, `app/Modules/Platform/Contracts/PublicLinkRegistry.php`, `app/Modules/Platform/Queries/ResolvePublicLink.php`, `app/Modules/Platform/Http/Middleware/OpenPublicLink.php`, `app/Modules/Platform/Http/Controllers/PublicLinkController.php`, `resources/js/layouts/public-layout.tsx`, `resources/js/pages/public/link-invalid.tsx`.

Notes for the next tasks:

- No purpose is registered yet: TASK-0102 (quote) and TASK-0109 (invoice) add the handlers and their pages.
- `app(IssuePublicLink::class)->handle($invoice, 'billing.invoice_view')->url()` is the address for the email. It locks the record, so call it inside or outside a transaction, but only for a stored record.
- `viewed()` runs on every counted view; setting an invoice to viewed once is up to the handler (conditional update).
- Further addresses: `Route::post('p/{token}/accept', ...)->middleware(['throttle:public-links', 'public_link:quotes.view'])` in the module's web routes, and `OpenedPublicLink::of($request)` in the controller.
- A page in a folder `public/` (`resources/js/pages/quotes/public/...`) gets the public layout.
- An address stays valid after the key change only for whoever has it; sending again then makes a new link.
