---
id: TASK-0043
title: Audit and complete the M0 foundation tests
type: task
status: backlog
owner: tester
priority: medium
plan: PLAN-0001
plan_rows: [36]
depends_on: [TASK-0015, TASK-0017, TASK-0018, TASK-0019, TASK-0020, TASK-0025]
created: 2026-12-10
updated: 2026-12-22
related: [REQ-0001, ADR-0005, ADR-0009]
tags: [m0, tests, platform]
---

# TASK-0043: Audit and complete the M0 foundation tests

## Description

Review the tests written in M0 and add what is missing for the foundations' failure modes.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #36. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, #65, A3.

## Acceptance criteria

- [ ] An architecture test fails if spatie's role/permission write APIs are used outside the Platform module.
- [ ] Tests prove settings cache invalidation, module 404s and Gate denial for disabled modules, own/team visibility helpers, and audit entries for every authorization change.
- [ ] Tests prove `/register` is unavailable and the invitation flow rejects expired, revoked and used links.
- [ ] The full suite passes with `php artisan test --compact`; results are recorded in the activity log.

## Implementation notes

- Files/areas: `tests/Unit/Architecture/`, `tests/Feature/Modules/Platform/`, `tests/Feature/Auth/`.
- Depends on: [TASK-0015](TASK-0015-audit-log-writer.md), [TASK-0017](TASK-0017-install-permissions-registry.md), [TASK-0018](TASK-0018-module-registry-navigation.md), [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0020](TASK-0020-invitation-only-user-admin.md), [TASK-0025](TASK-0025-invitation-acceptance-page.md).
- Read the `testing-best-practices` skill first.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - the user postponed tests during development; add them here. TASK-0023: page access, disabled modules' permissions hidden, the delegation limits D2-D4 over HTTP, a saved matrix applying on the next request, scope and yes/no values, new role keys, deleting a role. TASK-0026: page access, order, each filter, days in the install time zone, redacted values. TASK-0034: the pages exist (component checks), the browser check of the bell and both pages.
- 2026-12-21 - main session - also postponed, TASK-0042: a browser and keyboard check of the table, filters, columns and views on the first M1 list. The project has no JavaScript test runner in use for `lib/list-state.ts` and `lib/list-filters.ts`.
- 2026-12-21 - main session - also postponed, TASK-0030: page access (403 without `platform.custom_field.update`, 404 for an unknown record type), adding, editing, moving, archiving and restoring over HTTP, keys and option values made from names (clashes, digits first, no Latin letters), whole-number settings stored as integers, no audit entry when only the JSON key order differs, `layoutFor()` with archived options and relative dates, tag suggestions for guests and staff; a browser and keyboard check of the page, the options editor and the tag input.
- 2026-12-21 - main session - also postponed, TASK-0035: the manifest with and without brand settings, no session cookie and the 304 answer; by hand, over HTTPS: installing on Android Chrome and on an iPhone, the offline page, the install button, and the sidebar, settings, sign-in and admin pages at 360 px (the admin menu stands above every page there and has grown long).
- 2026-12-21 - main session - also postponed, TASK-0032: the list in its activity log as real tests, plus a missing or unknown event id, a body over 1 MB, an unknown provider, the rate limit per sender, a job lost before the queue, a worker stopped halfway, pruning after 30 and 90 days, who gets each alert, and a provider without a health checker.
- 2026-12-21 - main session - also postponed, TASK-0036: the list in its activity log as real tests (they need `OPENSSL_CONF` on Windows), plus the limit of ten devices, moving a browser to another user, and a deactivated user; by hand, over HTTPS: a real push to Chrome, Edge, Firefox, Android and an iPhone with the CRM on its home screen, opening the page from it, blocked notifications, and signing out.
- 2026-12-22 - main session - also postponed, the fixes for REV-0007 findings 1, 2 and 5 and REV-0009 finding 7: with a module off, an undeclared ability of it, an ability with one of its records as second argument, and a guest check on its record are refused; `can:` listed before `module:` answers 404; the app refuses to start with a wrong record type alias and with a permission of an unregistered module.
- 2026-12-22 - main session - also postponed, TASK-0046: `Money` (accepted and refused forms, four-place limit, rounding half away from zero per currency) and `AsMoney` (SQLite `int`/`float` reads, rounded writes, no currency set); migrations create and roll back the six tables; factory states (won, lost, stage created when missing, email or phone only); `DealMoneyValues` locks the currency once a deal has a value; contacts and deals are audited.
- 2026-12-22 - main session - also postponed, TASK-0047: the twelve tables create and roll back; `LeadSubmission` pruning (30 and 365 days); `activities.occurred_at` keeps milliseconds; `Task` visibility for owner and creator; unique keys on (`source_id`, `external_id`), (`origin`, `origin_ref`) and `lead_attributions.deal_id`; `LeadSource` audit redacts `public_key`; factory states.
- 2026-12-22 - main session - also postponed, TASK-0048: list registry (definition rules, contributions hidden when their module is off, items hidden without permission, `cf.` and `tags` items); `ListQuery` (visibility, each filter kind, NULL-safe and custom field sorts across cursor pages, one query per shown relation, refusal of unknown filter, operator, value, column and sort, saved view missing and empty parts, stale keys); saved view endpoints (owner only for personal views, share permission for shared ones, another user's view is not found, shared changes audited).
- 2026-12-22 - main session - also postponed, TASK-0049: phone numbers to E.164 (default region from the business country, else the locale; unparseable gives null); email normalised; display name order; a contact without name, email or phone refused; `FindOrCreateContact` matching by email then phone, filling empty fields only and skipping merged-away contacts; created, updated and deleted audited and the events dispatched after commit; a refusing `ContactDeletionGuard`; a contributor widening view but not update or delete; `own` and `team` isolation on `/contacts` and `/contacts/{contact}`; the form saving custom fields and tags; contact list filters (text, owner, team, created dates in the install timezone).
- 2026-12-22 - main session - also postponed, TASK-0050: generated and given keys (malformed, taken, `_2` suffix, non-letter start); exactly one default pipeline and refusing an archived one; stage shape on create; new stages before won and lost; won/lost not addable or archivable; purposes registered, open-only, one per pipeline, kept when the module is off; required fields `value` and active `cf.` keys only; stage and pipeline reorder (wrong id sets refused, one audit entry); archive refusals (default pipeline, open deals, last open stage, deals in the stage); unarchive with a taken purpose; settings defaults; the `pipelines` pack section (generic seeded, mobile-service pending, adopted existing key); admin routes need `pipelines.pipeline.update`.
- 2026-12-22 - main session - also postponed, TASK-0051: `CreateDeal` defaults (default pipeline, first open stage, title from the contact, owner from the actor, team from the owner) and refusals (no contact, archived pipeline, closed or archived stage, negative value, no currency, inactive owner); one stage history row on create; value rounded to the currency; `UpdateDeal` saving custom fields and tags; `ChangeDealOwner` events and no-op; `DeleteDeal` with a refusing guard and `DealDeleted`; contact deletion refused while deals exist; contact visible through a visible deal (list and page) and not editable through it; deal permission defaults per role; list default filter (open only, empty `filters` shows all, saved views unaffected, `ListRegistry` refusing a bad default) and the frontend address with defaults; `ListFilters` helpers and `ContactList` behaving as before; deal routes for own, team and all scopes; `DealPanelRegistry` ordering, module and permission checks.

## Outcome

_Filled in when done or cancelled._
