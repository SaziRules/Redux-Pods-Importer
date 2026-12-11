#!/bin/sh
# Site Shell entry point for the transaction-scoped native write check.
set -eu
plugin_path=$(cd "$(dirname "$0")/../.." && pwd -P)
site_path=${RPI_WP_ROOT:-}
if [ -z "$site_path" ]; then
    for candidate in "$HOME"/"Local Sites"/*/app/public; do
        checkout="$candidate/wp-content/plugins/redux-pods-importer"
        [ -d "$checkout" ] || continue
        [ "$(cd "$checkout" && pwd -P)" = "$plugin_path" ] || continue
        if [ -n "$site_path" ]; then
            echo 'Multiple sites use this checkout. Set RPI_WP_ROOT to the intended local public directory.' >&2
            exit 1
        fi
        site_path=$candidate
    done
fi
[ -f "$site_path/wp-load.php" ] || { echo 'Set RPI_WP_ROOT to the local public directory.' >&2; exit 1; }
{ [ "$#" = 1 ] || [ "$#" = 3 ]; } || { echo 'Supply one local Pod or three dependency-ordered Pod machine names.' >&2; exit 1; }
admin_id=$(wp --path="$site_path" user list --role=administrator --number=1 --field=ID)
case "$admin_id" in ''|*[!0-9]*) echo 'Could not select a local administrator.' >&2; exit 1 ;; esac
wp --path="$site_path" --user="$admin_id" eval-file "$plugin_path/tests/integration/local-roundtrip.php" "$@"
