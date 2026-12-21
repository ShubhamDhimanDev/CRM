---
id: TASK-0035
title: Make the CRM an installable web app
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [30]
depends_on: [TASK-0022]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0004]
tags: [m0, pwa, ui]
---

# TASK-0035: Make the CRM an installable web app

## Description

Add a web app manifest generated from brand settings, a small hand-written service worker, icons and an install prompt, and check that the existing layouts work at 360 px.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #30. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #67.

## Acceptance criteria

- [ ] The manifest uses the brand name, colours and icons from settings and is served by a route (feature test).
- [ ] The service worker registers on supported browsers, has no offline data caching of CRM records, and is ready for push events.
- [ ] The app passes the browser installability check on Android Chrome and can be added to the iOS home screen (manual check recorded in the activity log).
- [ ] Starter-kit layouts (sidebar, settings, auth) are usable at 360 px width.

## Implementation notes

- Files/areas: `public/` (service worker), `resources/views/app.blade.php`, `resources/js/`, `app/Modules/Platform/routes/web.php` (manifest route).
- Depends on: [TASK-0022](TASK-0022-branding-delivery-frontend.md).
- `vite-plugin-pwa` is not approved; use a hand-written service worker.

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built the manifest route, the service worker with an offline page, the "Install app" button, neutral fallback icons and two small fixes for narrow screens (breadcrumbs next to the bell, settings pages). The manifest route was called once from the command line: 200 without a cookie, 304 on a repeat. Existing checks pass: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build. Open: the manifest feature test, installing on Android and iPhone, and the check at 360 px. Postponed by the user, so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

- **Manifest:** `GET /manifest.webmanifest` (`WebManifestController`, `BrandAssets::manifest()`), without the `web` middleware group, so without a session. The ETag is a hash of the contents instead of the settings' `updated_at` (DES-0002), so a changed `APP_NAME` counts too.
- **Icons:** the uploaded brand icon; until there is one, `public/app-icon-192.png` and `app-icon-512.png`. Deviation from DES-0002: an uploaded icon is `any`, not `any maskable`, because phones cut the corners off a maskable icon and a logo may reach its edges. `apple-touch-icon.png` showed the starter kit's logo and now shows the neutral icon; `favicon.ico` and `favicon.svg` still show it.
- **Service worker:** `public/sw.js` keeps only `offline.html`, never pages or records. It already shows pushes with the payload `{title, body, url, tag}` (DES-0008) and opens their link; TASK-0036 adds the subscription and the sending. Raise the number in `OFFLINE_CACHE` when `offline.html` changes.
- **Install button:** in the sidebar, only where the browser can install the app. On iPhone and iPad it explains the share menu.
- Browsers install apps and run service workers only over HTTPS (or on localhost).
