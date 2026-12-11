#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
docker compose version >/dev/null || { echo "Docker Compose v2 is required." >&2; exit 1; }
scratch=$(mktemp -d "${TMPDIR:-/tmp}/rpi-suite.XXXXXXXX")
# A fresh project owns its containers and anonymous volumes on each run.
project=rpi-lab-$(python3 -c 'import uuid; print(uuid.uuid4().hex[:12])')
RPI_TEST_PASSWORD=$(python3 -c 'import secrets; print(secrets.token_hex(24))')
RPI_TEST_PACKAGES="$scratch"
export RPI_TEST_PASSWORD RPI_TEST_PACKAGES
compose() { docker compose -f tests/integration/compose.yml -p "$project" "$@"; }
cleanup() {
    compose down --volumes --remove-orphans
    rm -rf -- "$scratch"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

for package in pods.3.3.9.2 wordpress-seo.25.8; do
    if [ -n "${RPI_VENDOR_ZIPS:-}" ]; then
        cp "$RPI_VENDOR_ZIPS/$package.zip" "$scratch/$package.zip"
    else
        curl -fLsS --retry 2 --connect-timeout 10 --max-time 120 \
            "https://downloads.wordpress.org/plugin/$package.zip" -o "$scratch/$package.zip"
    fi
done
if [ -n "${RPI_PLUGIN_ZIP:-}" ]; then
    cp "$RPI_PLUGIN_ZIP" "$scratch/importer.zip"
else
    python3 - "$scratch/importer.zip" <<'PY'
from pathlib import Path
from sys import argv
from zipfile import ZipFile, ZIP_DEFLATED
with ZipFile(argv[1], 'w', ZIP_DEFLATED) as bundle:
    for root in ['redux-pods-importer.php', 'includes', 'assets', 'readme.txt']:
        path = Path(root)
        files = sorted(path.rglob('*')) if path.is_dir() else [path]
        for f in files:
            if f.is_file():
                bundle.write(f, 'redux-pods-importer/' + f.as_posix())
PY
fi
chmod 755 "$scratch"
chmod 644 "$scratch"/*.zip
compose up -d wordpress
# Apache becomes available after the image entry point has populated wp-config.php.
tries=0
until compose exec -T wordpress php -r 'exit(is_file("/var/www/html/wp-config.php") && @fsockopen("127.0.0.1", 80) ? 0 : 1);'; do
    tries=$((tries + 1))
    [ "$tries" -lt 60 ] || exit 1
    sleep 1
done
for step in core plugins lifecycle schemas constraints verify readback; do
    compose exec -T -u www-data wordpress php "/rpi-tests/$step.php"
done
