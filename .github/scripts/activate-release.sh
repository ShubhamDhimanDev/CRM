#!/usr/bin/env bash
#
# Runs on the test server, called by .github/workflows/deploy.yml after it
# uploaded a built release to <site>/public_html/.deploy/<release>.
#
# Usage: activate-release.sh <site> <release>
#
# <site> is the folder of the domain in HestiaCP, /home/<user>/web/<domain>.
# The CRM lives in <site>/public_html, and the document root of the domain is
# its folder public/. A deploy replaces every file and folder the release has.
# What the release does not have stays, above all .env and storage/. The
# replaced code is kept in .deploy/previous until the next deploy.
#
# Until the CRM is closed, a failure leaves the running code untouched. After
# that it stays closed: the database may already have changed.

set -euo pipefail
umask 022

site="${1:?usage: activate-release.sh <site> <release>}"
release="${2:?usage: activate-release.sh <site> <release>}"
app="$site/public_html"
work="$app/.deploy"
new="$work/$release"
previous="$work/previous"

php="$(command -v php8.4 || command -v php8.3 || command -v php)" || {
    echo "::error::PHP is not installed on the server."
    exit 1
}

# Wide enough that artisan does not wrap the messages read below.
export COLUMNS=250

closed=false
on_exit() {
    local status=$?
    rm -rf "${work:?}/${release:?}"
    [ "$status" -ne 0 ] || return 0
    if [ "$closed" = true ]; then
        echo "::error::The deploy failed after the CRM was closed for the upgrade, so it stays in maintenance mode. Fix the cause and deploy again; the upgrade resumes."
    else
        echo "::error::The deploy stopped before anything changed. The code that was there is still running."
    fi
}
trap on_exit EXIT

new_artisan() {
    "$php" "$new/artisan" "$@" --no-interaction < /dev/null
}

artisan() {
    "$php" "$app/artisan" "$@" --no-interaction < /dev/null
}

put_in_place() {
    local path name
    rm -rf "${previous:?}"
    mkdir "$previous"
    rm "$new/.env" "$new/storage"
    find "$new" -mindepth 1 -maxdepth 1 -print0 | while IFS= read -r -d '' path; do
        name="$(basename "$path")"
        if [ -e "$app/$name" ] || [ -L "$app/$name" ]; then
            mv "$app/$name" "$previous/$name"
        fi
        mv "$path" "$app/$name"
    done
    artisan storage:link --force
}

mkdir -p "$app"/storage/{app/private,app/public,logs} \
    "$app"/storage/framework/{cache/data,cache/locks,sessions,views}
rm -rf "$new/storage"
ln -s "$app/storage" "$new/storage"
ln -s "$app/.env" "$new/.env"

if [ ! -f "$app/.env" ]; then
    (
        umask 077
        sed -e 's/^APP_ENV=.*/APP_ENV=staging/' \
            -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
            -e 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/' \
            -e 's/^# \(DB_\(HOST\|PORT\|DATABASE\|USERNAME\|PASSWORD\)=\)/\1/' \
            "$new/.env.example" > "$app/.env"
    )
    new_artisan key:generate --force
    trap - EXIT
    rm -rf "${work:?}/${release:?}"
    echo "::error::First deploy: created public_html/.env on the server. Fill in APP_URL and the DB_ values there, then run this workflow again."
    exit 1
fi

url="$(new_artisan config:show app.url | awk '$1 == "app.url" {print $NF}')"
url="${url%/}"

# With the wrong document root, anybody can read the passwords in .env.
if grep -q '^APP_KEY=' <<< "$(curl -fsSL --max-time 20 "$url/.env" 2> /dev/null | tr -d '\0' || true)"; then
    echo "::error::Anybody can read $url/.env. In HestiaCP, set the custom document root of the domain to the directory \"public\". Then change the database password, and deploy again."
    exit 1
fi

# Developer mode shows every visitor the code and settings behind an error.
if grep -Eqi '^(APP_ENV="?local|APP_DEBUG="?(true|1))' "$app/.env"; then
    echo "::warning::This server runs in developer mode. Set APP_ENV=staging (or production) and APP_DEBUG=false in public_html/.env, then run php artisan optimize."
fi

# Checks the database connection and the version before anything changes.
if ! check="$(new_artisan crm:upgrade --dry-run --resume 2>&1)"; then
    echo "$check"
    if [[ "$check" != *"The CRM is not installed yet"* ]]; then
        exit 1
    fi

    put_in_place
    artisan optimize
    echo "::warning::The code is on the server, but the CRM is not installed yet. Run crm:install once on the server, as the setup guide describes."
    exit 0
fi
echo "$check"

# Without a backup there is no way back, so a failed one stops the deploy.
new_artisan crm:backup --reason=deploy

new_artisan down --retry=15
closed=true
put_in_place
artisan crm:upgrade --resume --force
artisan optimize
artisan queue:restart
artisan up
closed=false

if ! curl -fsS -o /dev/null --max-time 20 --retry 3 --retry-all-errors "$url/up"; then
    trap - EXIT
    echo "::error::Release $release is active, but $url/up does not answer. Check that the custom document root of the domain is \"public\", and the logs in public_html/storage/logs."
    exit 1
fi

echo "Release $release is live at $url"
