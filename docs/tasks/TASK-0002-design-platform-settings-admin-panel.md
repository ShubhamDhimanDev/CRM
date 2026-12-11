---
id: TASK-0002
title: Design platform settings, branding delivery, admin panel and registries
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [2]
depends_on: [TASK-0001]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0004, ADR-0005, ADR-0006, ADR-0009, DES-0002]
tags: [m0, design, platform, settings, branding]
---

# TASK-0002: Design platform settings, branding delivery, admin panel and registries

## Description

Design the Platform-owned settings store and settings service, how brand settings reach every Inertia page, the admin panel structure, and the module, navigation and settings-section registries (ADR-0004 section 2.1 and 3, ADR-0006 section 7). Gates TASK-0014, TASK-0016, TASK-0018, TASK-0021, TASK-0022 and TASK-0035.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #2. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, #67.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines the settings storage (table plus typed settings classes), key naming, defaults, caching and explicit invalidation on write; brand values are never read from `config()` (`APP_NAME` is only a fallback).
- [x] Lists the Phase 1 settings sections: brand (name, logo, favicon, colours), locale/timezone/formats, currency and tax rates (inclusive or exclusive), business identifiers, numbering patterns, payment terms and bank details, modules.
- [x] Defines the frontend contract: shared prop names, CSS variable names for colours (Tailwind v4 tokens), logo/favicon storage disk and URLs, the PWA manifest source.
- [x] Defines the module, navigation and settings-section registry APIs so core modules and extensions register the same way (ADR-0006 section 7).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md).
- Module enablement is install-wide data edited by Owner/Admin (ADR-0009 section 5).

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [ ] Schema section by `database-engineer` (when the description says so) - not required by this task; DES-0002 has a small draft `settings` table for `database-engineer` to confirm in TASK-0014
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: TASK-0001 done (DES-0001 approved); moved to `todo`.
- 2026-12-10 - software-architect - started.
- 2026-12-10 - software-architect - draft complete: [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md) (status `draft`), indexed in `docs/designs/README.md`. Covers the settings store (one row per group, typed settings classes, defaults merged on read, one cache key with after-commit invalidation), Phase 1 settings groups, branding delivery (shared props, CSS variables, brand images, root view, PWA manifest), the admin panel and the module, navigation and settings-section registries. Moved to `in-review`; `done` requires the user to approve DES-0002.
- 2026-12-10 - main session - the user approved DES-0002 ("Approve all three"); DES `approved`; task `done`.

## Outcome

Delivered [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md), approved by the user on 2026-12-10. The draft `settings` table is confirmed by `database-engineer` in TASK-0014.
