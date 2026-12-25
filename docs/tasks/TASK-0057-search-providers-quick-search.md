---
id: TASK-0057
title: Build quick search and the contact and deal search providers
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [54]
depends_on: [TASK-0049, TASK-0051]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, search, backend]
---

# TASK-0057: Build quick search and the contact and deal search providers

## Description

Part 2 of 2 of plan row #54. One search that works on MySQL and SQLite, used by the top-bar search and the list search boxes. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#quick-search-k11-k12), K11 and K12.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #54. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [x] Platform `SearchProviderRegistry` and `FullTextSearch` exist: FULLTEXT in boolean mode on MySQL (operators stripped, prefix terms, short terms by prefix `LIKE`), `LIKE` on SQLite.
- [x] The contacts provider matches name, email prefix, phone prefix and searchable custom text fields; the deals provider matches title, contact matches, a numeric deal id and searchable custom text fields.
- [x] Every provider applies `visibleTo`; the top-bar endpoint returns 5 results per enabled provider the user may use.
- [x] The contacts and deals lists use the same providers for their search box.
- [x] A term with `@` or other boolean operators does not cause a database error.

## Implementation notes

- Files/areas: `app/Modules/Platform/Contracts/SearchProviderRegistry.php`, `app/Modules/Platform/Queries/FullTextSearch.php`, providers in Contacts and Pipelines.
- Depends on: [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0049 and TASK-0051 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - started (chosen by the user).
- 2026-12-23 - main session - built the shared text search, the provider registry, the contact and deal providers, `GET /search`, and the search box of the lists.
- 2026-12-23 - main session - a throwaway test (what each provider finds, visibility, permission, odd characters, the lists' search, and the SQL text generated for MySQL) passed and was deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. The search was never run on a real MySQL server or opened in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `Platform/Queries/FullTextSearch` runs the text search; a provider implements `Platform/Contracts/SearchProvider` and is registered in `SearchProviderRegistry`. Providers: `ContactSearch` and `DealSearch`.
- `GET /search?term=` (`platform.search`) returns `{groups: [{key, label, results: [{id, title, detail, url}]}]}`: at most 5 results per provider, none for a term under 2 characters, 422 over 100. TASK-0070 builds the top bar on it.
- Lists: `ListDefinition::$searchProvider` gives a list a search box; the term is the `search` part of the address and `listState.search`. Saved views do not keep it. The box is in `ListView`, so `/contacts` has it now and `/deals` gets it with its page.
- Text fields have a new setting, `searchable` ("Find records by this field in the search"). The mobile-service pack sets it on `vehicle_registration` for new installs.
- On MySQL, words under 3 letters and the index's stopwords (such as "will") are not in the full-text index. They are matched with `LIKE`: within what the other words find, or as the start of the name when there are no others.
- A deal is also found by `#123`. A phone number is matched from 4 digits, with or without the country code; without it the brand's country must be set.
