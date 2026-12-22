# Cloudnest: PHP subscription automation demo

Cloudnest is a fictional cloud-storage SaaS demo with a shared subscription dashboard, Telegram-style assistant, and n8n integration. This is an independent PHP 8.3 / MariaDB implementation of the original Cloudnest demo. It uses no PHP framework and does not connect to the production BASILLS demo, its database, or its n8n configuration. Payments are **simulated**; no card details or real customer data are collected. Anyone who can reach the public demo can modify its shared fictional accounts. **This is not suitable for real customers or production billing.**

## Features

- Three persistent fictional accounts: active, expiring, and expired.
- View subscription status, monthly plan, next billing date and storage usage.
- Renew a simulated 30-day billing cycle and upgrade or downgrade plans; downgrades below current storage usage are rejected.
- An interactive Telegram-style chat simulator backed by real API requests, plus an optional Telegram Bot API webhook.
- Daily reminders at 7, 3, 1 and 0 days before billing, recorded once per billing date and threshold. If an optional bot is configured and the fictional account is linked, delivery is also attempted through Telegram. Failed Telegram sends are reported in the workflow response but **are not retried**; the demo inbox remains available.
- Importable n8n workflows, OpenAPI specification, PDO prepared statements, transactional updates and an isolated Docker Compose setup.

## Quick start

Requirements: Docker Engine with Compose v2 and an available local port. Copy `.env.example` to `.env` and replace every placeholder with an independently generated, strong random value. Do not commit `.env` or reuse production credentials.

```sh
cp .env.example .env
# Edit .env and set DB_PASSWORD, MARIADB_ROOT_PASSWORD and SUBSCRIPTION_AUTOMATION_TOKEN.
docker compose up --build -d
```

Open `http://localhost:8080/subscription-demo/` (or use your configured `APP_PORT`). The app binds to loopback by default; configure a TLS reverse proxy deliberately before exposing it. The app runs idempotent SQL migrations from `migrations/` on startup and seeds the demo accounts **once**. Data persists in the Compose-managed MariaDB volume; restarting the app does not reset data. The demo uses UTC for dates and runs a simulated 30-day renewal; this is not a billing calendar implementation.

The container contains only this application and its MariaDB service; it does not require modifications to any existing n8n instance. The frontend uses the locally bundled, OFL-licensed Manrope font and references the existing BASILLS-hosted Lyrica wordmark font, with a sans-serif fallback when unavailable.

## API

The endpoint structure is compatible with the original demo. Open `http://localhost:8080/subscription-demo/api/docs` for human-readable documentation or `/subscription-demo/api/openapi.json` for the OpenAPI 3 specification. Examples use a fictional account and a simulated payment:

```sh
curl http://localhost:8080/subscription-demo/api/accounts
curl -X POST http://localhost:8080/subscription-demo/api/accounts/ava/chat \
  -H 'Content-Type: application/json' -d '{"action":"change_plan","plan":"pro"}'
curl -X POST http://localhost:8080/subscription-demo/api/accounts/ava/chat \
  -H 'Content-Type: application/json' -d '{"action":"renew"}'
```

`POST /subscription-demo/api/accounts/{id}/chat` accepts actions `status`, `plans`, `renew`, `change_plan` (`plan` is `starter`, `plus` or `pro`), and `message` (maximum 500 characters). Responses contain `reply` and `account`. An unknown account returns 404; invalid actions/plans return 400; invalid JSON or types return 422; a downgrade below usage returns 409. SQLite is not used.

`POST /subscription-demo/api/internal/reminders` requires `X-Automation-Key` matching `SUBSCRIPTION_AUTOMATION_TOKEN`. Comparisons are constant-time and fail closed when a secret is missing. The optional `POST /subscription-demo/api/telegram/webhook` requires both `TELEGRAM_BOT_TOKEN` and a matching `X-Telegram-Bot-Api-Secret-Token`. Do not expose either secret in client-side code, repository files, logs, query strings or workflow JSON. Store n8n secrets in encrypted credentials.

## n8n and optional Telegram

1. Import `workflows/reminders.json` into your own n8n instance. Change the example URL to the HTTPS URL of **this copy**; never point a test workflow at an existing production demo accidentally.
2. Create an n8n HTTP Header credential named `Cloudnest reminder API`: header `X-Automation-Key`, value matching `SUBSCRIPTION_AUTOMATION_TOKEN`. Attach the credential to both nodes and activate. The workflow invokes the API daily at 09:00 UTC; its authenticated manual webhook can be used to test it. Use a unique webhook path when importing more than one copy.
3. Live Telegram is optional and requires a bot token. Import `workflows/telegram.json`, supply a Telegram bot credential, set the API URL to this copy, and set `TELEGRAM_BOT_TOKEN` and `TELEGRAM_WEBHOOK_SECRET` in `.env`. Create an n8n HTTP Header credential named `Cloudnest Telegram webhook secret` with header `X-Telegram-Bot-Api-Secret-Token` and the matching secret; attach credentials, recreate the app container and activate the workflow. Bind a chat to fictional data using `/start ava`, `/start liam` or `/start maya`.

The public chat simulator calls the API directly. It does **not** pretend that a Telegram bot is configured. Demo account linking is intentionally unauthenticated and is not a safe model for real customers. Use real user authentication, authorization, protected private data, delivery retry/outbox, rate limits, and payment integration for a production application.

## Tests

PHPUnit tests modify their database and refuse to run unless `APP_ENV=test` and `DB_NAME` starts with `cloudnest_test`. Use a separate Compose project and database/volume, never your normal demo or production database. From a fresh clone:

```sh
cp .env.example .env.test
# Edit .env.test: set DB_NAME=cloudnest_test and generate all required secrets; set APP_ENV=test.
docker compose -p cloudnest-php-test --env-file .env.test up --build -d
# Install test dependencies only inside the isolated test container.
docker compose -p cloudnest-php-test --env-file .env.test exec app composer install
docker compose -p cloudnest-php-test --env-file .env.test exec app ./vendor/bin/phpunit
# Clean up only this disposable test project and its volume when finished.
docker compose -p cloudnest-php-test --env-file .env.test down -v
```

The Docker configuration requires Composer only for the PHPUnit dev dependencies; the runtime itself has no PHP framework dependencies. Do not use `down -v` against a non-test project: it deletes that project's database volume.

## Architecture

`public/index.php` is the small HTTP front controller and validator; `src/SubscriptionService.php` holds application logic; `src/Config.php` creates a hardened PDO connection with emulated prepares disabled; `src/Telegram.php` is the bounded-time Telegram transport. The API locks rows with `SELECT ... FOR UPDATE` for mutations and reminder generation. Database constraints and a unique reminder key protect idempotency under concurrency. Error responses expose no SQL or credentials. Database migrations and demo seed data live in `migrations/` and are tracked in `schema_migrations`.
