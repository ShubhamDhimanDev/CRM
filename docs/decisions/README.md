# Decisions (ADRs)

Architecture and technical decisions with their context and consequences.
Written by `software-architect` (and `database-engineer` for data decisions);
accepted by the user. Accepted ADRs are never rewritten - supersede them with
a new ADR. Template: [decision.md](../templates/decision.md).

| ID                                                                 | Title                                                                                        | Status   | Date       | Superseded by |
| ------------------------------------------------------------------ | -------------------------------------------------------------------------------------------- | -------- | ---------- | ------------- |
| [ADR-0001](ADR-0001-record-decisions-and-work-in-docs.md)          | Record decisions and work in `docs/`                                                         | accepted | 2026-12-10 |               |
| [ADR-0002](ADR-0002-dev-main-branching-workflow.md)                | Work on `dev`, merge to `main` manually on GitHub                                            | accepted | 2026-12-10 |               |
| [ADR-0003](ADR-0003-application-architecture-style.md)             | Application architecture style - modular monolith                                            | accepted | 2026-12-10 |               |
| [ADR-0004](ADR-0004-single-brand-install-deployment.md)            | Deployment model - single-brand installs, no multi-tenancy                                   | accepted | 2026-12-10 |               |
| [ADR-0005](ADR-0005-module-structure-app-modules.md)               | Module structure - app/Modules/{Name}                                                        | accepted | 2026-12-10 |               |
| [ADR-0006](ADR-0006-customisation-and-extensibility.md)            | Customisation and extensibility - universal core, packs, per-client extensions               | accepted | 2026-12-10 |               |
| [ADR-0007](ADR-0007-mysql-production-vps-hosting.md)               | Database and hosting - MySQL in production, any VPS, manual deploys                          | accepted | 2026-12-10 |               |
| [ADR-0008](ADR-0008-release-versioning-support-policy.md)          | Release versioning and support policy                                                        | accepted | 2026-12-10 |               |
| [ADR-0009](ADR-0009-authorization-roles-permissions-visibility.md) | Authorization - roles, permissions and team/branch visibility with spatie/laravel-permission | accepted | 2026-12-10 |               |
| [ADR-0010](ADR-0010-php-83-and-mariadb-support.md)                 | Support PHP 8.3 and MariaDB beside PHP 8.4 and MySQL                                         | accepted | 2026-12-26 |               |
| [ADR-0011](ADR-0011-backups-built-into-the-crm.md)                 | Backups built into the CRM, with the programs of the database                                | proposed | 2026-12-31 |               |
