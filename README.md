# ORBIÉ × LICHÉRA — Backend API & Admin Panel (`orbie-api`)

Private backend repository for ORBIÉ × LICHÉRA (Laravel 13 + FilamentPHP + PostgreSQL 18 + Cloudflare R2).

## Mandatory Reading Before Any Work
1. `CLAUDE.md` — Execution workflow, technical guardrails, and verification gates.
2. `docs/HANDOVER_FASE_2_3_SPEC.md` — Full Phase 2 & Phase 3 (Non-A–Z) specification, PostgreSQL 18 schema, REST API `/api/v1/*` contract, and exit criteria.
3. `docs/fixtures/` — Golden fixtures (fixture `2.5.0`, catalog `1.5.0`, 41 products) from `orbie-configurator`. `v1.4.0/` holds the previous ones, only for the upgrade tests.

## Delivery Gates
- **Gate 2A (`orbie-api`):** Laravel setup, PostgreSQL 18 (`users`, `saved_designs`), Sanctum + Google OAuth, Cloudflare R2 thumbnails, optimistic locking (`revision_token`), `import-local`, share links, and PHPUnit tests.
- **Gate 2B (`orbie-configurator`):** `LaravelApiDesignRepository`, Login UI, explicit Guest-to-Cloud sync dialog, and `/design/:shareCode`.
- **Gate 3 (`orbie-api` + `orbie-configurator`):** Dynamic catalog + FilamentPHP Admin + `CatalogV150Seeder` + soft-delete `archived` + `/api/v1/catalog/active`.

## Local Setup (Windows)
Commands are for PowerShell, run from the repository root.

**1. PHP and Composer.** Use PHP 8.3+ (for example from Laragon) and Composer 2. `php --ini` shows which `php.ini` is loaded; these extensions must be enabled there:

```powershell
php -m | Select-String '^(pdo_pgsql|pgsql|gd|intl|openssl|fileinfo|mbstring)$'   # expect 7 lines
```

**2. PostgreSQL 18.** Install it with the EDB installer and note the port. A second PostgreSQL version on the same machine gets a different port (often 5433, as in `.env.example`), so check which one you are talking to:

```powershell
Get-Service *postgres*
& 'D:\PostgreSQL\18\bin\psql.exe' -U postgres -p 5433 -c 'show server_version'   # adjust folder and port
```

Then create the role and both databases in `psql`:

```sql
CREATE ROLE orbie LOGIN PASSWORD '...';
CREATE DATABASE orbie_api OWNER orbie;
CREATE DATABASE orbie_api_test OWNER orbie;
```

**3. Application.**

```powershell
composer install
Copy-Item .env.example .env     # skip if .env exists; compare it with .env.example instead
php artisan key:generate
# Edit .env: DB_PORT, DB_PASSWORD, and R2_DRIVER=local if you have no R2 keys
php artisan migrate --seed      # loads catalog 1.5.0; outside production also creates test@example.com / password
php artisan storage:link        # only with R2_DRIVER=local
php artisan catalog:upload-assets ../orbie-configurator/public
php artisan user:make-admin you@example.com
php artisan serve
```

Open the frontend on `http://localhost:5173`, not `http://127.0.0.1:5173`; the session cookie is tied to `localhost`.

**4. Tests.** They use their own database and a git-ignored `.env.testing`:

```powershell
Copy-Item .env .env.testing     # then set APP_ENV=testing and DB_DATABASE=orbie_api_test
php artisan config:clear
php artisan migrate:fresh --seed --env=testing
php artisan test
./vendor/bin/pint --test
```

`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` refuse to run unless the database name ends in `_test`.

## Environment Variables
Only the variables this project adds or depends on; the rest are Laravel defaults. Never commit real values. Secrets are marked 🔒.

| Variable | Purpose | Required |
| :--- | :--- | :--- |
| `APP_KEY` 🔒 | Encrypts cookies and sessions; set by `php artisan key:generate` | Yes |
| `APP_ENV` | `local`, `testing` or `production`; dev login exists only in the first two | Yes |
| `APP_DEBUG` | Must be `false` in production | Yes |
| `APP_URL` | Base URL of this API, for example `http://localhost:8000` | Yes |
| `DB_CONNECTION` | Always `pgsql` | Yes |
| `DB_HOST`, `DB_PORT` | PostgreSQL 18 server | Yes |
| `DB_DATABASE` | `orbie_api`, or `orbie_api_test` in `.env.testing` | Yes |
| `DB_USERNAME`, `DB_PASSWORD` 🔒 | Database role | Yes |
| `SESSION_DOMAIN` | Shared parent domain in production, for example `.example.com`; `null` locally | Production |
| `SESSION_SECURE_COOKIE` | `true` wherever the API runs over HTTPS | Production |
| `TRUSTED_PROXIES` | Proxies whose `X-Forwarded-*` headers are believed, comma-separated; needed for correct visitor addresses, rate limits and HTTPS links | Behind a proxy |
| `FRONTEND_URLS` | Origins allowed by CORS, comma-separated; the first builds share links | Yes |
| `SANCTUM_STATEFUL_DOMAINS` | The same origins without the scheme, for example `localhost:5173` | Yes |
| `GOOGLE_CLIENT_ID` | OAuth client whose ID tokens are accepted; must match the frontend's | For Google login |
| `R2_DRIVER` | `s3` for Cloudflare R2, `local` to store files under `storage/` | No, default `s3` |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` 🔒 | R2 API token | When `R2_DRIVER=s3` |
| `R2_CATALOG_BUCKET` | Second, **public** bucket for catalog models; the token above needs write access to it | When `R2_DRIVER=s3` |
| `R2_CATALOG_URL` | Address of that bucket's custom domain, for example `https://cdn.example.com` | For model URLs |
| `CATALOG_SOURCE` | `database`, or `manifest` to validate designs against the fixture file (used by the tests) | No, default `database` |
| `R2_BUCKET`, `R2_ENDPOINT` | Private bucket and `https://<account-id>.r2.cloudflarestorage.com` | When `R2_DRIVER=s3` |

## Email & Account (Auth)

Endpoint akun (daftar, masuk, verifikasi email, profil, kata sandi) didokumentasikan di `docs/API_AUTH.md`.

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

## Catalog and Admin Panel (Gate 3)
**Setting up a server.** `php artisan migrate --seed` loads the catalog and is safe to repeat: it never overwrites changes made by admins. The 3D models are not in this repository, so upload them once with `php artisan catalog:upload-assets <folder>`, where the folder contains `assets/glb` (`public/` of `orbie-configurator`). The bucket needs a CORS rule that allows `GET` from the site's origin. `php artisan user:make-admin <email>` creates or promotes an admin; the panel is at `/admin`.

**Product photos in the admin.** The pictures themselves live in the frontend repository, so copy them into `public/foto-produk/` with `php artisan catalog:sync-photos ../orbie-configurator` (the argument is the root of `orbie-configurator`). Run that command again every time new photos are added to the frontend; it overwrites the same files and never deletes anything. Products without a picture show "Belum ada foto" in `/admin`. The folder can be pointed elsewhere with `CATALOG_PHOTOS_PATH`, which the tests use for a temporary folder.

**Upgrading a server from catalog 1.4.0.** Back up the database, then run `php artisan db:seed --class=CatalogV150Seeder` and upload the models again with `catalog:upload-assets`. The seeder keeps names, prices, stock, status and archived colors, and does not touch saved designs. It changes nothing if the frontend would reject the result. Designs saved with 1.4.0 stay stored, but the 1.5.0 frontend does not open them.

**The frontend has catalog `1.5.0` with fixture `2.5.0` built in** and blocks the whole app if the server's catalog differs structurally. Every admin change is therefore compared with the golden fixture and rolled back if the frontend would reject it.

| Admins can change | Fixed until the frontend supports a new version |
| :--- | :--- |
| Names, prices, material, sizes, stock, collection, pre-order days | IDs, roles, anchors, chains, model paths |
| Color names and looks, except white metal parts | Which colors a product has, and its default color |
| Models behind the existing paths | The list of 41 products; new ones stay drafts |
| Archive and activate, except default colors | Publishing any other version |

- **`GET /catalog/active`** returns `{ manifest, starterDesignV3, assets, products }`. `manifest` has the exact format of the fixture and **includes archived products**; `products[id].status` says which ones to hide. `assets` maps each model path to its URL, SHA-256 and size.
- **`GET /catalog/products/{productId}`** returns `{ product, assets, state }`, also for archived products. Drafts answer `404`.
- **Caching:** 5 minutes on the server, cleared by every admin change, and 5 minutes in browsers. These routes set no cookies. Without an active release they answer `503 CATALOG_UNAVAILABLE`.
- **Prices** apply immediately, also to saved designs, because designs do not store prices.
- **Nothing is ever deleted.** Triggers refuse `DELETE` and `TRUNCATE` on the catalog tables, and replaced models stay in the bucket.
- **`openspout/openspout` is left out** through `replace` in `composer.json`: version 4 has an unfixed vulnerability (GHSA-84qc-g7hh-cwgg). Filament's XLSX export does not work without it.

To check a running server with the frontend's own validator:

```bash
node tests/Fixtures/parity/check-catalog.mjs ../orbie-configurator http://localhost:8000
```

## Keeping the Validator in Step with the Frontend
`SavedDesignV3Validator` must accept exactly what `restoreSavedDesignV3()` accepts. After the frontend rules or the fixtures change, regenerate the corpus and run the tests:

```bash
node tests/Fixtures/parity/generate.mjs ../orbie-configurator
php artisan test --filter=ValidatorParity
```
