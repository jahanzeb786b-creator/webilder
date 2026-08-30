# Virtual Device QA Console

An admin-controlled web platform for cross-device browser testing. It runs a fleet of
isolated virtual browser sessions, each with its own cookies, cache, localStorage,
user-agent, viewport, locale and timezone, and lets an administrator open a chosen URL
across the whole fleet at once to check rendering, load behaviour and errors.

PHP 8.1 backend, vanilla-JS dashboard, Chrome sessions driven through ChromeDriver
(W3C WebDriver). No build step.

## Scope and acceptable use

The launch target is restricted to a **domain allowlist** (`ALLOWED_DOMAINS`). Only add
domains you own or are contractually authorised to test. The platform is intentionally
unsuitable for pointing a large fleet at a third-party service: there is no proxy
rotation, no IP spoofing, no fingerprint randomisation, no interaction automation
(likes/follows/comments), and the fleet size is capped (`MAX_DEVICES`, hard ceiling 50).
Each device performs a single ordinary page load per launch, subject to a per-device
cooldown.

## Architecture

```
browser (dashboard)
   │  REST  ── /api/*            JWT bearer, admin | viewer roles
   │  SSE   ── /api/stream       1 Hz state frames, EventSource auto-reconnect
   ▼
PHP front controller (public/index.php)
   │  enqueue                     commands table (SQLite, WAL)
   ▼
worker pool (bin/worker.php × N)
   │  claim (BEGIN IMMEDIATE)     start / stop / restart / navigate / screenshot
   ▼
ChromeDriver ──► Chrome, one --user-data-dir per device
```

HTTP requests never block on a browser: they write a command row and return. Workers
claim commands atomically, so a fleet-wide launch fans out across the pool. A reconcile
pass every 10 s marks sessions that died out of band, so the dashboard never shows a
phantom device.

## Requirements

- PHP 8.1+ with `pdo_sqlite`, `curl`, `mbstring`
- Composer
- Google Chrome and a matching ChromeDriver on `PATH`

## Setup

```bash
composer install
cp .env.example .env
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # paste into JWT_SECRET
# set ALLOWED_DOMAINS to hosts you control, and change the seeded passwords
./bin/serve.sh                                       # http://localhost:8080
```

`bin/serve.sh` runs migrations, starts ChromeDriver if it is not already listening,
spawns `WORKERS` (default 4) queue workers and serves the dashboard.
`PHP_CLI_SERVER_WORKERS` is set so the built-in server can hold the SSE stream open
while still answering API calls.

Seeded accounts come from `.env` (`admin` / `admin12345`, `viewer` / `viewer12345` by
default). **Change them before exposing the console.**

## Roles

| Capability                                   | admin | viewer |
| -------------------------------------------- | :---: | :----: |
| View fleet, stats, logs, screenshots          |   ✓   |   ✓    |
| Create / remove devices                       |   ✓   |        |
| Start / stop / restart devices or whole fleet |   ✓   |        |
| Set target URL and launch                     |   ✓   |        |

## API

| Method | Path                                  | Role   | Purpose                                  |
| ------ | ------------------------------------- | ------ | ---------------------------------------- |
| POST   | `/api/auth/login`                     | –      | Exchange credentials for a JWT           |
| GET    | `/api/auth/me`                        | any    | Current user                             |
| GET    | `/api/state`                          | any    | Devices, stats, logs, allowlist, profiles |
| GET    | `/api/stream`                         | any    | SSE state frames (`?token=` for EventSource) |
| GET    | `/api/devices`                        | any    | Device list                              |
| POST   | `/api/devices`                        | admin  | Create `count` devices from a profile    |
| DELETE | `/api/devices/{id}`                   | admin  | Quit session, purge profile dir, remove  |
| POST   | `/api/devices/{id}/{start\|stop\|restart}` | admin | Queue a device command             |
| POST   | `/api/fleet/{start\|stop\|restart}`   | admin  | Queue the command for every device       |
| POST   | `/api/devices/{id}/screenshot/request`| admin  | Queue a screenshot capture               |
| GET    | `/api/devices/{id}/screenshot`        | any    | Last captured PNG                        |
| POST   | `/api/target`                         | admin  | Validate and store the target URL        |
| POST   | `/api/launch`                         | admin  | Dispatch the target to the whole fleet   |

Non-allowlisted hosts are rejected with `422` and an explanatory message, both when
setting the target and at navigation time in the worker.

## Device profiles

Published characteristics of real hardware, used to reproduce how a page renders:
desktop 1920×1080 and 1366×768, iPad Air, Pixel 7, iPhone 14, Galaxy S21. Mobile
profiles apply Chrome device emulation (metrics, pixel ratio, touch). Locale and
timezone are per device; timezone uses CDP `Emulation.setTimezoneOverride` and degrades
gracefully when unavailable.

## Configuration

See `.env.example`. Notable values:

| Variable                | Default                | Notes                                        |
| ----------------------- | ---------------------- | -------------------------------------------- |
| `ALLOWED_DOMAINS`       | `localhost,127.0.0.1,example.com` | Comma-separated; subdomains included |
| `MAX_DEVICES`           | `25`                   | Hard ceiling of 50 applied in code           |
| `HEADLESS`              | `true`                 | Set `false` to watch sessions on a display   |
| `LAUNCH_COOLDOWN_MS`    | `2000`                 | Minimum spacing between a device's loads     |
| `NAVIGATION_TIMEOUT_MS` | `30000`                | Page-load timeout per device                 |
| `CHROMEDRIVER_URL`      | `http://127.0.0.1:9515`| Point at a remote grid if you run one        |

## Production notes

Serve `public/` with nginx + php-fpm rather than the built-in server, keep
`storage/` off the web root, terminate TLS, and run the workers under a process
supervisor (systemd, supervisord). Size the worker count to available CPU and RAM —
each running device is a full Chrome instance.

## Development

```bash
composer analyse   # phpstan level 6
composer lint      # php-cs-fixer, dry run
composer format    # php-cs-fixer, apply
```
