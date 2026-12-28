#!/usr/bin/env bash
#
# The only thing the deploy key may run on the test server. It is copied to
# /usr/local/bin/crm-deploy, owned by root, and named in authorized_keys:
#
#   restrict,command="/usr/local/bin/crm-deploy <site>" ssh-ed25519 ...
#
# <site> is the folder of the domain in HestiaCP, /home/<user>/web/<domain>.
# What the caller asks for is only read, never run: "check", or the name of a
# release whose files come in as a tar.gz.

set -euo pipefail
umask 022

site="${1:?usage: crm-deploy <site>}"
request="${SSH_ORIGINAL_COMMAND:-}"

if [ "$request" = check ]; then
    [ -d "$site/public_html" ] || {
        echo "::error::There is no $site/public_html on the server."
        exit 1
    }
    exit 0
fi

if [[ ! "$request" =~ ^[0-9]{8}-[0-9]{6}-[0-9a-f]{7}$ ]]; then
    echo "::error::This key can only deploy a release."
    exit 1
fi

target="$site/public_html/.deploy/$request"
mkdir -p "$site/public_html/.deploy"
mkdir "$target"
trap 'rm -rf "${target:?}"' EXIT

tar -xzf - --no-same-owner -C "$target"
bash "$target/.github/scripts/activate-release.sh" "$site" "$request" < /dev/null
