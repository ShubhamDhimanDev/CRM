---
id: ADR-0010
title: Support PHP 8.3 and MariaDB beside PHP 8.4 and MySQL
type: decision
status: accepted
owner: software-architect
deciders: [user]
created: 2026-12-26
updated: 2026-12-26
related: [ADR-0003, ADR-0007, DES-0006, DES-0009, TASK-0040, TASK-0143]
superseded_by:
tags: [php, database, mariadb, mysql, hosting]
---

# ADR-0010: Support PHP 8.3 and MariaDB beside PHP 8.4 and MySQL

## Context

The test server runs HestiaCP, which installs MariaDB (10.11 there) and not MySQL.
`crm:install` refused it, and the CRM needed PHP 8.4. On 2026-12-26 the user asked
to make the project compatible with PHP 8.3 and this MariaDB.

## Options considered

1. **Support both** (chosen) - works on common hosting panels as they are. Two more
   combinations to test.
2. **MySQL 8 beside MariaDB on the server** - no change to the code, but a second
   database server that the panel does not manage or update.

## Decision

We will support **PHP 8.3 and newer** and, as production database, **MySQL 8.0 or
newer or MariaDB 10.11 or newer**. This changes "always MySQL 8" and "PHP 8.4" in
[ADR-0007](ADR-0007-mysql-production-vps-hosting.md) and
[ADR-0003](ADR-0003-application-architecture-style.md); the rest of them stands.

- `composer.json` resolves packages for PHP 8.3 (`config.platform.php`), so the lock
  file never holds one that needs more. That means Symfony 7.4 and Pest 4 instead of
  Symfony 8 and Pest 5.
- PHP 8.4 functions such as `array_find()` may be used: `symfony/polyfill-php84` adds
  them. New syntax and classes of PHP 8.4 may not. `Platform\Data\Decimal` takes the
  place of `BcMath\Number` (DES-0009 M4).
- Code for MySQL only checks for both drivers, `mysql` and `mariadb`. The portability
  rules of ADR-0007 section 1 hold for MariaDB too.
- CI runs on PHP 8.3 and 8.4.

## Consequences

- **Positive:** installs on a standard HestiaCP server; one code base for all.
- **Negative / trade-offs:** no packages that need PHP 8.4 until 8.3 is dropped; the
  database tests have to pass on two servers.
- **Follow-up work:** [TASK-0143](../tasks/TASK-0143-mysql-full-test-run.md) (the whole
  suite on MySQL, now on MariaDB too).
