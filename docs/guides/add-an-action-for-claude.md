---
id: GUIDE-add-an-action-for-claude
title: How to add an action for Claude
type: guide
status: current
owner: backend-developer
created: 2026-12-28
updated: 2026-12-28
related: [DES-0014, TASK-0156, TASK-0154]
tags: [mcp, claude, backend]
---

# How to add an action for Claude

## When to use this

- You add, rename or remove a route for signed-in people. `CoreActionsTest` fails
  until the route is listed for Claude or left out with a reason.

An action is a line in a list, not new code. Claude's call goes through the route
itself, so its middleware, policy, Form Request and controller apply as in the
browser ([DES-0014](../designs/DES-0014-claude-admin-mcp-server.md)).

## Steps

1. Pick the list:
    - an address under `/admin`: `app/Modules/Assistant/Mcp/CoreActions.php`
    - any other: `app/Modules/Assistant/Mcp/RecordActions.php`
    - a client extension: call `AdminActionRegistry::add()` in the `boot()` of its
      service provider, through `callAfterResolving`
2. Pick the kind:

    | Kind          | For                                                                                                                                                          | Tool                         |
    | ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------- |
    | `read`        | Changes nothing. Every `GET`, and a `POST` that only works something out (add it to `READS_BY_POST` in the test)                                             | `read-admin`                 |
    | `change`      | Can be put right again, and no customer notices                                                                                                              | `change-admin`               |
    | `sensitive`   | A customer gets or may get a message, also through an automation rule or a setting; money, access or keys; deleting, archiving and what cannot be taken back | `run-sensitive-admin-action` |
    | `Upload` kind | Takes one file in the field `file`, as `new AdminAction(...)`                                                                                                | `upload-to-admin`            |

    When in doubt, choose `sensitive`.

3. Add the line in the method of its area:

    ```php
    self::sensitive('quotes.send', $area, 'Send a draft quote to the customer by email. It can no longer be changed.', [
        'message' => 'a personal text in the email',
    ], ['quotes.quote.send']),
    ```

    - **Description:** one sentence on what it does, then what Claude cannot see from
      the fields: who gets a message, what else changes, what cannot be undone.
    - **Fields:** they come from the Form Request by themselves. Write only what the
      rules do not say. For a route without a Form Request, write every field.
    - **Permissions:** the names without their scope (`quotes.quote.send`, not
      `quotes.quote.send.own`); any of them is enough. They only shorten the list
      Claude sees. The route must check the permission and the record itself. Leave
      them out when the route has a `can:` middleware.

4. Or leave the route out: add its name and the reason to `LEFT_OUT` of the same list.
   This fits files to download, sign-ins in the browser and the person's own login.
5. Run `php artisan test --compact tests/Feature/Modules/Assistant`. For a flow of its
   own, add a test to `RecordToolsTest.php` with `callTool()`, `toolData()` and
   `toolError()` from `tests/Pest.php`.

## Trying it on the test server

After the merge and the deploy, call `list-admin-actions` with the area, then
`describe-admin-action`, then the tool of the action. The actions are data, so a new
one needs no new connection. When a tool itself changed, such as its description or
arguments, reconnect or refresh the connector in Claude.

Use records with "Dummy" in their name and addresses at `example.com`.

## Gotchas

- Say how it went with `Inertia::flash('toast', ...)`: Claude gets that text. Redirect
  to the new record, as the address in the answer is how Claude learns its id;
  `back()` gives none.
- Answer with an Inertia page or JSON. Claude cannot read a view, a file or a PDF.
- Deferred and optional props work: deferred ones are read along, optional ones when
  they are named in `only`.
- Never return secrets in props: what Claude reads leaves the CRM.
