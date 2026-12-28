---
id: TASK-0156
title: Let Claude work with the CRM records over MCP
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: [TASK-0154]
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0014, DES-0003, TASK-0154]
tags: [mcp, claude, backend]
---

# TASK-0156: Let Claude work with the CRM records over MCP

## Description

The user asked to keep the MCP tools up to date, so that Claude can test the CRM on the test server. The server had only the admin settings; this adds the everyday records. See [DES-0014](../designs/DES-0014-claude-admin-mcp-server.md) and [How to add an action for Claude](../guides/add-an-action-for-claude.md).

## Acceptance criteria

- [x] Claude can work with contacts, deals, tasks, the timeline, quotes, invoices, payments, bookings, the catalogue, emails, imports, saved views and notifications.
- [x] Every route for signed-in people is an action or left out with a reason; a test fails for a new one that is neither.
- [x] Permissions and own, team or all visibility apply as on the page.
- [x] What reaches a customer, is about money or cannot be undone only runs as a sensitive action.
- [ ] Tried from Claude on the test server.

## Implementation notes

- Files/areas: `app/Modules/Assistant/Mcp/RecordActions.php`, `AdminPanel.php`, `tests/Feature/Modules/Assistant/`.
- The tools keep their names; their descriptions changed, and `upload-to-admin` also takes `fields`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Every read was also tried once on an install with the demo data, on SQLite.

## Outcome

_Filled in when done or cancelled._
