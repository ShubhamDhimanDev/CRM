---
id: GUIDE-brand-image-storage
title: How to serve uploaded brand images (storage link and APP_URL)
type: guide
status: current
owner: frontend-developer
created: 2026-12-17
updated: 2026-12-17
related: [TASK-0022, TASK-0027, DES-0002, ADR-0004, REV-0013]
tags: [devops, storage, branding, install]
---

# How to serve uploaded brand images (storage link and APP_URL)

## When to use this

- Setting up a new install, locally or on a client's server.
- Moving brand images to object storage (ADR-0004 section 6).
- Uploaded logos, icons or favicons show as broken images or answer 403/404.

Brand logos and icons ([DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
"Images") are stored on the disk named by `BRAND_DISK`
(`config('filesystems.brand_disk')`, default `public`) as
`brand/<sha256>.<ext>`. Their URLs are built by the disk, so on the `public`
disk they are `APP_URL/storage/brand/...`.

## Steps

1. Set `APP_URL` in `.env` to the exact address people open, with the
   scheme and without a trailing slash (for example
   `https://crm.example.com`). Every brand image URL starts with it.
2. Leave `BRAND_DISK=public` for a single server, or set it to an object
   storage disk (for example `s3`) that gives public URLs.
3. With the `public` disk, link `public/storage` to `storage/app/public`
   once per install:

    ```bash
    php artisan storage:link
    ```

    `composer setup` already runs it locally. It is safe to run again: when
    the link exists it prints "The [public/storage] link already exists."
    and changes nothing. `crm:install` gets the same step in
    [TASK-0027](../tasks/TASK-0027-crm-install-upgrade-pack-loader.md).

4. Make sure the web server user can read `storage/app/public` and that the
   web server follows symbolic links from `public/` (the default for nginx
   and Apache with `Options FollowSymLinks`).
5. After changing `APP_URL` or `BRAND_DISK` on a server with cached config,
   run `php artisan config:cache` again.

## Gotchas

- Without the link, uploads succeed but every logo, icon and favicon is
  broken: Laravel's own `/storage` route answers 403 for these files.
- A wrong `APP_URL` (for example `http://localhost` on a server, or `http`
  behind an `https` proxy) breaks the image URLs even when the link exists.
- Deploys that replace the release folder must keep `storage/` shared and
  recreate the `public/storage` link in each new release.
- Switching `BRAND_DISK` does not copy existing files; upload the images
  again (or copy `storage/app/public/brand/` to the new disk).
