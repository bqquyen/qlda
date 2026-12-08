# Disposable Phase 6 demo

From the repository root, run the following in the backend directory. The demo seeder checks the environment and SQLite path and requires a freshly migrated database without users.

```sh
cd backend
demo_dir=$(mktemp -d /tmp/qlda-phase6-demo.XXXXXX)
touch "$demo_dir/demo.sqlite"
export APP_ENV=local DB_CONNECTION=sqlite DB_DATABASE="$demo_dir/demo.sqlite" DB_URL=
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve --host=localhost --port=8000
```

Start the existing frontend with `npm run dev` in `frontend` and open the configured frontend origin. Use a fresh browser profile. The demo accounts below all use the password `password` and apply only to this dataset.

| Account | Role | What to show |
| --- | --- | --- |
| `admin@achoen.com` | Administrator | Cross-store overview, personnel, and a paid and locked historical payroll period |
| `manager@achoen.com` | Cầu Giấy manager | Store attendance and operational reports, plus the leave decision queue |
| `employee@achoen.com` | Employee | Personal schedule, attendance entry, leave request, and own paid payslip |
| `peer@achoen.com` | Employee | Recipient response to the pending shift exchange |

The payroll period uses the previous calendar month in Vietnam business time. An overnight shift is checked in and out through the attendance service, and the payroll controllers create, confirm, and record payment for the resulting payroll. Current attendance actions depend on the displayed shift and the real application clock. The pending leave and exchange requests use future dates and can be exercised through the application.

## Chromium workflow check

Build the frontend against `http://localhost:8000` with `npm run build -- --webpack`. With Playwright and Chromium available, run `bash frontend/tests/run-phase6-workflows.sh` from the repository root. Set `PLAYWRIGHT_MODULE` and `PLAYWRIGHT_BROWSERS_PATH` if they are installed outside the project. The check needs both port 8000 and port 3193 free. It creates its own disposable SQLite databases and stops the processes it started.
