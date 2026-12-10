# CRM Project Documentation

Single source of truth for what we are building, how, why, and where it
stands. **Read [RULES.md](RULES.md) before creating or editing anything in
`docs/`.**

## Current status

_Last updated: 2026-12-10_

- **Phase:** Setup. The agent team, documentation system and git repo are
  in place. No CRM features have been built yet.
- **Branches:** all work goes on `dev`; the user merges `dev` into `main` on
  GitHub and deploys ([ADR-0002](decisions/ADR-0002-dev-main-branching-workflow.md)).
- **First client:** Scope of Work received (mobile service business, dated
  2026-11-14; 12 modules, 70 features, 3 phases). The CRM is to stay
  product-agnostic, and client specifics are handled as configuration or packs.
- **Product model:** universal CRM, one install per brand/client, not SaaS
  ([ADR-0004](decisions/ADR-0004-single-brand-install-deployment.md)).
- **Architecture:** modular monolith
  ([ADR-0003](decisions/ADR-0003-application-architecture-style.md)) in
  `app/Modules/{Name}` ([ADR-0005](decisions/ADR-0005-module-structure-app-modules.md));
  MySQL 8 in production on any VPS, manual deploys, SQLite locally
  ([ADR-0007](decisions/ADR-0007-mysql-production-vps-hosting.md)).
- **Extensibility:** universal core + industry packs + per-client extensions
  (drop-in folder or private Composer package, own dependencies allowed);
  modules switched on/off install-wide in the admin panel
  ([ADR-0006](decisions/ADR-0006-customisation-and-extensibility.md)).
- **Releases:** major versions; current + 2 previous majors supported
  ([ADR-0008](decisions/ADR-0008-release-versioning-support-policy.md)).
- **Access control:** `spatie/laravel-permission` roles and permissions with
  own/team/all visibility over teams/branches
  ([ADR-0009](decisions/ADR-0009-authorization-roles-permissions-visibility.md)).
- **Deferred to Phase 2:** MySQL CI job, backup tool choice.
- **Active plan:** none
- **Open blockers:** none
- **Next step:** architect designs the remaining pieces (settings/branding and
  admin panel, module map, integration adapters and webhook ingestion);
  `project-manager` drafts REQ-0001 from the SOW in product-agnostic terms and
  plans Phase 1.

## Sections

| Section      | What it holds                                | Index                                   |
| ------------ | -------------------------------------------- | --------------------------------------- |
| Requirements | What the business/user wants (`REQ`)         | [requirements/](requirements/README.md) |
| Plans        | How requirements are delivered (`PLAN`)      | [plans/](plans/README.md)               |
| Tasks        | Units of work with owner and status (`TASK`) | [tasks/](tasks/README.md) (task board)  |
| Decisions    | Architecture decision records (`ADR`)        | [decisions/](decisions/README.md)       |
| Designs      | Technical designs (`DES`)                    | [designs/](designs/README.md)           |
| Reviews      | QA and security reports (`REV`)              | [reviews/](reviews/README.md)           |
| Progress     | Dated session logs (`LOG`)                   | [progress/](progress/README.md)         |
| Guides       | Developer how-tos (`GUIDE`)                  | [guides/](guides/README.md)             |
| Templates    | Starting point for every document type       | [templates/](templates/)                |

## Tech stack (summary)

Laravel 13 · PHP 8.4 · Fortify auth (2FA, passkeys) · Inertia v3 · React 19 ·
TypeScript · Tailwind CSS v4 · shadcn/ui · Wayfinder · Pest 5 · Larastan
level 7 · Pint · vite-plus. Binding coding rules live in `AGENTS.md` (and
`.ai/rules/` once it exists).

## Agent team

Defined in `.claude/agents/`: `project-manager`, `software-architect`,
`database-engineer`, `backend-developer`, `frontend-developer`, `tester`,
`qa-lead`, `security-analyst`, `devops-engineer`. Who writes which
document is listed in [RULES.md §6](RULES.md#6-who-writes-what).
