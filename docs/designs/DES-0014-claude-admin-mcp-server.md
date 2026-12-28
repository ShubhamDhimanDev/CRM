---
id: DES-0014
title: Claude in the admin panel (MCP server)
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-28
updated: 2026-12-28
related:
    [
        TASK-0154,
        REQ-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0004,
        ADR-0004,
        ADR-0006,
        ADR-0009,
    ]
superseded_by:
tags: [mcp, claude, oauth, admin]
---

# DES-0014: Claude in the admin panel (MCP server)

## Context & goals

The user asked on 2026-12-28 for a Claude MCP server that handles every admin
setting. A user connects their own Claude to the CRM and asks it to read or change
what is in the admin panel.

- Claude can do what that user may do on the page, and nothing more.
- A new admin page cannot be forgotten: a test fails until it is listed.
- Each install has its own server ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)); nothing runs outside it.

Contacts, deals, quotes, invoices and bookings are not part of it.

## Domain model

No tables of our own. A connection is an OAuth client plus the tokens of one user.

## Database schema

The tables `oauth_auth_codes`, `oauth_access_tokens`, `oauth_refresh_tokens` and
`oauth_clients` of Laravel Passport, as migrations of the module.

## Application structure

Module `app/Modules/Assistant` (key `assistant`, shown as "Claude", optional, on
by default). It uses `laravel/mcp` and `laravel/passport`.

| Part                            | Task                                                                |
| ------------------------------- | ------------------------------------------------------------------- |
| `Mcp/CoreActions`               | Every admin action by route name, and the routes left out, with why |
| `Contracts/AdminActionRegistry` | Where client extensions add actions for their own admin pages       |
| `Mcp/AdminPanel`                | Runs an action through the panel's own route                        |
| `Mcp/FieldGuide`                | Tells Claude the fields of an action, from its Form Request         |
| `Mcp/Tools`                     | The six tools                                                       |
| `Actions/CreateSigningKeys`     | Makes the key pair for the tokens on first use                      |
| `Actions/DisconnectAssistant`   | Ends one or all connections of a user                               |

The tools are `list-admin-actions`, `describe-admin-action`, `read-admin`,
`change-admin`, `run-sensitive-admin-action` and `upload-to-admin`. Few general
tools are used because one tool per action would fill Claude's context.

## Request / data flow

```mermaid
sequenceDiagram
    Claude->>CRM: POST /mcp without a token
    CRM-->>Claude: 401 and where to sign in
    Claude->>CRM: register, then open /oauth/authorize in the browser
    CRM->>User: login, password, "Allow Claude?"
    User-->>Claude: one-time code
    Claude->>CRM: code for an access token (PKCE)
    Claude->>CRM: tool call with the token
    CRM->>CRM: the admin route, as that user
    CRM-->>Claude: page data, or the field errors
```

`AdminPanel` builds a request for the route and sends it through the route's
middleware, Form Request and controller. Only cookies, session storage, the CSRF
check and the shared page props are left out.

## Authorization & tenancy

- Permission `assistant.connection.use`: Owner and Admin by default. It is checked
  on every call, next to the permission of the action itself.
- Connecting asks for the password again, because Claude can then open the pages
  that ask for it, such as the bank details.
- Access tokens last one hour; a connection unused for 30 days ends. Deactivating
  a user or resetting their password disconnects their Claude.
- A sign-in only returns to `claude.ai`, `claude.com` or the user's own computer
  (`MCP_REDIRECT_DOMAINS`).
- Actions about access, money, keys or messages to customers are "sensitive": they
  only run when Claude says that the person agreed. This is a guard against
  mistakes, not a security limit, as the CRM cannot see the conversation.
- The audit log has the change under the user's name, with source `assistant`.
- What Claude reads goes to Anthropic. The consent page says so.

Not available: the sample PDF, choosing an account at a provider (a sign-in in the
browser), and Claude's own connections.

## Performance & scale

120 calls a minute per user; 30 a minute for signing in. `passport:purge` removes
old tokens every night.

## Open questions

- The user has not approved this design or the two new packages yet.
- Should Claude also work with contacts, deals and invoices? That needs a design of
  its own, as it is about the data of customers.
