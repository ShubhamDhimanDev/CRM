---
id: GUIDE-connect-claude-to-the-admin-panel
title: How to connect Claude to the admin panel
type: guide
status: current
owner: backend-developer
created: 2026-12-28
updated: 2026-12-28
related: [DES-0014, TASK-0154, TASK-0156]
tags: [mcp, claude, admin]
---

# How to connect Claude to the admin panel

## When to use this

- To let Claude read and change the records and admin settings of an install.
- An install is updated to the first version with the module "Claude".

## Steps

### On the server, once

1. Bring the new code, `vendor/` (`composer install --no-dev`) and `public/build/`
   (`npm run build`) to the server, the way the install is normally updated.
2. Run these as the user that owns the site, in the folder of the CRM:

    ```bash
    php artisan crm:upgrade --force
    php artisan optimize
    ```

3. Check that `APP_URL` in `.env` is the public address with `https://`, and that
   the server answers. Use your own domain:

    ```bash
    curl -s https://crm.example.com/.well-known/oauth-protected-resource/mcp
    curl -s -o /dev/null -w '%{http_code}\n' -X POST https://crm.example.com/mcp \
      -H 'Accept: application/json, text/event-stream' -H 'Content-Type: application/json' -d '{}'
    ```

    The first prints JSON with the address of the CRM, the second `401`.

### In Claude

1. In the CRM, open Admin, then Claude, and copy the server address.
2. In Claude, open Connectors, choose Add, then Add custom connector. In a Team or
   Enterprise plan, an owner adds it under Organization settings, Connectors.
3. Enter the address. As sign-in method choose OAuth with automatic registration
   (DCR), then Add.
4. Choose Connect, sign in to the CRM, enter the password again and choose Allow.
5. In a chat, open the "+" menu, then Connectors, and switch it on. Ask, for
   example: "Which modules are on in my CRM?" or "Which invoices are overdue?"

Anthropic describes its side in
[Get started with custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp).

## Ending a connection

- One connection: Admin, Claude, Disconnect.
- One user: take the permission "Connect Claude" from their role, or deactivate them.
- Everybody, for now: switch off the module "Claude".
- Everybody, for good: `php artisan passport:keys --force`.

## Gotchas

- Claude keeps the list of tools it got when connecting. When an update changes the tools,
  refresh the connector in Claude's settings, or disconnect and connect it again.
- Claude calls the CRM from the internet, on port 443. A firewall or a password in
  front of the whole site keeps it out.
- The first call makes `storage/oauth-private.key` and `storage/oauth-public.key`.
  Keep them private and keep them when deploying; without them everybody connects
  again. The web server's PHP must be able to read them and to write in `storage/`.
- `404` for the `/.well-known/` address: the web server answers it itself instead
  of passing it to Laravel.
- `401` right after signing in: the web server drops the `Authorization` header. The
  `.htaccess` in `public/` passes it on for Apache.
- Claude can only upload small images. Upload a larger logo on the page Brand.
