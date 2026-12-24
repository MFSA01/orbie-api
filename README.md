# ORBIÉ × LICHÉRA — Backend API & Admin Panel (`orbie-api`)

Private backend repository for ORBIÉ × LICHÉRA (Laravel 11/12 + FilamentPHP + PostgreSQL 18 + Cloudflare R2).

## Mandatory Reading Before Any Work
1. `CLAUDE.md` — Execution workflow, technical guardrails, and verification gates.
2. `docs/HANDOVER_FASE_2_3_SPEC.md` — Full Phase 2 & Phase 3 (Non-A–Z) specification, PostgreSQL 18 schema, REST API `/api/v1/*` contract, and exit criteria.
3. `docs/fixtures/` — Golden fixtures (`2.4.0 / 1.4.0`) from `orbie-configurator` (`b9ed8f5`, tag `cr-studio-02`).

## Delivery Gates
- **Gate 2A (`orbie-api`):** Laravel setup, PostgreSQL 18 (`users`, `saved_designs`), Sanctum + Google OAuth, Cloudflare R2 thumbnails, optimistic locking (`revision_token`), `import-local`, share links, and Pest/PHPUnit tests.
- **Gate 2B (`orbie-configurator`):** `LaravelApiDesignRepository`, Login UI, explicit Guest-to-Cloud sync dialog, and `/design/:shareCode`.
- **Gate 3 (`orbie-api` + `orbie-configurator`):** Dynamic catalog + FilamentPHP Admin + `CatalogV140Seeder` + soft-delete `archived` + `/api/v1/catalog/active`.
