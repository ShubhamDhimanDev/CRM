# Documentation Rules

These rules are binding for every agent and for the main session. `docs/` is
the project's single source of truth for requirements, plans, tasks,
decisions, designs, reviews and progress. If it isn't in `docs/`, it wasn't
decided.

## 1. Folder structure

```
docs/
├── README.md            Entry point and current-status snapshot
├── RULES.md             This rule book
├── requirements/        REQ  What the business/user wants
├── plans/               PLAN How a requirement is delivered (epic/feature plan)
├── tasks/               TASK One unit of work with an owner and a status
├── decisions/           ADR  Architecture/technical decisions and why
├── designs/             DES  Technical designs (domain model, schema, flows, UI)
├── reviews/             REV  QA and security review reports
├── progress/            LOG  Dated progress logs, one per working session
├── guides/              GUIDE How-tos and conventions for developers
└── templates/           One template per document type (copy, never edit in place)
```

Do not create new folders in `docs/` without the user's approval. Every
section folder has a `README.md` index.

## 2. Document types, IDs and file names

| Type           | Prefix  | Folder          | File name                  |
| -------------- | ------- | --------------- | -------------------------- |
| Requirement    | `REQ`   | `requirements/` | `REQ-0001-short-slug.md`   |
| Plan           | `PLAN`  | `plans/`        | `PLAN-0001-short-slug.md`  |
| Task           | `TASK`  | `tasks/`        | `TASK-0001-short-slug.md`  |
| Decision (ADR) | `ADR`   | `decisions/`    | `ADR-0001-short-slug.md`   |
| Design         | `DES`   | `designs/`      | `DES-0001-short-slug.md`   |
| Review         | `REV`   | `reviews/`      | `REV-0001-short-slug.md`   |
| Progress log   | `LOG`   | `progress/`     | `YYYY-MM-DD-short-slug.md` |
| Guide          | `GUIDE` | `guides/`       | `short-slug.md`            |

- IDs are 4-digit, sequential per type, and **never reused** - not even for
  cancelled or superseded documents.
- To get the next ID, list the folder and take the highest number + 1
  (for example `ls docs/tasks`). Check again right before writing so that
  parallel agents don't collide. When several agents work at once, the
  orchestrator (main session) or `project-manager` hands out IDs.
- Slugs are lowercase kebab-case, 3-6 words (`contacts-crud`, `tenancy-model`).
- The `title` in front matter may change; the file name and ID never change.

## 3. Front matter (required on every document)

Every document starts with YAML front matter. Copy it from the template.

```yaml
---
id: TASK-0007
title: Contacts list page with filters
type: task # requirement | plan | task | decision | design | review | log | guide
status: todo # see section 4
owner: frontend-developer # agent name or "user"
created: 2026-12-10 # YYYY-MM-DD, absolute dates only
updated: 2026-12-10
related: [PLAN-0002, DES-0003] # IDs this document depends on or belongs to
tags: [contacts, ui]
---
```

Type-specific fields (`priority`, `plan`, `depends_on`, `verdict`, etc.) are
listed in each template. Always use absolute dates (`2026-12-10`), never
"today" or "next week".

## 4. Status lifecycles

The `status` in front matter is the source of truth. Indexes mirror it.

| Type        | Allowed statuses (in order)                               | Terminal / side statuses               |
| ----------- | --------------------------------------------------------- | -------------------------------------- |
| Requirement | `draft` → `approved` → `in-progress` → `delivered`        | `rejected`, `superseded`               |
| Plan        | `draft` → `approved` → `in-progress` → `completed`        | `cancelled`, `superseded`              |
| Task        | `backlog` → `todo` → `in-progress` → `in-review` → `done` | `blocked`, `cancelled`                 |
| Decision    | `proposed` → `accepted`                                   | `rejected`, `deprecated`, `superseded` |
| Design      | `draft` → `approved` → `implemented`                      | `superseded`                           |
| Review      | `open` → `resolved`                                       | - (also carries `verdict`)             |
| Guide       | `current`                                                 | `outdated`                             |

Transition rules:

- **Approval:** requirements, plans, decisions and designs move from
  `draft`/`proposed` to `approved`/`accepted` only when the user approves
  them. Agents propose; the user decides.
- **Tasks:**
    - `backlog` → `todo`: the task is ready (acceptance criteria written, dependencies known).
    - `todo` → `in-progress`: the owner starts work. Only one owner per task.
    - `in-progress` → `in-review`: code done, tests written and passing, checklist ticked.
    - `in-review` → `done`: a `qa-lead` review with verdict `GO` (or
      `GO WITH FOLLOW-UPS`), or explicit user approval for trivial tasks. Record which in the activity log.
    - Any → `blocked`: say what blocks it and link the blocker. Return to the
      previous status when unblocked.
    - Never delete a task; set `cancelled` and give the reason.
- **Superseding:** set the old document to `superseded`, add
  `superseded_by: <ID>` to its front matter, and link back from the new one.
  Never rewrite the history of an accepted decision; write a new ADR.
- **Amending:** when a new ADR changes only part of an accepted ADR, the old
  ADR stays `accepted`. Add `amended_by: [<ID>]` to its front matter and a
  dated note under its title naming what changed. For example:
  `> **Amended 2026-12-10 by ADR-0004:** seam 1 no longer applies.`
  Leave the original text unchanged.

## 5. Indexes must stay in sync

Every time you create a document or change its `status`, update **in the
same change**:

1. the document's front matter (`status`, `updated`),
2. the section index (`docs/<section>/README.md`),
3. `docs/README.md` "Current status" if it affects the active plan or open blockers.

The task board (`docs/tasks/README.md`) groups tasks by status. Move the row
to the matching section when the status changes.

## 6. Who writes what

| Agent                                                        | Creates                            | Updates                          |
| ------------------------------------------------------------ | ---------------------------------- | -------------------------------- |
| user                                                         | approves REQ/PLAN/ADR/DES          | anything                         |
| main session (orchestrator)                                  | LOG (one per working session)      | `docs/README.md` current status  |
| `project-manager`                                            | REQ (from user input), PLAN, TASK  | task board, plan progress        |
| `software-architect`                                         | ADR, DES                           | ADR/DES status                   |
| `database-engineer`                                          | DES (schema), ADR (data decisions) | DES schema sections              |
| `backend-developer`, `frontend-developer`, `devops-engineer` | GUIDE (only when asked)            | own TASK status and activity log |
| `tester`                                                     | -                                  | TASK activity log (test results) |
| `qa-lead`                                                    | REV (type `qa`)                    | TASK `in-review` → `done`        |
| `security-analyst`                                           | REV (type `security`)              | -                                |

An agent may only change the status of a task it owns, except `qa-lead`
(review gate) and `project-manager` (re-planning). Anyone may append to an
activity log.

## 7. Writing rules

- **Link, don't copy.** Refer to other documents by ID with a relative link:
  `[ADR-0002](../decisions/ADR-0002-tenancy-model.md)`. Refer to code by path:
  `app/Models/Contact.php`.
- **Append-only history.** Task activity logs and progress logs are
  append-only. Add a new dated entry; never rewrite earlier entries.
- **One topic per document.** Split big work into several tasks; split a
  design that covers unrelated areas.
- **Tasks are small:** finishable and reviewable in one working session.
  If it is bigger, split it.
- **Acceptance criteria are testable** (Given/When/Then or a checkable list).
- **Report facts.** Test results, command output and review verdicts are
  recorded as they actually happened, including failures.
- **No secrets or personal data** in `docs/` - no `.env` values, keys, tokens,
  passwords or real customer data.
- Plain Markdown, GitHub-flavored. Diagrams in Mermaid code blocks.
- **Format after editing.** The project formatter (vite-plus) also checks
  Markdown, and CI fails on unformatted docs. After editing files in `docs/`,
  run `npm run check:fix`, then `npm run check` to confirm it passes.
- Keep documents short and current. When a design changes, update it (or
  supersede it) rather than leaving stale content.

## 8. Standard workflow for a new feature

```
user request
  → REQ   (project-manager drafts, user approves)
  → ADR / DES  (software-architect, database-engineer; user approves)
  → PLAN + TASKs  (project-manager; user approves the plan)
  → TASKs in progress  (developers, tester update status + activity log)
  → REV   (security-analyst, qa-lead)  → tasks done
  → REQ delivered, PLAN completed
  → LOG   (main session records the session's progress)
```

Small fixes may skip REQ/PLAN: create a single TASK directly and log it.
