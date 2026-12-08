#!/usr/bin/env bash
set -euo pipefail

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
demo_dir=$(mktemp -d /tmp/qlda-phase6-demo.XXXXXX)
fixture=$(mktemp -d /tmp/qlda-phase6-smoke.XXXXXX)
export APP_ENV=testing DB_CONNECTION=sqlite DB_URL= CACHE_STORE=array SESSION_DRIVER=database
export FRONTEND_URL=http://localhost:3193 SANCTUM_STATEFUL_DOMAINS=localhost:3193 SESSION_DOMAIN=localhost
export SESSION_COOKIE=qlda_phase6_workflows SESSION_LIFETIME=1440
export ATTENDANCE_BROWSER_FRONTEND=$FRONTEND_URL ATTENDANCE_BROWSER_API=http://localhost:8000
export ATTENDANCE_BROWSER_FIXTURE_DIR=$fixture
export PHASE6_DATE=$(TZ=Asia/Ho_Chi_Minh date +%F)
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"

cd "$root/backend"
export DB_DATABASE="$demo_dir/demo.sqlite"
touch "$DB_DATABASE"
php artisan migrate --force
php artisan db:seed --class=DemoSeeder --force
cp "$DB_DATABASE" "$fixture/browser.sqlite"
export DB_DATABASE="$fixture/browser.sqlite"
printf '%sT08:00:00+07:00\n' "$PHASE6_DATE" > "$fixture/browser-time"

php -S localhost:8000 -t public tests/Fixtures/AttendanceBrowser/router.php > "$fixture/backend.log" 2>&1 &
backend_pid=$!
trap 'kill "$backend_pid" "${frontend_pid:-}" 2>/dev/null || true' EXIT

cd "$root/frontend"
node ./node_modules/next/dist/bin/next start --hostname localhost --port 3193 > "$fixture/frontend.log" 2>&1 &
frontend_pid=$!
for attempt in {1..40}; do
  if ! kill -0 "$backend_pid" "$frontend_pid" 2>/dev/null; then
    cat "$fixture/backend.log" "$fixture/frontend.log"
    exit 1
  fi
  if curl -fs http://localhost:3193/login -o /dev/null && curl -fs http://localhost:8000/up -o /dev/null; then
    node tests/phase6-workflows.mjs
    exit
  fi
  sleep 0.5
done

cat "$fixture/backend.log" "$fixture/frontend.log"
exit 1
