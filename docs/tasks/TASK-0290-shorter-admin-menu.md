---
id: TASK-0290
title: Make the admin menu shorter and searchable
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: none
depends_on: [TASK-0021]
created: 2026-12-29
updated: 2026-12-29
related: [DES-0002]
tags: [admin, navigation, ui]
---

# TASK-0290: Make the admin menu shorter and searchable

## Description

The admin side menu listed every page at once, so finding one took a lot of scrolling. Design: [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md), "Admin panel".

## Acceptance criteria

- [x] One group is open at a time, first the group of the open page.
- [x] A search field finds pages by their name or the name of their group.
- [x] The menu stays in view beside a long page.
- [x] Phones get the same menu in a sheet.
- [x] Pages for leads and for bookings have groups of their own.

## Implementation notes

- Files/areas: `resources/js/components/admin/admin-menu.tsx`, `resources/js/layouts/admin/layout.tsx`, `app/Modules/Platform/Enums/AdminGroup.php`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing
- [x] `vendor/bin/pint --dirty --format agent` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Tried in a browser at desktop and phone size.

## Outcome

No route or permission changed.
