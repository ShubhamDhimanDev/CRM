---
id: TASK-0022
title: Deliver brand settings to the frontend
type: task
status: done
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [20]
depends_on: [TASK-0016]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0004, ADR-0005]
tags: [m0, branding, ui]
---

# TASK-0022: Deliver brand settings to the frontend

## Description

Apply brand settings on every page: name, logo, favicon and colours as CSS variables read by the Tailwind v4 theme, with logo and favicon upload in the brand settings section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #20. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #67.

## Acceptance criteria

- [x] Brand name, logo URL and colours are shared props on every Inertia page and replace starter-kit names and logos.
- [x] Colours are emitted as CSS variables used by the theme tokens; changing a colour needs no rebuild (feature test of the shared props; manual check in the browser).
- [x] Logo and favicon upload validate type and size and are stored on the configured `Storage` disk.
- [x] Saving colours with insufficient contrast against text shows a warning.

## Implementation notes

- Files/areas: `app/Http/Middleware/HandleInertiaRequests.php`, `resources/css/app.css`, `resources/js/components/app-logo*.tsx`, `resources/views/app.blade.php`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- The shared kernel may read Platform's public surface only (ADR-0005).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0013](../reviews/REV-0013-task-0022-brand-delivery-frontend.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-15 - frontend-developer - started; status `in-progress`.
- 2026-12-15 - frontend-developer - built the shared `brand` prop, theme tokens in the root view, the brand mark/logo components, the logo and icon upload endpoints (audited through `UpdateSettings`, `Storage::fake` tested) and the reusable colour fields with the contrast warning. Ran `php artisan test --compact` on the four brand test files plus `tests/Unit/Architecture`: 83 passed. Full suite mid-way: 963 of 970 passed, the 7 failures came from the in-flight Automation and Notifications modules (TASK-0033, TASK-0037), not this task. `composer ci:check` at the end: `vp check` pass, `tsc` pass, Pint pass, PHPStan 0 errors, Pest 970 passed. `npm run build` ok. Browser check on `php artisan serve`: a saved primary colour (light and dark) and name showed on `/` and `/login` in both themes with no rebuild, then the local settings were put back. Status `in-review`.
- 2026-12-15 - qa-lead - reviewed in [REV-0013](../reviews/REV-0013-task-0022-brand-delivery-frontend.md): verdict GO WITH FOLLOW-UPS. The gate is green (972 tests). The injection, upload-type, clean-up and authorisation probes held. One major finding (no `storage:link` step or docs for the `public` brand disk, so uploaded images 403 on a fresh install) must be fixed before the first client install. Five minor findings for `project-manager`. Status left `in-review` as the caller asked.
- 2026-12-17 - frontend-developer - fixed REV-0013 findings 1, 2, 3 and 6:
    - (1) `composer setup` now runs `php artisan storage:link`, which is safe to run again. `.env.example` gains `BRAND_DISK=public` with a note. The storage link and the `APP_URL` dependency are documented in the new guide [brand-image-storage](../guides/brand-image-storage.md), with an index row. TASK-0027 adds the link step to `crm:install`.
    - (2) `app.tsx` also applies the brand theme on `success`, so colours saved on the brand page show without opening another page.
    - (3) `formatRatio` and `BrandTheme::contrastWarnings()` both cut ratios to two decimals, so a failing ratio never reads as 4.5:1. Unit test added (`#008580`, 4.49).
    - (6) `VITE_APP_NAME` is removed from `.env.example`; nothing read it.
    - Findings 4 and 5 stay as follow-ups.
    - Results: brand tests 43 passed; full `php artisan test --compact` 1002 passed. PHPStan 0 errors (private temp dir, because the shared result cache was locked by a parallel run). `npm run check` pass, `npm run types:check` pass, `npm run build` ok. `composer ci:check` did not pass in two runs, both times because of other developers' in-flight files: first `vp check` flagged DES-0001 and DES-0003 formatting; then Pint and PHPStan passed and Pest had 995 of 1002 passing, with 7 errors in `NotificationCentreTest` (TASK-0033 routes not defined yet). Status stays `in-review`.
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0013) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0013.

## Outcome

- **Shared prop** `brand` on every page, guests included: `{ name, logoUrl, logoDarkUrl, iconUrl, faviconUrl, appleTouchIconUrl, colours: { primary, primaryDark, accent }, themeCss }` (`app/Modules/Platform/Queries/BrandAssets.php`, `app/Http/Middleware/HandleInertiaRequests.php`). It replaces the old `name` prop (`resources/js/types/global.d.ts`, `resources/js/types/platform.ts`).
- **Theme tokens:** `app/Modules/Platform/Data/BrandTheme.php` builds the CSS variables from hex-only colours, and the root view prints them in `<style id="brand-tokens">` with higher-specificity selectors. It also handles the favicon, apple-touch icon, `theme-color` and title (`resources/views/app.blade.php`). `resources/js/lib/brand-theme.ts` updates the block on each Inertia visit. `--brand-accent` tokens are added to `resources/css/app.css`.
- **Uploads:** `POST` / `DELETE /admin/platform/settings/brand/images/{logo|logo_dark|icon}`, routes `platform.brand_images.store` / `.destroy`, permission `platform.settings.update` (`Http/Controllers/BrandImageController.php`, `Http/Requests/StoreBrandImageRequest.php`, `Actions/StoreBrandImage.php`, `Actions/RemoveBrandImage.php`, `Enums/BrandImage.php`). Files are PNG, WebP or JPEG only (type detected from the contents, never SVG) and at most 2 MB. The icon is square, 512 to 2048 px. Files go to `config('filesystems.brand_disk')` (default `public`) as `brand/<sha256>.<ext>`. The icon also generates the favicon (48 px) and the 180, 192 and 512 px icons with GD. Files nothing uses any more are deleted after commit.
- **UI:** `components/app-logo.tsx` and `components/app-logo-icon.tsx` show the uploaded logo or icon, else a monogram of the brand name. New: `components/brand/brand-logo.tsx`, `components/brand/brand-colour-fields.tsx` (contrast warning below 4.5:1) and `components/brand/brand-image-uploads.tsx`, plus `hooks/use-brand.ts` and `lib/colour-contrast.ts`. The auth layouts, the header, `pages/welcome.tsx` and the page titles now use the brand.
- **Tests:** `tests/Feature/Modules/Platform/BrandDeliveryTest.php`, `tests/Feature/Modules/Platform/BrandImageUploadTest.php`, `tests/Unit/Modules/Platform/BrandThemeTest.php`; `ApplyBrandConfigTest.php` now checks `brand.name`.
- **Left for other tasks:** TASK-0021 places `BrandColourFields` and `BrandImageUploads` in the brand section (the uploads outside its `<form>`). The PWA manifest route and the `regional` prop are not part of this task. The starter `public/favicon.*` and `apple-touch-icon.png` fallback files are unchanged, as DES-0002 says. [TASK-0027](TASK-0027-crm-install-upgrade-pack-loader.md) adds the `php artisan storage:link` step to `crm:install` (see [brand-image-storage](../guides/brand-image-storage.md)). REV-0013 findings 4 (upload race) and 5 (test gaps) stay open as follow-ups.
