---
id: TASK-0044
title: Security review of the M0 foundations
type: task
status: in-review
owner: security-analyst
priority: high
plan: PLAN-0001
plan_rows: [37]
depends_on:
    [
        TASK-0013,
        TASK-0014,
        TASK-0015,
        TASK-0016,
        TASK-0017,
        TASK-0018,
        TASK-0019,
        TASK-0020,
        TASK-0021,
        TASK-0022,
        TASK-0023,
        TASK-0024,
        TASK-0025,
        TASK-0026,
        TASK-0027,
        TASK-0028,
        TASK-0029,
        TASK-0030,
        TASK-0031,
        TASK-0032,
        TASK-0033,
        TASK-0034,
        TASK-0035,
        TASK-0036,
        TASK-0037,
        TASK-0038,
        TASK-0039,
        TASK-0040,
        TASK-0041,
        TASK-0042,
        TASK-0043,
    ]
created: 2026-12-10
updated: 2026-12-28
related: [REQ-0001, ADR-0004, ADR-0009]
tags: [m0, review, security]
---

# TASK-0044: Security review of the M0 foundations

## Description

Review the M0 foundations for security: authorization and module gating, invitations, settings, credential storage, webhook pipeline, file uploads (logo), and dependencies.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #37. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, #65, A3.

## Acceptance criteria

- [x] A REV (type `security`) is written from `docs/templates/review.md` and indexed in `docs/reviews/README.md`.
- [x] It covers: `Gate::before` order, `visibleTo` and policies, invitation links, registration disabled, secrets redaction in logs/audit/props, encrypted credentials, webhook signature and idempotency, upload validation, `composer audit` and `npm audit`.
- [x] Every finding has a severity; blocking findings become tasks through `project-manager`.
- [x] The REV records a verdict.

## Implementation notes

- Files/areas: `docs/reviews/`.
- Depends on: [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md), [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0015](TASK-0015-audit-log-writer.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0017](TASK-0017-install-permissions-registry.md), [TASK-0018](TASK-0018-module-registry-navigation.md), [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0020](TASK-0020-invitation-only-user-admin.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md), [TASK-0022](TASK-0022-branding-delivery-frontend.md), [TASK-0023](TASK-0023-roles-permission-matrix-ui.md), [TASK-0024](TASK-0024-users-teams-admin-ui.md), [TASK-0025](TASK-0025-invitation-acceptance-page.md), [TASK-0026](TASK-0026-audit-log-viewer-ui.md), [TASK-0027](TASK-0027-crm-install-upgrade-pack-loader.md), [TASK-0028](TASK-0028-custom-field-definitions-values.md), [TASK-0029](TASK-0029-custom-field-filters-tags.md), [TASK-0030](TASK-0030-custom-fields-tags-ui.md), [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0034](TASK-0034-notification-centre-ui.md), [TASK-0035](TASK-0035-pwa-manifest-service-worker.md), [TASK-0036](TASK-0036-web-push-channel.md), [TASK-0037](TASK-0037-automation-rule-registry.md), [TASK-0038](TASK-0038-automation-timed-actions-scheduler.md), [TASK-0039](TASK-0039-queues-scheduler-operations.md), [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0041](TASK-0041-release-flow-guide.md), [TASK-0042](TASK-0042-shared-ui-kit-data-table.md), [TASK-0043](TASK-0043-foundation-test-audit.md).

## Checklist

- [x] REV created from `docs/templates/review.md` and indexed
- [x] Verdict recorded
- [ ] Follow-up tasks requested from `project-manager`

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-28 - security-analyst - reviewed in [REV-0021](../reviews/REV-0021-task-0044-security-m0.md): sign-in, passwords, sessions and headers hardened. Fixes and tests are in the same change; status `in-review`.

## Outcome

Reviewed in [REV-0021](../reviews/REV-0021-task-0044-security-m0.md).
