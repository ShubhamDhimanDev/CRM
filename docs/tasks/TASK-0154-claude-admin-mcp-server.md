---
id: TASK-0154
title: Let Claude handle the admin settings (MCP server)
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0014, DES-0002, DES-0003]
tags: [mcp, claude, admin, backend, frontend]
---

# TASK-0154: Let Claude handle the admin settings (MCP server)

## Description

The user asked for a Claude MCP server that handles every admin setting. Built as the module `Assistant`; see [DES-0014](../designs/DES-0014-claude-admin-mcp-server.md). How to connect: [Connect Claude to the admin panel](../guides/connect-claude-to-the-admin-panel.md).

## Acceptance criteria

- [x] Every route under `/admin` can be used by Claude, or is listed as left out with a reason; a test fails for a new one that is neither.
- [x] Permissions, module switches, two-factor login and validation apply as on the page.
- [x] A user connects with their own login, sees their connections and can end them.
- [x] The audit log shows changes made through Claude.
- [ ] Connected from claude.ai to the test server.

## Implementation notes

- Files/areas: `app/Modules/Assistant/`, `config/mcp.php`, `resources/js/pages/assistant/`, `resources/views/assistant/`.
- New packages: `laravel/mcp` (was a development package already) and `laravel/passport`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. All 1673 tests pass on SQLite. On a copy with MariaDB 10.11, the official MCP client signed in through a browser, read 40 admin pages, changed a colour and switched a module off; the audit log had both. Not tried with claude.ai itself or on MySQL 8.
- 2026-12-28 - security-analyst - reviewed in [REV-0025](../reviews/REV-0025-claude-connection-and-deploy.md): connecting is audited, unused clients are deleted.

## Outcome

_Filled in when done or cancelled._
