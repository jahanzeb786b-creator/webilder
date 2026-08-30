#!/usr/bin/env bash
# Development launcher: chromedriver + queue workers + PHP web server.
set -euo pipefail

cd "$(dirname "$0")/.."

WORKERS="${WORKERS:-4}"
PORT="${PORT:-8080}"
CHROMEDRIVER_PORT="${CHROMEDRIVER_PORT:-9515}"

pids=()
cleanup() {
    for pid in "${pids[@]:-}"; do
        kill "$pid" 2>/dev/null || true
    done
}
trap cleanup EXIT INT TERM

php bin/migrate.php

if ! curl -sf "http://127.0.0.1:${CHROMEDRIVER_PORT}/status" >/dev/null 2>&1; then
    echo "starting chromedriver on ${CHROMEDRIVER_PORT}"
    chromedriver --port="${CHROMEDRIVER_PORT}" --allowed-ips=127.0.0.1 >storage/chromedriver.log 2>&1 &
    pids+=($!)
    sleep 1
fi

for slot in $(seq 1 "${WORKERS}"); do
    php bin/worker.php "${slot}" &
    pids+=($!)
done

echo "dashboard: http://localhost:${PORT}"
# PHP_CLI_SERVER_WORKERS lets the built-in server handle the SSE stream
# concurrently with normal API requests.
PHP_CLI_SERVER_WORKERS=8 php -S "0.0.0.0:${PORT}" -t public public/router.php
