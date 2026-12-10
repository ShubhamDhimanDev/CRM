---
id: ADR-0009
title: Authorization - roles, permissions and team/branch visibility with spatie/laravel-permission
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0003, ADR-0004, ADR-0005, ADR-0006]
superseded_by:
tags: [authorization, roles, permissions, teams, visibility, security]
---

# ADR-0009: Authorization - roles, permissions and team/branch visibility with spatie/laravel-permission

## Context

[ADR-0004](ADR-0004-single-brand-install-deployment.md) replaced tenancy
with role- and ownership-based authorization inside one brand. On 2026-12-10
the user decided:

- Brands **do need sub-divisions** (branches, regions, teams) for
  visibility.
- Use **`spatie/laravel-permission`** for roles and permissions. The user
  approves the package; installing it is a later task.
- Module on/off switches are install-wide only and, with all other settings,
  are edited in an admin panel by Owner/Admin
  ([ADR-0006](ADR-0006-customisation-and-extensibility.md)).

The first client's SOW (mobile service business, SOW 2026-11-14) lists five
roles, including a field "fitter" role, and expects agents to see their own
leads while managers see more.

## Options considered

1. **spatie/laravel-permission without its "teams" feature; teams, branches
   and regions as our own data; visibility scopes (own/team/all) encoded in
   permission names** (chosen).
2. **spatie/laravel-permission with its "teams" feature.** Spatie's teams
   scope _role assignments_ to a team id that must be set as global context
   (`setPermissionsTeamId()`) on every request and queued job. It answers
   "which role does this user have in team X", which is a tenancy-style
   question. It does not answer ours: "which records can this user see".
   It would add hidden global state, per-team permission caches, and
   context handling in every job, which is what ADR-0004 removed.
3. **Hand-rolled roles and permissions.** No dependency, but rebuilds what
   the approved package already does well (role/permission storage, caching,
   `can()` integration).

## Decision

**Accepted by the user on 2026-12-10.** We will use
`spatie/laravel-permission` (latest major supporting Laravel 13, checked when
installed) for roles and permissions, with its **teams feature disabled**.
Teams, branches and regions are Platform-owned data used only for record
visibility.

### 1. Permissions: defined in code, granted as data

- Each module declares its permissions in a **permission registry** from its
  service provider (name, label, description, group, and whether it is
  scoped). Extensions do the same.
- A sync step (part of `crm:install` / `crm:upgrade`) creates missing
  permissions in spatie's tables. Permissions removed from code are deleted
  only in a major release ([ADR-0008](ADR-0008-release-versioning-support-policy.md)).
- **Naming:** `<module-key>.<resource>.<ability>[.<scope>]`, lower-case,
  dot-separated, snake_case parts.
    - `module-key`: the module key (`leads`, `pipelines`, `billing`,
      `ext-<client-slug>`).
    - `ability`: `view`, `create`, `update`, `delete`, `export`, `import`,
      `assign`, or a domain verb (`pipelines.deal.mark_won`,
      `billing.invoice.void`).
    - `scope` (only on record-level abilities such as `view`, `update`,
      `delete`, `export`): `own`, `team` or `all`. Example: a role holding
      `leads.lead.view.team` sees its teams' leads.
- Granting is by **role only**. Direct per-user permissions (supported by
  spatie) are not used, so the role matrix stays the single, auditable
  source of truth.
- A user may hold several roles; effective permissions are the union, and
  the effective scope for an ability is the widest granted.

### 2. Roles: seeded defaults, editable by the Owner

Packs seed default role templates with generic keys; a pack may relabel them
for its industry (for example "Fitter" for Field Technician).

| Role (key)         | Default intent                                                                                                               |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------- |
| `owner`            | System role. Everything, including billing settings and role management. Cannot be deleted; the last Owner cannot be removed |
| `admin`            | Admin panel (settings, modules, users, teams, roles), all records                                                            |
| `manager`          | All records of their teams (`team` scope); reports; reassignment                                                             |
| `agent`            | Own leads, deals, tasks, quotes (`own` scope); create records                                                                |
| `field_technician` | Own assigned jobs/bookings, field view, photos, signatures; no finance                                                       |
| `accounts`         | Finance: invoices, payments, refunds, credit notes, accounting sync, financial reports (`all`); read-only on leads and deals |

- The **permission matrix** in the admin panel (Platform module) shows
  permissions grouped by module and resource as rows and roles as columns,
  with a scope selector for scoped abilities. Owner and Admin can create,
  rename and delete non-system roles and edit the matrix.
- The Owner role passes every check through a `Gate::before` rule, after the
  module-enabled check (section 5).

### 3. Teams, branches and regions as data

- Platform owns a `teams` table: `name`, `type` (an admin-defined label such
  as branch, region or team) and `parent_id` (a tree: region -> branch ->
  team). A `team_user` pivot links users to one or more teams, with one
  primary team per user.
- Visibility-scoped records carry `owner_id` (the responsible user) and
  `team_id` (normally the owner's primary team at creation or assignment;
  assignment rules may set it). Modules may define extra "own" columns, for
  example `assigned_to_id` on jobs or tasks.
- Teams are **not tenancy**: no global scopes, no team id in cache keys or
  job context, and users with `all` scope see across teams.

### 4. Enforcing own/team/all

| Scope  | A user sees a record when                                                                 |
| ------ | ----------------------------------------------------------------------------------------- |
| `own`  | They are its owner (or in a module-defined "own" column such as assignee)                 |
| `team` | `own`, or the record's `team_id` is one of their teams **or a descendant** of their teams |
| `all`  | Always                                                                                    |

- **Single records:** every Policy method for a scoped ability calls one
  shared Platform service (working name `RecordVisibility`) with the user,
  the permission prefix and the record. Controllers authorise with
  `$this->authorize()` / `can` middleware as usual.
- **Lists, searches, exports, reports:** an explicit local scope on each
  scoped model, `Model::query()->visibleTo($user, '<module>.<resource>.view')`,
  provided by a Platform trait. Models declare their owner and team columns
  through a Platform contract. Never a global scope.
- A user's visible team ids (own teams plus descendants) are computed once
  per request and cached per user, invalidated when team membership or the
  team tree changes.
- Scoped tables index `owner_id` and `team_id` together with their common
  sort columns (details per DES).
- **Tests:** every list, search and export endpoint has a test proving that
  an `own`-scope user cannot see another user's records and a `team`-scope
  user cannot see another team's records.

### 5. Module on/off, permissions and navigation

Effective access = **module enabled** AND **permission granted** AND
**record in scope**.

- A disabled module's routes stay registered (route caching needs that) but
  its route group carries a `module:<key>` middleware that returns 404.
- A `Gate::before` rule denies every check that belongs to a disabled
  module: permission names by their `module-key`, and policy abilities by the
  module that owns the model argument (its `App\Modules\<Name>` or
  `Extensions\<Client>` namespace). It runs before the Owner rule, so not
  even the Owner reaches a disabled module.
- Disabled modules' listeners, scheduled tasks and automation
  triggers/actions are skipped.
- Their permissions are hidden in the matrix but kept, so re-enabling a
  module restores the previous grants.
- Navigation is built on the server from the module/navigation registry,
  filtered by enabled modules and permissions, and shared with Inertia. The
  user's permission names are shared as a once prop for hiding buttons; the
  server stays authoritative.
- Core modules (Platform, Contacts) cannot be disabled; disabling a module
  others depend on is blocked until they are disabled.

### 6. Audit

- All authorization changes go through Platform Actions only (create, update
  and delete roles; change the matrix; assign roles to users; change teams
  and memberships; switch modules). Each writes an audit-log entry with the
  actor, time and a before/after diff.
- A Pest architecture test allows spatie's role/permission write APIs only
  inside the Platform module, so no other code can bypass the audit.
- Spatie's permission cache is reset through its own API after changes. The
  cache store follows the install's cache driver (Redis from S2).

## Consequences

- **Positive:** one well-known package for role storage and `can()`
  checks; managers, agents and technicians get the SOW's visibility through
  data, not code; no hidden global context; module switches, permissions
  and navigation agree.
- **Negative / trade-offs:** scoped permissions triple some permission
  names; every scoped model must implement the visibility contract and its
  list tests; the team tree adds a lookup per request (cached).
- **Follow-up work:** TASK to install `spatie/laravel-permission`
  (approved) with teams disabled; DES for the Platform authorization model
  (registry, matrix UI, teams, visibility service, audit); architecture
  tests for the write-API rule.
