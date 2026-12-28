---
id: TASK-0154
title: Redesign the whole CRM and add page loaders and transitions
type: task
status: in-review
owner: frontend-developer
priority: high
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-28
related: [ADR-0004, ADR-0005, DES-0001, DES-0002]
tags: [ui, design, motion, dashboard, brand]
---

# TASK-0154: Redesign the whole CRM and add page loaders and transitions

## Description

The user asked to redesign the whole CRM after a screenshot, and to add page
loaders and transition animations. The screenshot gives the visual language
only: a tinted canvas with one large rounded shell, a black pill bar on top, a
rail of round menu buttons, large light figures, white cards and one bright
accent. Its brand, people and features that the CRM does not have (a video
call) are left out. The name, logo and colours still come from the brand
settings ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)).

## Acceptance criteria

- [x] Every page group uses the new look in light and dark: dashboard, lists, records, board, tasks, quotes, invoices, catalogue, calendar, imports, notifications, settings, admin, sign-in, customer and error pages.
- [x] Pages are usable at 390, 768 and 1440 px; only tables, the board and rows of cards scroll sideways, inside themselves.
- [x] The accent and primary colours of the brand settings still drive the look; the accent is only a fill under a readable foreground.
- [x] The dashboard has "New leads" and "Your day's tasks" through the dashboard registry, with visibility, permissions and module switches.
- [x] There is a first-load screen, a progress bar in the brand accent, page transitions that do not replay on filters, and all motion stops with `prefers-reduced-motion`.
- [x] No function, menu item or visible label is removed; no new npm or composer packages.

## Implementation notes

- Tokens and utilities: `resources/css/app.css` (`panel`, `panel-empty`, `page-header`, `text-display`, `lift`, motion). A `panel` inside another card or a dialog becomes a grey area by itself.
- Shell: `layouts/app/app-sidebar-layout.tsx`, `components/app-top-bar.tsx`, `components/ui/sidebar.tsx`; the rail is closed until somebody opens it, and then that choice is kept.
- Motion: `components/page-transition.tsx` (keyed on page component and path), `hooks/use-sliding-indicator.ts`, `lib/motion.ts`, `views/partials/splash.blade.php`. The splash hides itself with CSS when the scripts do not arrive.
- Record pages: `RecordColumns` and `RecordColumn` in `components/record-details.tsx`.
- Dashboard: `Leads\Queries\NewLeads`, `Activities\Queries\DayTasks`.
- The default accent is now `#C5F56B`. Installs store their brand settings when they are installed, so an existing install keeps its accent until an admin changes it under Admin, Brand. It is not migrated, because the old default cannot be told from a choice.
- The accent is no longer checked against the page background, because it is never text; its foreground is computed and always reaches 4.5:1. `BrandTheme` checks the primary colours against the new backgrounds.
- Fonts: Outfit and Figtree, both under the SIL Open Font License 1.1, are served from `resources/fonts/` with their license files. Before, the build fetched its font from a font service.
- PDF and email templates and the embedded lead form are unchanged. Buttons in staff emails use the accent, so a new install has lime buttons with dark text.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - frontend-developer - created on the user's request and built. New tests for the two dashboard sections: `tests/Feature/Modules/Leads/NewLeadsSectionTest.php` and `tests/Feature/Modules/Activities/DayTasksSectionTest.php`; the brand tests follow the new default accent and backgrounds.
- 2026-12-28 - frontend-developer - looked at the pages in Chromium with demo data in light and dark at 390, 768 and 1440 px (not every page in every combination): no sideways page scroll and no script errors. Tried dragging a deal on the board, completing a task on the dashboard, searching a list, closing a dialog, reduced motion, and a page whose scripts do not load. A dark blue accent with a red primary colour was tried too. Not tried in Safari or Firefox, or with a screen reader.

## Outcome

New look on every page, with the shared parts in `resources/css/app.css`,
`resources/js/components/ui/` and the layouts, so new pages get it by using
them. New dashboard sections `leads.new` and `activities.day`. No routes and no
database changes.
