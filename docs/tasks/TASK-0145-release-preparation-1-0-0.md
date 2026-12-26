---
id: TASK-0145
title: Prepare release 1.0.0
type: task
status: in-progress
owner: devops-engineer
priority: medium
plan: PLAN-0001
plan_rows: [112]
depends_on: [TASK-0143]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, ADR-0008]
tags: [m4, release, docs]
---

# TASK-0145: Prepare release 1.0.0

## Description

Plan row #112. Version, changelog and upgrade notes of the first release. See [ADR-0008](../decisions/ADR-0008-release-versioning-support-policy.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #112. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] `docs/guides/changelog.md` has a section for 1.0.0.
- [x] `config/crm.php` says 1.0.0.
- [ ] The section is complete and has the date of the release.
- [ ] Upgrade notes were followed once on staging.

## Implementation notes

- File: [changelog.md](../guides/changelog.md).
- Depends on: [TASK-0143](TASK-0143-mysql-full-test-run.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - wrote the changelog and the upgrade notes as a draft; the rest follows with the release.

## Outcome

_Filled in when done or cancelled._
