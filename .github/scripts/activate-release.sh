#!/usr/bin/env bash
#
# Runs on the test server, called by .github/workflows/deploy.yml after it
# uploaded a built release to <site>/private/crm/releases/<release>.
#
# Usage: activate-release.sh <site> <release>
#
# <site> is the folder of the domain in HestiaCP, /home/<user>/web/<domain>:
#
#   private/crm/releases/<release>   the code, one folder per deploy
#   private/crm/current              link to the active release, for cron,
#                                    the queue worker and artisan by hand
#   private/crm/shared               .env and storage/, kept between releases
#   public_html                      copy of public/, and an index.php that
#                                    loads the active release
#
# public_html is a real folder because HestiaCP replaces a linked document
# root with the folder it points to, which would pin the site to one release.
#
# Until the CRM is closed, a failure leaves the running release untouched.
# After that it stays closed: the database may already have changed.

set -euo pipefail
umask 022

site="${1:?usage: activate-release.sh <site> <release>}"
base="$site/private/crm"
public="$site/public_html"
release="${2:?usage: activate-release.sh <site> <release>}"
dir="$base/releases/$release"
shared="$base/shared"
keep=3

php="$(command -v php8.4 || command -v php8.3 || command -v php)" || {
    echo "::error::PHP is not installed on the server."
    exit 1
}

if [ ! -d "$public" ]; then
    echo "::error::There is no public_html folder in VPS_SITE_PATH. It must be the folder of the domain, like /home/<user>/web/<domain>."
    exit 1
fi

# The app itself must never lie in the public folder, where .env could be read.
for file in .env artisan .git; do
    if [ -e "$public/$file" ]; then
        echo "::error::public_html holds $file of a copy installed by hand. Move that copy out first; see the setup guide."
        exit 1
    fi
done

# Wide enough that artisan does not wrap the messages read below.
export COLUMNS=250

closed=false
on_exit() {
    local status=$?
    [ "$status" -ne 0 ] || return 0
    if [ "$closed" = true ]; then
        echo "::error::The deploy failed after the CRM was closed for the upgrade, so it stays in maintenance mode. Fix the cause and deploy again; the upgrade resumes."
    else
        rm -rf "$dir"
        echo "::error::The deploy failed before anything changed. The previous release, if there is one, is still running."
    fi
}
trap on_exit EXIT

artisan() {
    "$php" "$dir/artisan" "$@" --no-interaction < /dev/null
}

switch_to_release() {
    ln -sfn "releases/$release" "$base/current.new"
    mv -T "$base/current.new" "$base/current"

    # The new asset files have new names, so open pages keep theirs.
    find "$dir/public" -mindepth 1 -maxdepth 1 ! -name index.php ! -name storage \
        -exec cp -R -t "$public" {} +
    find "$public/build" -type f -mtime +30 -delete
    ln -sfn "$shared/storage/app/public" "$public/storage"
    printf "<?php\n\nrequire '%s/public/index.php';\n" "$dir" > "$public/index.php.new"
    mv "$public/index.php.new" "$public/index.php"
}

prune_releases() {
    local current old
    current="$(basename "$(readlink "$base/current")")"
    find "$base/releases" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' \
        | sort -r | tail -n "+$((keep + 1))" \
        | while read -r old; do
            [ "$old" = "$current" ] || rm -rf "${base:?}/releases/$old"
        done
}

mkdir -p "$shared"/storage/{app/private,app/public,logs} \
    "$shared"/storage/framework/{cache/data,cache/locks,sessions,views}
rm -rf "$dir/storage"
ln -s "$shared/storage" "$dir/storage"

if [ ! -f "$shared/.env" ]; then
    (
        umask 077
        sed -e 's/^APP_ENV=.*/APP_ENV=staging/' \
            -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' \
            -e 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/' \
            -e 's/^# \(DB_\(HOST\|PORT\|DATABASE\|USERNAME\|PASSWORD\)=\)/\1/' \
            "$dir/.env.example" > "$shared/.env"
    )
    ln -s "$shared/.env" "$dir/.env"
    artisan key:generate --force
    trap - EXIT
    rm -rf "$dir"
    echo "::error::First deploy: created private/crm/shared/.env on the server. Fill in APP_URL and the DB_ values there, then run this workflow again."
    exit 1
fi

ln -s "$shared/.env" "$dir/.env"
artisan storage:link --force

# Checks the database connection and the version before anything changes.
if ! check="$(artisan crm:upgrade --dry-run --resume 2>&1)"; then
    echo "$check"
    if [[ "$check" != *"The CRM is not installed yet"* ]]; then
        exit 1
    fi

    artisan optimize
    switch_to_release
    prune_releases
    echo "::warning::The code is on the server, but the CRM is not installed yet. Run crm:install once on the server, as the setup guide describes."
    exit 0
fi
echo "$check"

artisan down --retry=15
closed=true
artisan crm:upgrade --resume --force
artisan optimize
switch_to_release
artisan queue:restart
artisan up
closed=false
trap - EXIT

prune_releases

url="$("$php" -r 'echo (require $argv[1])["app"]["url"];' "$dir/bootstrap/cache/config.php")"
if ! curl -fsS -o /dev/null --max-time 20 --retry 3 --retry-all-errors "${url%/}/up"; then
    echo "::error::Release $release is active, but ${url%/}/up does not answer. Check the web server and the logs in private/crm/shared/storage/logs."
    exit 1
fi

echo "Release $release is live at $url"
