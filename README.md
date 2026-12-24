# ORBIÉ × LICHÉRA — Backend API & Admin Panel (`orbie-api`)

Private backend repository for ORBIÉ × LICHÉRA (Laravel 13 + FilamentPHP + PostgreSQL 18 + Cloudflare R2).

## Mandatory Reading Before Any Work
1. `CLAUDE.md` — Execution workflow, technical guardrails, and verification gates.
2. `docs/HANDOVER_FASE_2_3_SPEC.md` — Full Phase 2 & Phase 3 (Non-A–Z) specification, PostgreSQL 18 schema, REST API `/api/v1/*` contract, and exit criteria.
3. `docs/fixtures/` — Golden fixtures (`2.4.0 / 1.4.0`) from `orbie-configurator` (`b9ed8f5`, tag `cr-studio-02`).

## Delivery Gates
- **Gate 2A (`orbie-api`):** Laravel setup, PostgreSQL 18 (`users`, `saved_designs`), Sanctum + Google OAuth, Cloudflare R2 thumbnails, optimistic locking (`revision_token`), `import-local`, share links, and PHPUnit tests.
- **Gate 2B (`orbie-configurator`):** `LaravelApiDesignRepository`, Login UI, explicit Guest-to-Cloud sync dialog, and `/design/:shareCode`.
- **Gate 3 (`orbie-api` + `orbie-configurator`):** Dynamic catalog + FilamentPHP Admin + `CatalogV140Seeder` + soft-delete `archived` + `/api/v1/catalog/active`.

## Local Setup
Requires PHP 8.3+ with `pdo_pgsql` and `gd`, Composer, and PostgreSQL 18.

```sql
CREATE ROLE orbie LOGIN PASSWORD '...';
CREATE DATABASE orbie_api OWNER orbie;
CREATE DATABASE orbie_api_test OWNER orbie;
```

```bash
composer install
cp .env.example .env            # set DB_PASSWORD; R2_DRIVER=local works without R2 keys
php artisan key:generate
php artisan migrate --seed      # creates test@example.com / password
php artisan serve               # open the frontend on http://localhost:5173, not 127.0.0.1
```

Tests need a git-ignored `.env.testing`: copy `.env`, then set `APP_ENV=testing` and `DB_DATABASE=orbie_api_test`.

```bash
php artisan migrate:fresh --seed --env=testing
php artisan test
./vendor/bin/pint --test
```

`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` refuse to run unless the database name ends in `_test`.

## API Notes (Gate 2A)
Decisions that refine or differ from the handover spec:

- **Login:** send `{ "id_token" }` to `POST /auth/google`; the OAuth `code` flow is not supported. `POST /auth/dev-login` (email and password) exists only in `local` and `testing`.
- **Session:** call `GET /sanctum/csrf-cookie` first, then send credentials and `X-XSRF-TOKEN`. In production the frontend and the API must share a parent domain, or browsers may drop the cookie.
- **Bodies are JSON only.** Limits: 512 KiB per save, 2.5 MiB per import.
- **`PUT /designs/{id}`:** no revision token gives `428 REVISION_REQUIRED`; a stale one gives `409`. Leave out `thumbnailBase64` to keep the image, send `null` to remove it.
- **`import-local`:** each item needs `localRevisionToken`, the slot's `revisionToken` in IndexedDB. Resending an item returns the same design with `alreadyImported: true`. Response entries are `{ index, localSlotId, alreadyImported, design }` and `{ index, localSlotId, error }`.
- **Thumbnails** live in a private bucket under `user-thumbnails/{uuid}.{png|webp}`, without the user id, because signed URLs also appear on public pages. URLs expire after 60 minutes (owner) or 10 minutes (public).
- **Other people's designs** answer `404`, not `403`.
- **Errors** are `{ "error": { code, message, details } }`. All codes are in `app/Enums/ErrorCode.php`.

## Keeping the Validator in Step with the Frontend
`SavedDesignV3Validator` must accept exactly what `restoreSavedDesignV3()` accepts. After the frontend rules or the fixtures change, regenerate the corpus and run the tests:

```bash
node tests/Fixtures/parity/generate.mjs ../orbie-configurator
php artisan test --filter=ValidatorParity
```
