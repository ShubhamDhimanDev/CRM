---
id: TASK-0139
title: Build the settings pages for repeat leads, channels and task types
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [124]
depends_on: [TASK-0053, TASK-0054]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0002, DES-0007]
tags: [m4, leads, activities, settings, ui]
---

# TASK-0139: Build the settings pages for repeat leads, channels and task types

## Description

Plan row #124. DES-0007 has the settings `leads.capture`, `leads.channels` and `activities.task_types`; no page could change them. See [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md), [DES-0007](../designs/DES-0007-crm-core-domain-schema.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #124. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] Hours in which a lead joins the open deal, and the source of leads entered by hand.
- [x] Channels and task types can be added, renamed, ordered and removed; saved ones keep their key.
- [x] The channel for leads no rule matches cannot be removed, nor one that a rule or source still uses.
- [x] Only roles with the settings permission of the module open the pages.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/{leads,activities}/admin/settings/`, the settings classes of both modules.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - built the three pages and the checks when a channel is removed. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL and real queue workers. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Pages `leads/admin/settings/{capture,channels}.tsx` and `activities/admin/settings/task-types.tsx`; the list editor `components/admin/named-key-list.tsx` with `lib/named-keys.ts`.
- `Leads/Queries/ChannelUses.php`: what still uses a channel.
- A task type that a rule uses can be removed: the rule then makes tasks of the first type.
