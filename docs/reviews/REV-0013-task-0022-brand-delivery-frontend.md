---
id: REV-0013
title: QA review - TASK-0022 Brand settings delivered to the frontend
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-15
related:
    [TASK-0022, TASK-0021, PLAN-0001, REQ-0001, DES-0002, ADR-0004, ADR-0005]
tags: [m0, branding, ui, uploads, security]
---

# REV-0013: QA review - TASK-0022 Brand settings delivered to the frontend

## Scope

[TASK-0022](../tasks/TASK-0022-branding-delivery-frontend.md), checked
against [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
(S6-S8, "Branding delivery to the frontend", "Images"). The change was
uncommitted on `dev` (last commit `e463472`).

- Platform: `Actions/{StoreBrandImage,RemoveBrandImage}.php`,
  `Data/BrandTheme.php`, `Queries/BrandAssets.php`, `Enums/BrandImage.php`,
  `Http/Controllers/BrandImageController.php`,
  `Http/Requests/StoreBrandImageRequest.php`,
  `Data/Settings/BrandSettings.php` (anchored patterns, `imagePaths()`),
  `routes/web.php`; `app/Http/Middleware/HandleInertiaRequests.php`;
  `config/filesystems.php` (`brand_disk`)
- `resources/views/app.blade.php`, `resources/css/app.css`
- Frontend: `components/brand/*`, `hooks/use-brand.ts`,
  `lib/{colour-contrast,brand-theme}.ts`, `components/app-logo*.tsx`, the
  auth layouts, `pages/welcome.tsx`, `app.tsx`, `types/*`
- Tests: `BrandDeliveryTest`, `BrandImageUploadTest`, Unit `BrandThemeTest`,
  `ApplyBrandConfigTest`

The probes and the browser set-up are the same as in
[REV-0012](REV-0012-task-0021-admin-panel-settings-ui.md): a temporary Pest
file (deleted) and a scratch SQLite database and storage path in the
session scratchpad. The browser tool cannot choose files, so the upload
endpoint was tested with Pest probes. Uploads in the scratch install were
made through `StoreBrandImage` (scratch storage only).

## Checks run

| Check              | Command                                                  | Result                                                                                                                |
| ------------------ | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite) | `php artisan test --compact`                             | Passed: 972 tests, 3003 assertions                                                                                    |
| Static analysis    | `composer types:check`                                   | Passed: 0 errors                                                                                                      |
| PHP formatting     | `composer lint:check`                                    | Passed                                                                                                                |
| Frontend           | `npm run check`; `npm run types:check` (PowerShell)      | Passed                                                                                                                |
| CI mirror          | `composer ci:check` (PowerShell)                         | Passed: Pest 972 passed                                                                                               |
| Injection probe    | Display name `</title></style><script>alert(1)</script>` | Title escaped; the `brand-tokens` block holds only `html:root{--...:#HEX;}`; no raw `<script>` in the HTML            |
| Upload probes      | Truncated PNG with a valid 600x600 header as icon        | Passes `image`/`dimensions` (header only), GD fails: error "The icon could not be read as an image.", disk left empty |
|                    | JPEG bytes named `logo.png`                              | Stored as `brand/<sha256>.jpg` (type from contents)                                                                   |
|                    | `UpdateSettings` throws after the files are written      | 500, all written files deleted                                                                                        |
|                    | Accounts user posts a logo                               | 403                                                                                                                   |
| Guest shared props | `/login` as a guest                                      | `brand` = name, five null image URLs, colours, `themeCss`; `auth.user` null; nothing else from Platform               |
| Browser            | Owner, light and dark                                    | See "Browser walk-through"                                                                                            |

## Review notes

- **CSS and HTML injection:** colours are `#RRGGBB` with anchored `/D`
  patterns on save, checked again in `BrandTheme::hexOr()` before output,
  and the block is printed with `{{ }}` (escaped `<`). The client only sets
  `textContent` after matching a strict regex of the server's output. The
  name is escaped in the title and rendered as text in React. A stored
  non-hex colour is never rendered (tested).
- **Uploads:** `File::image()->types(png, webp, jpg, jpeg)` with finfo
  detection. SVG, GIF and a PDF named `.png` are refused (tested). The size
  limit is 2 MB and the icon must be square, 512-2048 px. The 2048 px cap
  bounds GD memory to about 16 MB per decode. Logos never go through GD.
  The extension comes from the detected type and the path from the content
  hash, so no client value reaches the path. Unreferenced files are deleted
  after commit, and shared files are kept (tested).
- **Authorisation:** both endpoints need `platform.settings.update` (Form
  Request `authorize()` and `Gate::authorize`). Guests are redirected to
  the login page and an unknown image kind gets 404 through enum binding
  (tested).
- **`name` prop removal:** no remaining use of the old `name` prop or
  `VITE_APP_NAME` in `resources/js`. The Inertia `title` callback reads
  `brand.name`, and `ApplyBrandConfigTest` now checks `brand.name`.
- **WCAG maths:** sRGB linearisation (0.04045 threshold), the 0.2126/0.7152/
  0.0722 weights and `(L1+0.05)/(L2+0.05)` are correct on both sides and
  covered by known ratios in `BrandThemeTest`. `#FFFF00` on white gave
  1.07:1 as expected.

## Browser walk-through

- Saving `#FFFF00` as the primary colour showed the live warning ("1.1:1 on
  the light background") and, after the save, the warning toast "primary
  colour (1.07:1 on the light background)". The monogram and buttons turned
  yellow with black text in both themes on the next visit, with no rebuild.
  On the brand page itself the old colours stayed until the next visit
  (finding 2).
- A display name with markup showed as literal text in the sidebar, the
  title and the welcome page.
- After the scratch uploads, the logo, icon and favicon URLs
  (`APP_URL/storage/brand/...`) answered **403**, because `public/storage`
  is not linked. The sidebar logo was blank and the welcome page showed
  the alt text (finding 1). The upload previews could therefore not be
  checked visually.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | Location                                                                                 | Owner              | Fix task         | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ------------------ | ---------------- | ------ |
| 1   | Major    | The default brand disk is `public`, but nothing creates or documents the `public/storage` link. `composer setup` does not run `php artisan storage:link`, there is no deploy guide, and `BRAND_DISK` is not in `.env.example`. On a fresh install every uploaded logo, icon and favicon is broken: in the walk-through they answered 403 through Laravel's local `/storage` route. The URLs are also absolute from `APP_URL`, so a wrong `APP_URL` breaks them too. Fix: add `storage:link` to `composer setup` and to the install/deploy steps (`crm:install` or the server guide), add `BRAND_DISK=public` to `.env.example` with a note, and state the `APP_URL` dependency. | `config/filesystems.php:76`; `composer.json:49`; `docs/guides/`                          | devops-engineer    | - (PM to assign) | open   |
| 2   | Minor    | Saved colours do not apply on the brand page until the next visit. `applyBrandTheme` listens to `router.on('navigate')`, which did not run after the save redirect to the same URL. The admin saves, sees the toast, and the page keeps the old colours until another page is opened. Fix: also apply on the `success` event, or from an effect on `brand.themeCss` in a layout.                                                                                                                                                                                                                                                                                                | `resources/js/app.tsx:52`                                                                | frontend-developer | - (PM to assign) | open   |
| 3   | Minor    | The live warning rounds to one decimal ("1.1:1") but the saved-toast rounds to two ("1.07:1"). Near the threshold, a ratio of 4.46 shows "4.5:1" with a warning on the page. Fix: use the same precision on both sides, or floor rather than round in `formatRatio`.                                                                                                                                                                                                                                                                                                                                                                                                            | `resources/js/lib/colour-contrast.ts:55`; `app/Modules/Platform/Data/BrandTheme.php:128` | frontend-developer | - (PM to assign) | open   |
| 4   | Minor    | A rare race between two brand uploads can delete a file still in use. `put()` skips writing when the hashed file already exists. If another request's after-commit clean-up deletes that same file before this request's settings write, the new settings point to a missing file. Fix: write (or touch) the file again inside the action after the settings commit when it was missing, or make clean-up re-check the current settings before deleting.                                                                                                                                                                                                                        | `app/Modules/Platform/Actions/StoreBrandImage.php:75`, `:116`                            | backend-developer  | - (PM to assign) | open   |
| 5   | Minor    | Test gaps: (a) no test for the clean-up of written files when the settings write fails, and none for the GD "could not be read" path (a valid header with a broken body). The probes show both work. (b) No test for a JPEG named `.png` being stored as `.jpg`.                                                                                                                                                                                                                                                                                                                                                                                                                | `tests/Feature/Modules/Platform/BrandImageUploadTest.php`                                | tester             | - (PM to assign) | open   |
| 6   | Minor    | `VITE_APP_NAME` is still in `.env.example` but nothing reads it now. Remove it to avoid suggesting the build-time name still matters.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | `.env.example:73`                                                                        | frontend-developer | - (PM to assign) | open   |

## Test quality

Good. Uploads use `Storage::fake` on a dedicated disk name and assert the
hashed path, the audit diff, the generated icon sizes (read back with
`getimagesizefromstring`), replacement clean-up, shared-file retention,
icon removal with its generated files, authorisation, guests, 404 and each
refused type with its user-visible message. Content-detected types use
real bytes through a helper rather than fake MIME types. Delivery tests
cover guests and signed-in users, the root view tokens, dark fallback,
favicon links, title escaping and the refusal of a stored non-hex colour.
`BrandThemeTest` checks the maths with known values. Gaps: finding 5.

## Acceptance criteria coverage (QA)

| Criterion                                                                                           | Code                                                                                                           | Test                                                       | Status                                           |
| --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- | ------------------------------------------------ |
| Brand name, logo URL and colours are shared props on every page and replace starter names and logos | `BrandAssets::props()`, `HandleInertiaRequests`, `app-logo*.tsx`, auth layouts, `welcome.tsx`, `app.tsx` title | `BrandDeliveryTest`, `ApplyBrandConfigTest`; browser       | Met                                              |
| Colours are emitted as CSS variables used by the theme tokens; no rebuild                           | `BrandTheme::css()`, `app.blade.php` `brand-tokens`, `brand-theme.ts`, `app.css`                               | `BrandDeliveryTest`, `BrandThemeTest`; browser             | Met (same-page refresh: finding 2)               |
| Logo and favicon upload validate type and size and are stored on the configured disk                | `StoreBrandImageRequest`, `StoreBrandImage`, `BrandAssets::disk()`                                             | `BrandImageUploadTest`                                     | Met (serving the files on an install: finding 1) |
| Saving colours with insufficient contrast shows a warning                                           | `BrandTheme::contrastWarnings()`, brand section `afterSave` toast, `BrandColourFields`                         | `BrandThemeTest`, `SettingsSectionControllerTest`; browser | Met                                              |

## Verdict

**GO WITH FOLLOW-UPS.** All criteria are met and the gate is green. The
injection, upload-type, path and authorisation checks held under the
probes. Conditions:

- Finding 1 (Major) must be fixed before the first client install: the
  link step and its documentation. It does not block M0 development.
- Findings 2-6 are follow-ups for `project-manager` to place.

The task status was left unchanged (`in-review`), as the caller asked.

## Resolution log

- 2026-12-15 - Review written; findings 1-6 open.
