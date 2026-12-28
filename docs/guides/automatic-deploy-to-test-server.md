---
id: GUIDE-automatic-deploy-to-test-server
title: How to set up the automatic deploy to the test server (HestiaCP)
type: guide
status: current
owner: devops-engineer
created: 2026-12-26
updated: 2026-12-26
related: [TASK-0040, ADR-0002, ADR-0004, ADR-0007, ADR-0010, DES-0006]
tags: [deploy, staging, ci, hestiacp]
---

# How to set up the automatic deploy to the test server (HestiaCP)

Every push to `main` runs `.github/workflows/deploy.yml`. GitHub builds the CRM and
sends it to the test server over SSH, where `.github/scripts/activate-release.sh`
upgrades the database and switches to the new release. The server needs no Node,
Composer or Git.

## When to use this

- Connecting the test server (staging) for the first time.
- A deploy failed, or the CRM stays in maintenance mode after one.

For the test server only. Client installs are upgraded by hand, from a tag
([release flow](release-flow.md)).

## Where things are on the server

Everything is in the folder of the domain, `/home/<user>/web/<domain>`:

| Path                         | Content                                                        |
| ---------------------------- | -------------------------------------------------------------- |
| `private/crm/releases/`      | The code, one folder per deploy; the newest three are kept     |
| `private/crm/current`        | Link to the active release, for cron, the worker and `artisan` |
| `private/crm/shared/.env`    | The settings, kept between deploys                             |
| `private/crm/shared/storage` | Uploads and logs, kept between deploys                         |
| `public_html`                | Copy of `public/`, written by each deploy                      |

Leave "Custom document root" off in HestiaCP. It replaces a link by the folder it
points to, so the site would stay on one release.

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
version, for example `PHP-8_4`, switch on
SSL with Let's Encrypt and the redirect to HTTPS.

### 2. Folder and SSH access

```bash
/usr/local/hestia/bin/v-change-user-shell $U bash
install -d -o $U -g $U $S/private/crm
[ ! -f $S/public_html/index.html ] || mv $S/public_html/index.html $S/private/

ssh-keygen -t ed25519 -N '' -C github-deploy -f /root/crm_deploy_key
install -d -m 700 -o $U -g $U /home/$U/.ssh
cat /root/crm_deploy_key.pub >> /home/$U/.ssh/authorized_keys
chown $U:$U /home/$U/.ssh/authorized_keys
chmod 600 /home/$U/.ssh/authorized_keys
```

If the CRM was already installed by hand in `public_html`, move that copy out, and keep
its settings and uploads. A deploy refuses to run while it is there, because the
browser could read `.env`:

```bash
install -d -o $U -g $U $S/private/crm/shared
mv $S/public_html $S/private/by-hand
install -d -o $U -g $U -m 751 $S/public_html
cp -a $S/private/by-hand/.env $S/private/crm/shared/.env
cp -a $S/private/by-hand/storage $S/private/crm/shared/storage
```

In HestiaCP, switch off "Custom document root" for the domain. With `.env` in place,
the first deploy goes straight to installing or upgrading.

### 3. GitHub secrets

In the repository: Settings, Secrets and variables, Actions, "New repository secret".

| Secret            | Value                                              |
| ----------------- | -------------------------------------------------- |
| `VPS_HOST`        | The address in `$IP`                               |
| `VPS_USER`        | The user in `$U`                                   |
| `VPS_SITE_PATH`   | Output of `echo $S`                                |
| `VPS_SSH_KEY`     | Output of `cat /root/crm_deploy_key`, all lines    |
| `VPS_KNOWN_HOSTS` | Output of `ssh-keyscan -p $PORT $IP 2>/dev/null`   |
| `VPS_PORT`        | Output of `echo $PORT`; not needed when it is `22` |

Then delete the private key from the server: `rm /root/crm_deploy_key`.

### 4. Database and first deploy

1. Create a database and its user in HestiaCP.
2. Start the workflow: Actions, "deploy", "Run workflow". The first run stops on
   purpose after it created `private/crm/shared/.env` with a new `APP_KEY`.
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
    su - $U -c "cd $S/private/crm/current && $PHP artisan crm:install"
    su - $U -c "cd $S/private/crm/current && $PHP artisan notifications:vapid && $PHP artisan optimize"
    ```

### 5. Scheduler and queue worker

In HestiaCP, add a cron job for the user that runs every minute (`* * * * *`), with
the output of this as its command:

```bash
echo "$PHP $S/private/crm/current/artisan schedule:run >/dev/null 2>&1"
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
WorkingDirectory=$S/private/crm/current
ExecStart=/usr/bin/$PHP $S/private/crm/current/artisan queue:work database --queue=webhooks,notifications,default,automation,integrations,imports,reports --sleep=1 --tries=3 --timeout=60 --max-time=3600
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

From now on every push to `main` is deployed. To deploy another branch, choose it
under "Run workflow".

## When a deploy fails

The error is at the end of the "Upload and activate the release" step.

- **Before anything changed:** the previous release keeps running. Fix the cause and
  run the workflow again.
- **After the CRM was closed:** it shows the maintenance page, because the database
  may have changed already. Push the fix, or run the workflow again; the upgrade
  resumes and the CRM opens.
- **"`/up` does not answer":** the new release is active, but the web server does
  not reach it. Check the PHP version of the domain, the certificate, and
  `private/crm/shared/storage/logs`.

## Gotchas

- The deploy does not wait for the `tests` workflow and makes no backup. Keep test
  data only on this server.
- The logs of the workflow are public while the repository is public. Run
  `crm:install` on the server and not in a workflow: it prints the link that sets the
  Owner's password.
- After a change in `.env`, run `php8.4 artisan optimize` and
  `php8.4 artisan queue:restart` in `private/crm/current`, as the user of the domain.
- The site relies on Apache behind nginx, HestiaCP's default. With nginx alone, the
  web template of the domain must send unknown addresses to `index.php`.
- `ExampleDataSeeder` needs Composer's development packages, which a deploy leaves
  out.
