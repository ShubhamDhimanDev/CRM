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
- **Active plan:** none
- **Open blockers:** none
- **Next step:** the user supplies the first CRM requirements.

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
