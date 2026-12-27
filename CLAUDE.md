# CLAUDE.md — ORBIÉ × LICHÉRA Backend (`orbie-api`)

## 1. Project Identity & Multi-Repo Architecture
- **Repository:** `orbie-api` (**PRIVATE** — Backend REST API & Admin Panel for ORBIÉ × LICHÉRA 3D DIY Bag Charm Configurator).
- **Companion Frontend Repo:** `https://github.com/mpnabil95/orbie-configurator` (**PUBLIC** — React 19 + R3F + Three.js + Vite + TypeScript; contract: fixture `2.5.0`, catalog `1.5.0`, 41 products including LICHÉRA A–Z).
- **Authoritative Spec:** Always read `docs/HANDOVER_FASE_2_3_SPEC.md` and golden fixtures in `docs/fixtures/` (`real-assets-v1_manifest.json` & `real-assets-v1_starter_v3.json`) before planning or coding. `docs/fixtures/v1.4.0/` holds the superseded catalog and is used only by the upgrade tests.

## 2. Tech Stack & Conventions
- **Runtime:** PHP 8.3/8.4, Laravel 13, Composer.
- **Database:** PostgreSQL 18 (use native `uuid`, `jsonb`, `timestamptz`, partial unique indexes, and soft deletes).
- **Auth:** Laravel Sanctum + Laravel Socialite (Google OAuth).
- **Admin Panel (Phase 3):** FilamentPHP v3+.
- **Object Storage:** Cloudflare R2 via Laravel S3 disk (`league/flysystem-aws-s3-v3`); use `Storage::fake('r2')` in automated tests.
- **Testing & Quality:** PHPUnit 12 feature & unit tests, Laravel Pint (code style), Larastan / PHPStan (if configured).

## 3. Mandatory Execution Workflow (4-Step Discipline)
1. **Plan Mode First (Read-Only):** Before implementing any new Gate (`2A`, `2B`, or `3`) or schema/API change, inspect the codebase and present a concise plan (migrations, models, FormRequests, controllers, routes, tests, and any open questions). Wait for explicit developer/owner confirmation before writing files.
2. **Model Budget Discipline (Claude Pro):** Use **Opus** for planning, database/API contract design, validation logic, and security/diff reviews. Use **Sonnet** for routine CRUD, Filament resources, seeders, factories, and repetitive test cases.
3. **Gate-by-Gate Delivery:** Never merge Phase 2 and Phase 3 into one giant PR. Deliver and verify strictly in order:
   - **Gate 2A:** Backend Auth + Cloud Save + R2 Thumbnails + Share Links (`orbie-api`).
   - **Gate 2B:** Frontend `LaravelApiDesignRepository` + Login/Sync UI + `/design/:shareCode` (`orbie-configurator` PR).
   - **Gate 3:** Dynamic Catalog PostgreSQL + FilamentPHP Admin + `/api/v1/catalog/active` (started without A–Z; the A–Z catalog data was approved and added with catalog `1.5.0`).
4. **No Unapproved Scope Creep:** Do NOT build Phase 4 Checkout/Payment/Shipping/Production Tickets, do NOT build 26-letter A–Z 3D shaders/InstancedMesh (the A–Z catalog data itself is in scope), and do NOT run `git push --force` to `main`.

## 4. Non-Negotiable Technical & Security Guardrails
- **Zero Secrets in Git:** NEVER commit `.env`, R2 keys, Google OAuth secrets, DB passwords, or SQL dumps. Maintain `.env.example` with blank placeholders only.
- **Exact Saved-Design v3 Integrity:** `payload_v3` MUST strictly enforce the exact `7/3/5` key structure (`designSchemaVersion: 3`, `starterId`, `fixtureVersion`, `catalogId`, `catalogVersion`, `instances[{id,productId,colorId}]`, `attachments[{parentInstance,parentAnchor,childInstance,childAnchor,rotationOffset}]`). Never inject UI metadata, pricing, camera state, or extra keys into `payload_v3`.
- **Server-Side Structural & Domain Validation:** Every write (`POST/PUT /api/v1/designs`, `POST /api/v1/designs/import-local`) MUST validate server-side:
  1. Exact 7/3/5 v3 structure (reject legacy v1/v2 with `422` and explicit error code).
  2. Rooted tree starting at `instance-base`, max **32 instances**, max **depth 12**, unique instance IDs, single occupancy per anchor.
  3. Valid `productId`, `colorId`, and anchor/rule compatibility against active catalog definitions.
  4. **Option 1 Rule (`CR-STUDIO-01`):** At most **1 direct LICHÉRA resin charm** (`charm-lichera-*`) attached directly to any single `connector-01-jump-ring-10mm` instance (across `outer` & `outer-2`).
- **Optimistic Locking (`revision_token`):** `PUT /api/v1/designs/{id}` MUST verify `revision_token` (body or `If-Match`). Return `409 Conflict` with latest server metadata if stale — NEVER silently overwrite.
- **Thumbnail Security:** Accept ONLY `image/png` or `image/webp`, strictly `<= 256 KiB` (262,144 bytes), verify magic bytes/MIME server-side, generate UUID v4 R2 keys, never trust client filenames.
- **Anti-Breaking Catalog Rule (`PM-R12`):** In Phase 3, NEVER hard-delete catalog products, variants, or colors. Use `status = 'archived'` / `deleted_at` soft deletes so existing customer cloud designs remain readable and renderable.
- **Protected Paths When Touching `orbie-configurator` (Gate 2B & 3):**
  - Strictly DO NOT modify: `src/domain/**`, `src/scene/**`, `public/assets/glb/**`, `tests/bootstrap/**`, `package.json`, `package-lock.json` (unless explicitly approved by Project Owner).
  - Keep `orbie.locale.v1` as the SOLE `localStorage` key (validated by `migrationBoundaries.test.ts`). Use **Sanctum SPA HttpOnly cookie auth** (or memory-only token) on the web frontend — do NOT store auth tokens in `localStorage`.
  - Every frontend PR MUST pass all 5 gates with exit code `0`:
    `npm run typecheck && npm run lint && npm test && npm run test:bootstrap && npm run build`

## 5. Verification Before Finishing Any Task (`orbie-api`)
Before reporting completion on any Gate in `orbie-api`, run and report actual exit codes & counts for:
```bash
php artisan migrate:fresh --seed --env=testing
php artisan test
./vendor/bin/pint --test
git status --short
```