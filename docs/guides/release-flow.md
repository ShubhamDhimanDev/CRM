---
id: GUIDE-release-flow
title: How to bring a release from staging to the client installs
type: guide
status: current
owner: devops-engineer
created: 2026-12-26
updated: 2026-12-26
related:
    [
        TASK-0041,
        TASK-0040,
        TASK-0145,
        PLAN-0001,
        ADR-0002,
        ADR-0004,
        ADR-0006,
        ADR-0007,
        ADR-0008,
        DES-0006,
    ]
tags: [release, staging, deploy, upgrade, versioning]
---

# How to bring a release from staging to the client installs

**Not tried on a server yet.** Staging does not exist
([TASK-0040](../tasks/TASK-0040-staging-environment-setup.md)). The install, reset
and upgrade commands were run on a development computer with SQLite; the server
steps come from [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md).
Correct this guide after the first real release.

## When to use this

- Releasing a new version of the CRM.
- Bringing a released version to staging or to a client.
- Emptying staging and filling it again.
- An upgrade failed and the install has to go back.

## Who does what

| Step                               | Who                               |
| ---------------------------------- | --------------------------------- |
| 1. Prepare the release on `dev`    | Agents; the user approves commits |
| 2. Check it on staging             | The user deploys; `qa-lead` tests |
| 3. Merge `dev` into `main` and tag | The user, on GitHub               |
| 4. Upgrade each client install     | The user                          |

Agents never merge to `main`, tag or deploy (ADR-0002). An install always runs a
tag, never a branch (ADR-0008). Staging is the exception: before the tag exists it
runs the commit of `dev` that is to be released.

The examples use the path `/var/www/crm` and the user `deploy`, as in
[Queue workers and the scheduler](queue-workers-and-scheduler.md).

## Steps

### 1. Prepare the release on `dev`

1. Choose the number with ADR-0008 section 1: patch for fixes only, minor for
   additions, major for anything that breaks.
2. Finish the section of the version in the [changelog](changelog.md): what
   changed, the date, and the upgrade notes.
3. For a new major, write `docs/guides/upgrade-to-v<N>.md`. `crm:upgrade` names
   that file at the end when it exists. Set `upgrade.minimum_from` in
   `config/crm.php` to the lowest version that may upgrade to this major.
4. Set `version` in `config/crm.php`. This belongs in the commit of the release.
5. Run the checks: `composer ci:check` and `npm run build`. GitHub runs
   `composer ci:check` only for pull requests and for pushes to `main`, so open the
   pull request from `dev` to `main` now and leave it open until step 3.

**Go on when** every check is green and the changelog is complete.

### 2. Check it on staging

1. Bring the commit of `dev` to staging with
   [the automatic deploy](automatic-deploy-to-test-server.md): run its workflow for
   `dev`. By itself it deploys only `main`.
2. Test both ways a client gets the release:
    - **Upgrade:** start from the previous release with data in it and run
      `crm:upgrade`. The first release has no such start.
    - **New install:** [reset staging](#reset-staging) for each industry pack that
      the release changes, at least for the pack of the next client.
3. Follow the upgrade notes word for word, and correct them where they are wrong.
4. `qa-lead` tests the release and gives the verdict in a review.

**Go on when** the verdict is `GO` or `GO WITH FOLLOW-UPS`, and the commit on
staging is the last one of the pull request. A fix afterwards means testing again.

### 3. Merge and tag

The user, on GitHub:

1. Check that the pull request from `dev` to `main` is green, and merge it.
2. Create the tag `v<version>` on `main`, for example `v1.0.0`, with the changelog
   section as its text. The number is the one in `config/crm.php`. Nothing checks
   this automatically yet.
3. Never move or reuse a tag. A mistake gets a new patch version.
4. For the first release of a new major, first cut `support/<N>.x` from the last tag
   of the major before it. Fixes for older majors are made and tagged there.

### 4. Upgrade the client installs

1. List the installs and their versions. Each may jump to any later version of its
   own major. Across majors it goes one major at a time, starting from the latest
   release of its own (ADR-0008 section 4).
2. Start with the install where a problem hurts least, and wait a working day before
   the others. Security fixes do not wait.
3. Agree on a time with the client and send them what changes for their staff.
4. Per install: read the upgrade notes of every version in between, then follow the
   deploy steps.
5. Write down the install, the version, the date and who did it, outside this
   repository: client names do not belong here.

## Deploy steps for staging and clients

1. **Back up:** `php artisan crm:backup --reason=deploy` ([Backups](backups.md)), and
   copy the file off the server if that does not happen by itself. Without the `APP_KEY` of `.env`, the stored connections and other
   encrypted values cannot be read any more. Without the `VAPID_*` keys, every
   device has to switch push notifications on again.
2. Note the running tag, to be able to go back: `git describe --tags`.
3. Look at the queue: `php artisan queue:failed`. Clear up failed jobs first.
4. Close the CRM: `php artisan down`. For a patch release without migrations this
   can be left out.
5. Get the code. The three `clear` commands come first, or the build and the
   upgrade still work with the old version number, routes and listeners:

    ```bash
    php artisan config:clear
    php artisan route:clear
    php artisan event:clear
    git fetch --tags
    git checkout v1.0.0
    composer install --no-dev --optimize-autoloader
    npm ci
    npm run build
    ```

    On staging, before the tag exists, check out the commit instead. Leave out
    `--no-dev` there when example data is wanted (see "Reset staging"). An install
    with client extensions runs Composer with its own file
    ([ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md)).

6. See what the upgrade would do. This changes nothing, and names what blocks it:

    ```bash
    php artisan crm:upgrade --dry-run
    ```

7. Upgrade. `--force` skips the question it asks in production:

    ```bash
    php artisan crm:upgrade --force
    ```

    It runs the migrations and the upgrade steps, and adds new permissions and new
    templates, rules and views of the pack. What an admin changed stays as it is. Do
    not run `php artisan migrate` instead: that skips the rest and the version.

8. Load the new code everywhere:

    ```bash
    php artisan optimize
    php artisan queue:restart
    sudo systemctl reload php8.4-fpm
    ```

9. Open the CRM: `php artisan up`.
10. Check:
    - `/up` answers, and an Owner can log in.
    - A deal, a quote PDF and the dashboard open.
    - The queue workers run, and `php artisan schedule:list` shows the tasks.
    - The admin page "Connections" shows every connection as working.
    - `storage/logs` and `php artisan queue:failed` show nothing new.
11. Look at the logs and the failed jobs again the next morning, after the nightly
    tasks ran.

## A new client install

Prepare the server as ADR-0007 section 3 says, check out the tag, and run steps 5
and 8 to 11 above. In place of the backup and the upgrade:

1. Fill in `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, the
   database, the mail server and `QUEUE_FAILED_ALERT_MAIL_TO`. Create the key with
   `php artisan key:generate`.
2. `php artisan crm:install --force` asks for the name, country values, tax, pack
   and first Owner. Without questions, for example in a script, every answer is an
   option; see `php artisan crm:install --help`.
3. `php artisan storage:link` ([Serving uploaded brand images](brand-image-storage.md)).
4. `php artisan notifications:vapid`, once per install. It writes to `.env`, so do it
   before `php artisan optimize`. The server needs outgoing HTTPS to the hosts in
   `services.web_push.hosts`.
5. Set up the workers and the scheduler, and the [daily backup](backups.md).
6. The web server's access log must not keep the token of public links: mask the
   path of `/p/...`.

## Reset staging

Staging holds test data only. This deletes everything in its database.

1. Make sure this is staging: `php artisan env` must say `staging`. With
   `APP_ENV=production` the first command below refuses, which protects the
   clients. Never set another value on a client's server to get around that.
2. Stop the queue workers, so none works on the old records.
3. Empty the database and install again, once per pack to be tested:

    ```bash
    php artisan db:wipe --force
    php artisan crm:install --no-interaction --pack=mobile-service \
        --name="Staging Brand" --legal-name="Staging Brand" \
        --locale=en-AU --timezone=Australia/Sydney --currency=AUD \
        --tax-label=GST --tax-rate=10 --prices-include-tax \
        --owner-name="Test Owner" --owner-email=owner@example.com
    ```

    The command prints a link to set the password of the Owner. It works for 60
    minutes. The packs are the folders in `app/Modules/Platform/Packs`, without
    `core`, which every install gets.

4. For busy lists and dashboards, add two years of made-up records (about a minute):
   `php artisan db:seed --class=ExampleDataSeeder`. This needs Composer's development
   packages, so install without `--no-dev` first.
5. Delete old files in `storage/app` that belong to the deleted records.
6. Clear the cache with `php artisan optimize:clear`, run `php artisan optimize` and
   start the workers.
7. Connect the test accounts of the outside services again. They are gone with the
   database. Never connect a client's real account to staging.

To test an upgrade, install the previous tag this way, add data, and then follow the
deploy steps with the new version.

## When an upgrade fails

The command says what went wrong, and the CRM stays closed.

- **The cause is clear and small** (a missing right of the database user, a full
  disk): fix it and run `php artisan crm:upgrade --resume --force`.
- **Otherwise go back:** check out the tag noted before, run Composer and the build
  for it, restore the **database from the backup**, then `php artisan optimize`,
  `php artisan queue:restart` and `php artisan up`. The old code does not run on the
  new database, and there is no command that undoes an upgrade.

Whatever customers and staff entered after the backup is lost when going back. That
is why the CRM stays closed until the checks of step 10 pass.

## Gotchas

- `crm:upgrade` refuses a lower version, a jump over a major, and extensions or packs
  that do not support the new major. It changes nothing then.
- Install and upgrade share a lock: a second one started at the same time refuses.
- "Sections waiting for their module" in the output is not an error: a pack contains
  something this version cannot use yet.
- The first upgrade to 1.0.0 has its own notes about two-factor login and the nightly
  erasing of deleted contacts; see the [changelog](changelog.md#upgrade-notes).
- Releases in separate folders must share one `storage/` folder and `.env`.
