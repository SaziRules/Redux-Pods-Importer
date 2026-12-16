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
destination() { docker compose -f tests/integration/compose.yml -p "$project-destination" "$@"; }
cleanup() {
    destination down --volumes --remove-orphans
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
    python3 scripts/package.py --output-dir "$scratch/build"
    cp "$scratch"/build/redux-pods-importer-*.zip "$scratch/importer.zip"
fi
chmod 755 "$scratch"
chmod 644 "$scratch"/*.zip
start_site() {
    "$1" up -d wordpress
    # Apache becomes available after the entry point has populated wp-config.php.
    tries=0
    until "$1" exec -T wordpress php -r 'exit(is_file("/var/www/html/wp-config.php") && @fsockopen("127.0.0.1", 80) ? 0 : 1);'; do
        tries=$((tries + 1))
        [ "$tries" -lt 60 ] || return 1
        sleep 1
    done
}
start_site compose
for step in core plugins lifecycle admin-menu admin-announcements schemas constraints verify readback review-stream review-checkpoints browser-intake transfer crash queue presets export export-run structured seo-index post-identity typed-recovery remote media stream-queue stream-json-lines stream-json-array receipt-audit retention workbook edit-import reservation scheduled rollback-page rollback-run column-rules skip-recovery draft-recovery queue-continuation preparation-crash package; do
    compose exec -T -u www-data wordpress php "/rpi-tests/$step.php"
done

if [ "${RPI_BROWSER:-0}" = 1 ]; then
    browser_version=1.55.0
    npm install --prefix "$scratch/browser" --ignore-scripts --no-audit --no-fund "playwright-core@$browser_version"
    # Both containers use the same loopback interface. The lab has no published ports.
    container=$(compose ps -q wordpress)
    compose exec -T -u www-data wordpress php /rpi-tests/browser-session.php |
        docker run --rm -i --network "container:$container" \
          -v "$scratch/browser/node_modules:/rpi-modules:ro" -v "$PWD/tests/integration:/rpi-tests:ro" \
          -e NODE_PATH=/rpi-modules "mcr.microsoft.com/playwright:v$browser_version-noble" node /rpi-tests/browser.cjs
fi

# Re-upload the source site's actual package against a separate database with no Pods.
compose exec -T -u www-data wordpress php /rpi-tests/package.php source /tmp/roundtrip.pods.zip
compose cp wordpress:/tmp/roundtrip.pods.zip "$scratch/roundtrip.pods.zip"
chmod 644 "$scratch/roundtrip.pods.zip"
compose exec -T -u www-data wordpress php /rpi-tests/package-cycles.php source /tmp/cycles.pods.zip
compose cp wordpress:/tmp/cycles.pods.zip "$scratch/cycles.pods.zip"
chmod 644 "$scratch/cycles.pods.zip"
compose exec -T -u www-data wordpress php /rpi-tests/package-media.php source /tmp/attachments.pods.zip
compose cp wordpress:/tmp/attachments.pods.zip "$scratch/attachments.pods.zip"
chmod 644 "$scratch/attachments.pods.zip"
compose exec -T -u www-data wordpress php /rpi-tests/native-package.php source /tmp/pod-definitions.json
compose cp wordpress:/tmp/pod-definitions.json "$scratch/pod-definitions.json"
chmod 644 "$scratch/pod-definitions.json"
start_site destination
for step in core plugins lifecycle; do
    destination exec -T -u www-data wordpress php "/rpi-tests/$step.php"
done
destination exec -T -u www-data wordpress php /rpi-tests/package.php destination /rpi-packages/roundtrip.pods.zip
destination exec -T -u www-data wordpress php /rpi-tests/package-cycles.php destination /rpi-packages/cycles.pods.zip
destination exec -T -u www-data wordpress php /rpi-tests/package-cycle-stream.php /rpi-packages/cycles.pods.zip
destination exec -T -u www-data wordpress php /rpi-tests/package-media.php destination /rpi-packages/attachments.pods.zip
destination exec -T -u www-data wordpress php /rpi-tests/native-package.php destination /rpi-packages/pod-definitions.json
