---
id: TASK-0057
title: Build quick search and the contact and deal search providers
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [54]
depends_on: [TASK-0049, TASK-0051]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, search, backend]
---

# TASK-0057: Build quick search and the contact and deal search providers

## Description

Part 2 of 2 of plan row #54. One search that works on MySQL and SQLite, used by the top-bar search and the list search boxes. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#quick-search-k11-k12), K11 and K12.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #54. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] Platform `SearchProviderRegistry` and `FullTextSearch` exist: FULLTEXT in boolean mode on MySQL (operators stripped, prefix terms, short terms by prefix `LIKE`), `LIKE` on SQLite.
- [ ] The contacts provider matches name, email prefix, phone prefix and searchable custom text fields; the deals provider matches title, contact matches, a numeric deal id and searchable custom text fields.
- [ ] Every provider applies `visibleTo`; the top-bar endpoint returns 5 results per enabled provider the user may use.
- [ ] The contacts and deals lists use the same providers for their search box.
- [ ] A term with `@` or other boolean operators does not cause a database error.

## Implementation notes

- Files/areas: `app/Modules/Platform/Contracts/SearchProviderRegistry.php`, `app/Modules/Platform/Queries/FullTextSearch.php`, providers in Contacts and Pipelines.
- Depends on: [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0049 and TASK-0051 built (`in-review`); moved to `todo`.

## Outcome
