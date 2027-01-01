---
id: TASK-0410
title: Show the jobs of a day on a map
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0221]
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0041, DES-0022]
tags: [scheduling, dispatch, map, phase-2]
---

# TASK-0410: Show the jobs of a day on a map

## Description

The missing part of feature #59: the dispatch board on a map inside the CRM. Design:
[DES-0041](../designs/DES-0041-dispatch-map.md).

## Acceptance criteria

- [x] The map shows the jobs of a day by technician, numbered in their order, and the business.
- [x] A job is chosen on the map or in the list, opened, and given to another technician.
- [x] Jobs without an address, or with one Google does not know, are named.
- [x] Without a connected account there is no map, and the board works as before.
- [x] Only the page of the map may load from Google.
- [ ] Checked with a real Google account.

## Implementation notes

- Files/areas: `app/Modules/Scheduling`, `app/Modules/Integrations/Adapters/GoogleMaps`,
  `app/Http/Middleware/AddSecurityHeaders.php`, `resources/js/pages/scheduling/dispatch-map.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`vendor/bin/pest tests/Feature/Modules/Scheduling/DispatchMapTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built with simulated answers of Google. Checked by tests and in a browser with a stand-in for Google's script, on a desktop and a phone size, not with a real Google account.

## Outcome

Dispatch, Map. Connected under Admin, Integrations, Connections, Google Maps, where the steps at Google are listed.
