---
id: GUIDE-automatic-deploy-to-test-server
title: How to set up the automatic deploy to the test server (HestiaCP)
type: guide
status: current
owner: devops-engineer
created: 2026-12-26
updated: 2026-12-28
related: [TASK-0040, ADR-0002, ADR-0004, ADR-0007, ADR-0010, DES-0006]
tags: [deploy, staging, ci, hestiacp]
---

# How to set up the automatic deploy to the test server (HestiaCP)

When the `tests` workflow passes for a push to `main`,
`.github/workflows/deploy.yml` builds the CRM in one job and sends it to the test
server over SSH in a second one. There `.github/scripts/activate-release.sh` upgrades
the database and switches to the new release. The server needs no Node, Composer or
Git.

The job that installs packages has no access to the server. The deploy key can only
hand over a release: the server answers it with one script,
`/usr/local/bin/crm-deploy`, and never with a shell.

## When to use this

- Connecting the test server (staging) for the first time.
- A deploy failed, or the CRM stays in maintenance mode after one.

For the test server only. Client installs are upgraded by hand, from a tag
([release flow](release-flow.md)).

## Where things are on the server

The CRM lives in `/home/<user>/web/<domain>/public_html`, installed by hand or by the
first deploy. A deploy replaces the code there and keeps everything the release does
not have, above all:

| Path               | Content                                             |
| ------------------ | --------------------------------------------------- |
| `.env`             | The settings                                        |
| `storage/`         | Uploads, logs and the keys of the Claude connection |
| `.deploy/previous` | The code before the last deploy, until the next one |

**The document root of the domain must be `public_html/public`.** With
`public_html` itself, anybody can read `.env`; a deploy that notices this stops.

## Steps

The commands run as `root`. Set these first, in the same terminal:

```bash
U=hestia-user            # the HestiaCP user that owns the domain
D=crm.example.com        # the domain
IP=203.0.113.10          # the public address of the server
S=/home/$U/web/$D
PHP=php8.4               # or php8.3
PORT=$(sshd -T | awk '/^port /{print $2; exit}')
```

### 1. PHP 8.3 or 8.4

```bash
$PHP -v || /usr/local/hestia/bin/v-add-web-php ${PHP#php}
apt install -y $PHP-{cli,fpm,mysql,bcmath,intl,gd,mbstring,xml,curl,zip}
```

Then in HestiaCP, edit the domain: set the backend template to the same
version, for example `PHP-8_4`, set "Custom document root" to the directory `public`, and switch on
SSL with Let's Encrypt and the redirect to HTTPS.

### 2. Folder and SSH access

```bash
/usr/local/hestia/bin/v-change-user-shell $U bash
install -d -o $U -g $U $S/public_html/public

curl -fsSL https://raw.githubusercontent.com/ShubhamDhimanDev/CRM/main/.github/scripts/receive-release.sh -o /root/crm-deploy
less /root/crm-deploy    # look at it first
install -o root -g root -m 755 /root/crm-deploy /usr/local/bin/crm-deploy

ssh-keygen -t ed25519 -N '' -C crm-deploy -f /root/crm_deploy_key
install -d -m 700 -o $U -g $U /home/$U/.ssh
printf '\nrestrict,command="/usr/local/bin/crm-deploy %s" %s\n' "$S" "$(cat /root/crm_deploy_key.pub)" >> /home/$U/.ssh/authorized_keys
chown $U:$U /home/$U/.ssh/authorized_keys
chmod 600 /home/$U/.ssh/authorized_keys
```

Use this key for the CRM only. Keys that other sites deploy with stay as they are.

### 3. GitHub secrets

In the repository: Settings, Secrets and variables, Actions, "New repository secret".

| Secret            | Value                                              |
| ----------------- | -------------------------------------------------- |
| `VPS_HOST`        | The address in `$IP`                               |
| `VPS_USER`        | The user in `$U`                                   |
| `VPS_DEPLOY_KEY`  | Output of `cat /root/crm_deploy_key`, all lines    |
| `VPS_KNOWN_HOSTS` | Output of `ssh-keyscan -p $PORT $IP 2>/dev/null`   |
| `VPS_PORT`        | Output of `echo $PORT`; not needed when it is `22` |

Then delete the private key from the server: `rm /root/crm_deploy_key`.

#### Moving from `VPS_SSH_KEY`

Deploys set up before 2026-12-28 use the secrets `VPS_SSH_KEY` and `VPS_SITE_PATH`, with
a key that can run anything. They keep working, with a warning. To move over:

1. Run the commands of step 2, except the first two, and add `VPS_DEPLOY_KEY`. It
   counts before `VPS_SSH_KEY`.
2. Run the workflow and check that it is green without the warning.
3. Delete the secrets `VPS_SSH_KEY` and `VPS_SITE_PATH` of this repository. Remove the
   old key from `authorized_keys` only if nothing else uses it.

### 4. Database and first deploy

Is the CRM already installed in `public_html`? Then only run the workflow (Actions,
"deploy", "Run workflow") and go on with step 5.

1. Create a database and its user in HestiaCP.
2. Start the workflow: Actions, "deploy", "Run workflow". The first run stops on
   purpose after it created `public_html/.env` with a new `APP_KEY`.
3. Fill in that file. Put a password with special characters in double quotes.

    ```ini
    APP_NAME=CRM
    APP_URL=https://crm.example.com
    DB_CONNECTION=mariadb
    DB_HOST=localhost
    DB_DATABASE=user_crm
    DB_USERNAME=user_crm
    DB_PASSWORD="..."
    ```

    HestiaCP installs MariaDB unless MySQL 8 was chosen; see
    `mysql -e 'select version()'`. With MySQL 8, use `DB_CONNECTION=mysql`. Leave
    `APP_ENV=staging`.

4. Run the workflow again. It puts the code in place and warns that the CRM is not
   installed yet.
5. Install it. The command asks for the brand, the pack and the first Owner:

    ```bash
    su - $U -c "cd $S/public_html && $PHP artisan crm:install"
    su - $U -c "cd $S/public_html && $PHP artisan notifications:vapid && $PHP artisan optimize"
    ```

### 5. Scheduler and queue worker

In HestiaCP, add a cron job for the user that runs every minute (`* * * * *`), with
the output of this as its command:

```bash
echo "$PHP $S/public_html/artisan schedule:run >/dev/null 2>&1"
```

The queue worker, as a service:

```bash
cat > /etc/systemd/system/crm-queue.service <<UNIT
[Unit]
Description=CRM queue worker (all named queues)
After=network.target

[Service]
User=$U
Group=$U
WorkingDirectory=$S/public_html
ExecStart=/usr/bin/$PHP $S/public_html/artisan queue:work database --queue=webhooks,notifications,default,automation,integrations,imports,reports --sleep=1 --tries=3 --timeout=60 --max-time=3600
Restart=always
RestartSec=3
TimeoutStopSec=70

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now crm-queue
systemctl status crm-queue --no-pager
```

From now on every push to `main` is deployed once its tests pass. To deploy another
branch, choose it under "Run workflow"; that does not wait for tests.

## When a deploy fails

The error is at the end of the "Upload and activate the release" step.

- **Nothing was deployed:** the tests failed, or `main` got a newer commit meanwhile.
  That one is deployed when its own tests pass.
- **Before anything changed:** the previous release keeps running. Fix the cause and
  run the workflow again.
- **"The database could not be written out", or another message about the backup:** the
  backup before the deploy failed and nothing was changed. The reason is also under Admin,
  Backups, and in `public_html/storage/logs`. Fix it and run the workflow again.
- **After the CRM was closed:** it shows the maintenance page, because the database
  may have changed already. Push the fix, or run the workflow again; the upgrade
  resumes and the CRM opens.
- **"`/up` does not answer":** the new release is active, but the web server does
  not reach it. Check the custom document root, the PHP version of the domain, the certificate, and
  `public_html/storage/logs`.

## Gotchas

- Do not run `git pull`, Composer or npm in `public_html` any more. The deploy brings
  all of it, and changes made there to the code are lost with the next one.
- Every deploy makes a [backup](backups.md) first, within the 20 minutes the deploy job
  has. Keep test data only on this server.
- The deploy waits for the workflow with the name `tests`. After renaming it, or
  adding tests in another workflow, change `deploy.yml` too.
- `/usr/local/bin/crm-deploy` is not updated by a deploy. After a change of
  `receive-release.sh`, copy it again as in step 2.
- Whoever has the deploy key can still replace the code of the CRM, which runs as the
  user of the domain. Give the CRM a HestiaCP user of its own when that user has other
  sites.
- The logs of the workflow are public while the repository is public. Run
  `crm:install` on the server and not in a workflow: it prints the link that sets the
  Owner's password.
- After a change in `.env`, run `php8.4 artisan optimize` and
  `php8.4 artisan queue:restart` in `public_html`, as the user of the domain.
- The site relies on Apache behind nginx, HestiaCP's default. With nginx alone, the
  web template of the domain must send unknown addresses to `index.php`.
- To fill an empty install with 60 made-up leads and their quotes, jobs, invoices and
  payments, run `php8.4 artisan db:seed --class=DemoDataSeeder` in `public_html`. It
  sends no email. It asks for a password for the demo staff; without one, nobody can
  sign in as them. If a run was stopped, run it again: it deletes what is there first.
  To only delete the demo data, run `php8.4 artisan db:seed --class=RemoveDemoDataSeeder`.
  Both ask before they delete, and records of your own stay. `ExampleDataSeeder`, with 30,000 deals, needs Composer's
  development packages, which a deploy leaves out.
