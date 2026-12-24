# ORBIÉ × LICHÉRA — Technical Handover & Mini-PRD (Fase 2 & Fase 3 Non-A–Z)

- **Version:** 1.0 | **Date:** 24 Desember 2026 (WIB)
- **Authority:** Project Owner (`mpnabil95`) — Architecture Direction `PROD-ARCH-01`
- **Repositories:**
  - Backend (Private): `orbie-api` (Laravel 11/12 + FilamentPHP v3+ + PostgreSQL 18 + Cloudflare R2)
  - Frontend (Public): `https://github.com/mpnabil95/orbie-configurator` (Baseline `main`: commit `b9ed8f5`, tag `cr-studio-02`, contract `2.4.0 / 1.4.0`)

---

## 1. Ringkasan Produk & Ruang Lingkup Delegasi

Aplikasi 3D Configurator ORBIÉ × LICHÉRA (Fase 1) telah selesai dan stabil di browser klien (454/454 Vitest PASS, 8/8 bootstrap PASS, audit geometri 0/0/0), dengan penyimpanan lokal 5 slot IndexedDB (`WP-6`) dan pemesanan awal via WhatsApp (`CR-STUDIO-02`).

Dokumen ini mengunci kontrak penuh untuk pekerjaan **Fase 2** dan **Fase 3 (Non-A–Z)** yang dibagi menjadi **3 Gerbang PR berurutan**:

| Gerbang | Repositori | Ruang Lingkup Utama |
| :--- | :--- | :--- |
| **Gate 2A** | `orbie-api` | Setup Laravel + PostgreSQL 18 + Sanctum/Google OAuth + Cloudflare R2 + CRUD Cloud Save (`revision_token`) + `import-local` + Share Link + Server-side `Saved-Design v3` Validator + Pest/PHPUnit Tests. |
| **Gate 2B** | `orbie-configurator` | Integrasi Frontend: `LaravelApiDesignRepository` (dibalik kontrak `DesignRepository`), UI Login/Profil, dialog migrasi eksplisit *Guest-to-Cloud* (anti *silent overwrite*), dan rute `/design/:shareCode` (*read-only* 3D preview + *Salin & Edit di Studio*). |
| **Gate 3** | `orbie-api` + `orbie-configurator` | Katalog Dinamis PostgreSQL 18 (di-seed dari golden fixture `2.4.0 / 1.4.0` — 18 produk, 17 GLB, 74 anchor), Panel Admin **FilamentPHP** (CRUD produk/harga/stok/status PO resin, unggah GLB ke R2 + verifikasi SHA-256, *soft-delete/archived*), endpoint `/api/v1/catalog/active` & `/api/v1/catalog/products/{productId}`, serta *loader* katalog API di frontend. |

### Di Luar Ruang Lingkup (Explicit Non-Goals)
1. **Ekspansi 26 Huruf Resin A–Z (`ASSET-AZ-01`):** Shader 2.5D, Fixed-Box UV, `InstancedMesh`, dan `lichera_cavity_points.json` dikerjakan terpisah oleh Owner & tim 3D. **Kewajiban di Gate 3:** cukup sediakan kolom ekstensi (`variant_paths`, `chain_links`, `metadata` JSONB) di skema katalog agar aset A–Z nanti tinggal diunggah via FilamentPHP tanpa ubah skema.
2. **Fase 4 Komersial:** Keranjang, checkout, pembayaran (Midtrans/Xendit), pengiriman (Biteship/RajaOngkir), dan Tiket Produksi 3D belum dibangun di paket ini.
3. **Fisika 3D (`CR-PHYS-01`):** Tetap ditunda; jangan pasang Rapier3D.

---

## 2. Kontrak Data Kanonik yang Tidak Boleh Berubah

### A. Exact `Saved-Design v3` Envelope (`7 / 3 / 5` Keys)
Referensi mesin: `docs/fixtures/real-assets-v1_starter_v3.json` (`2.4.0 / 1.4.0`, 6 instans starter Gold, Rp 8.180).

```json
{
  "designSchemaVersion": 3,
  "starterId": "bag-charm-real-asset-starter",
  "fixtureVersion": "2.4.0",
  "catalogId": "real-assets-v1",
  "catalogVersion": "1.4.0",
  "instances": [
    {
      "id": "instance-base",
      "productId": "base-04-lobster-clasp",
      "colorId": "gold"
    }
  ],
  "attachments": [
    {
      "parentInstance": "instance-base",
      "parentAnchor": "lower-eye",
      "childInstance": "instance-connector-top",
      "childAnchor": "inner",
      "rotationOffset": [0, 0, 0, 1]
    }
  ]
}
```

**Aturan Validasi Server-Side Wajib (Laravel Service `SavedDesignV3Validator`):**
1. Top-level WAJIB tepat 7 key di atas (tolak key tambahan/kurang). Tolak `designSchemaVersion: 1` atau `2` dengan error code `LEGACY_SCHEMA_NOT_SUPPORTED`.
2. Tiap elemen `instances[]` WAJIB tepat 3 key (`id`, `productId`, `colorId`); ID unik; WAJIB memuat akar `instance-base`.
3. Tiap elemen `attachments[]` WAJIB tepat 5 key (`parentInstance`, `parentAnchor`, `childInstance`, `childAnchor`, `rotationOffset` berupa array 4 angka finite `[x, y, z, w]`).
4. Graf WAJIB berbentuk pohon berakar (*rooted tree*) yang terhubung dari `instance-base` (0 siklus, 0 orphan), maksimal **32 instans**, kedalaman maksimal **12**, maksimal **1 anak per `(parentInstance, parentAnchor)`**.
5. Tiap `productId` & `colorId` valid terhadap katalog aktif; `parentAnchor` & `childAnchor` valid sesuai aturan `RING_TO_RING` / `RING_TO_BAIL`.
6. **Aturan Opsi 1 (`CR-STUDIO-01`):** Untuk setiap instans `connector-01-jump-ring-10mm`, jumlah anak langsung bertipe charm resin LICHÉRA (`charm-lichera-*`) di seluruh port keluarnya (`outer` + `outer-2`) maksimal **1**.

---

## 3. Spesifikasi Database PostgreSQL 18

### A. Skema Fase 2 (Gate 2A)

#### 1. `users`
| Kolom | Tipe PostgreSQL | Keterangan |
| :--- | :--- | :--- |
| `id` | `uuid` PK | Primary key |
| `name` | `varchar(100)` NOT NULL | Nama tampilan |
| `email` | `varchar(255)` UNIQUE NOT NULL | Email utama |
| `password` | `varchar(255)` NULL | Nullable untuk akun murni Google OAuth |
| `google_id` | `varchar(100)` UNIQUE NULL | ID unik Google OAuth |
| `avatar_url` | `varchar(500)` NULL | URL foto profil |
| `phone_wa` | `varchar(25)` NULL | Opsional, dinormalisasi `62...` |
| `role` | `varchar(20)` DEFAULT `'customer'` | Enum aplikasi: `customer`, `admin`, `artisan` |
| `email_verified_at` | `timestamptz` NULL | Standar Laravel |
| `created_at` / `updated_at` | `timestamptz` | Standar Laravel |

#### 2. `saved_designs`
| Kolom | Tipe PostgreSQL | Keterangan |
| :--- | :--- | :--- |
| `id` | `uuid` PK | Primary key |
| `user_id` | `uuid` FK → `users(id)` ON DELETE CASCADE | Pemilik desain |
| `slot_number` | `smallint` NULL | Opsional (1–5) penanda asal slot saat impor lokal |
| `display_name` | `varchar(60)` NOT NULL | Di-trim, maks **60 Unicode code points** (`mb_strlen`) |
| `design_schema_version` | `smallint` NOT NULL DEFAULT `3` | Selalu `3` |
| `catalog_version_snapshot` | `varchar(30)` NOT NULL | Mis. `1.4.0` saat disimpan |
| `payload_v3` | `jsonb` NOT NULL | Exact 7/3/5 `Saved-Design v3` |
| `thumbnail_r2_key` | `varchar(255)` NULL | Prefix `user-thumbnails/{user_id}/{uuid}.png` |
| `revision_token` | `uuid` NOT NULL | Diperbarui setiap `PUT` sukses (optimistic locking) |
| `share_code` | `varchar(32)` NULL | Kode unik berbagi (mis. `orb-9x4k2m`), di-generate saat diaktifkan |
| `is_public_share` | `boolean` NOT NULL DEFAULT `false` | Status aktif tautan berbagi publik |
| `last_saved_at` | `timestamptz` NOT NULL | Timestamp commit server |
| `created_at` / `updated_at` / `deleted_at` | `timestamptz` | Soft delete wajib aktif |

**Indeks Wajib `saved_designs`:**
- `idx_saved_designs_user_updated` ON `(user_id, updated_at DESC)` WHERE `deleted_at IS NULL`
- `uidx_saved_designs_share_code` UNIQUE ON `(share_code)` WHERE `share_code IS NOT NULL`

---

### B. Skema Katalog Dinamis Fase 3 (Gate 3 — Non-A–Z, Siap A–Z)

Rancang skema katalog bersih & relasional (terinspirasi konsep PCKD tanpa perlu menyalin mentah 44 tabel historis) dengan aturan mutlak **anti hard-delete (`PM-R12`)**:

1. **`catalog_releases`**: `id (uuid)`, `catalog_id (varchar, default 'real-assets-v1')`, `catalog_version (varchar, e.g. '1.4.0')`, `starter_id (varchar)`, `fixture_version (varchar, e.g. '2.4.0')`, `starter_payload_v3 (jsonb)`, `placement_policy (jsonb)`, `compatibility_rules (jsonb)`, `is_active (boolean)`, `published_at (timestamptz)`.
2. **`catalog_colors`**: `id (uuid)`, `color_id (varchar UNIQUE — e.g. 'gold', 'putih', 'lichera-dark-galaxy')`, `label_id (varchar)`, `label_en (varchar)`, `hex (varchar(7))`, `material_profile (jsonb — metalness, roughness, clearcoat, dsb.)`, `status ('active'|'archived')`, `deleted_at`.
3. **`catalog_products`**:
   - `id (uuid)`, `product_id (varchar UNIQUE — e.g. 'base-04-lobster-clasp')`
   - `role (varchar — 'base'|'connector'|'chain'|'charm')`, `additional_roles (jsonb NULL — e.g. ["base"] untuk connector-03-split-ring)`
   - `collection (varchar NULL — e.g. 'orbie-core' | 'lichera-artisan')`
   - `name_id (varchar)`, `name_en (varchar)`, `selectable (boolean DEFAULT true)`
   - `unit_price_idr (integer NOT NULL)`, `stock_qty (integer NULL)`, `fulfillment_type ('ready'|'preorder_resin')`, `po_lead_time_days (smallint NULL)`
   - `default_color_id (varchar FK → catalog_colors.color_id)`
   - `allowed_color_ids (jsonb NOT NULL)`
   - `glb_r2_key (varchar NOT NULL)`, `glb_byte_size (bigint NOT NULL)`, `glb_sha256 (char(64) NOT NULL)`
   - `variant_paths (jsonb NULL)` — peta per-`colorId` → `{ glb_r2_key, byte_size, sha256 }` (dipakai 4 sampel resin aktif & ekspansi A–Z)
   - `chain_links (jsonb NULL)` — metadata rantai single-link (`linkCount`, `pitch`, `evenLinkYawDegrees`, `linkOrder`)
   - `anchors (jsonb NOT NULL)` — deklarasi anchor manifest-first lengkap (`id`, `role`, `position`, `rotation`, `optionalGlbNodeName`, `connectorType`)
   - `metadata (jsonb NULL)` — ruang ekstensi siap `ASSET-AZ-01` (mis. `resinVisualType`, `textureR2Key`, `cavityPointsKey`)
   - `status ('active'|'archived') DEFAULT 'active'`, `sort_order (integer DEFAULT 0)`, `created_at`, `updated_at`, `deleted_at`.

**Seeder Wajib Gate 3:** Buat seeder deterministik `CatalogV140Seeder` yang membaca langsung `docs/fixtures/real-assets-v1_manifest.json` dan `real-assets-v1_starter_v3.json` sehingga seluruh **18 produk selectable**, **74 anchor**, **17 GLB**, dan **starter Gold Rp 8.180** langsung terisi akurat tanpa mengetik manual.

---

## 4. Kontrak REST API (`/api/v1/*`)

### Konvensi Umum
- Format: `application/json`, `Accept: application/json`.
- Autentikasi SPA Web: **Laravel Sanctum Cookie-Based SPA Auth (HttpOnly cookie + CSRF `/sanctum/csrf-cookie`)** agar **0 token disimpan di `localStorage`** (menjaga invariant `orbie.locale.v1` di frontend). Mendukung Bearer token opsional untuk pengujian API/tooling.
- Standar Error JSON:
```json
{
  "error": {
    "code": "REVISION_CONFLICT",
    "message": "Desain telah diubah di tab atau perangkat lain.",
    "details": {}
  }
}
```

### A. Endpoint Gate 2A — Auth, Cloud Save, & Share Link

| Method & Path | Auth | Ringkasan Kontrak & Status Code |
| :--- | :---: | :--- |
| `POST /api/v1/auth/google` | Public | Terima `{ "id_token": "..." }` atau OAuth `code` → verifikasi via Google/Socialite → buat/cari `users` → login session Sanctum → `200 { "user": {...} }`. *(Tambahkan juga endpoint dev/email login opsional atau register/login standar jika Owner mengizinkan untuk uji lokal).* |
| `POST /api/v1/auth/logout` | Auth | Revokasi session/token → `204 No Content`. |
| `GET /api/v1/auth/me` | Auth | Kembalikan profil user + jumlah desain cloud → `200 { "user": {...}, "cloudDesignCount": 3 }`. |
| `GET /api/v1/designs` | Auth | Daftar desain milik user (`deleted_at IS NULL`, urut `updated_at DESC`) → `200 { "data": [ { "id", "slotNumber", "displayName", "catalogVersionSnapshot", "payloadV3", "thumbnailUrl", "revisionToken", "shareCode", "isPublicShare", "lastSavedAt" } ] }`. |
| `POST /api/v1/designs` | Auth | Body: `{ "displayName", "payloadV3", "thumbnailBase64?" }` (atau multipart). Validasi penuh v3 + thumbnail PNG/WebP `<= 256 KiB` → unggah R2 → generate `revision_token` baru → `201 { "data": {...} }`. |
| `PUT /api/v1/designs/{id}` | Auth (Owner) | Wajib `revisionToken` di body atau header `If-Match`. Jika tidak cocok → **`409 Conflict`** dengan `{ "error": { "code": "REVISION_CONFLICT", "details": { "latestRevisionToken", "lastSavedAt" } } }`. Jika cocok → validasi v3, perbarui thumbnail bila dikirim, rotasi `revision_token` baru → `200 { "data": {...} }`. |
| `DELETE /api/v1/designs/{id}` | Auth (Owner) | Cek `revisionToken` (opsional/disarankan) → soft delete (`deleted_at`) & nonaktifkan `is_public_share = false` → `204 No Content`. |
| `POST /api/v1/designs/import-local` | Auth | Body: `{ "items": [ { "localSlotId": 1, "displayName", "payloadV3", "thumbnailBase64?", "lastSavedAt?" } ] }` (maks 5 item per batch). Transaksi per item atau atomik dengan laporan status jelas `{ "imported": [...], "rejected": [...] }` agar frontend hanya menandai sukses untuk item yang benar-benar ter-commit. |
| `POST /api/v1/designs/{id}/share` | Auth (Owner) | Generate `share_code` unik (jika belum ada) & set `is_public_share = true` → `200 { "shareCode": "...", "shareUrl": "..." }`. |
| `DELETE /api/v1/designs/{id}/share` | Auth (Owner) | Set `is_public_share = false` (tetap bisa diaktifkan ulang atau rotasi) → `204 No Content`. |
| `GET /api/v1/shared/{shareCode}` | Public | Hanya kembalikan desain yang `is_public_share = true` & `deleted_at IS NULL` (tanpa membocorkan email/telepon pemilik) → `200 { "data": { "shareCode", "displayName", "payloadV3", "thumbnailUrl", "catalogVersionSnapshot", "lastSavedAt" } }` atau `404`. |

### B. Endpoint Gate 3 — Katalog Dinamis

| Method & Path | Auth | Ringkasan Kontrak & Status Code |
| :--- | :---: | :--- |
| `GET /api/v1/catalog/active` | Public | Header `ETag` & `Cache-Control: public, max-age=300`. Mengembalikan struktur JSON yang **100% kompatibel dengan proyeksi katalog frontend** (`identities`, `products[]` berstatus `active`, `colors[]`, `rules`, `placementPolicy`, `starterDesignV3`) dengan URL CDN Cloudflare R2 untuk tiap GLB + `sha256` & `byteSize`. |
| `GET /api/v1/catalog/products/{productId}` | Public | Mengembalikan detail 1 produk **termasuk yang berstatus `archived`** (dengan flag `"status": "archived"`) agar desain cloud lama milik pelanggan tetap dapat merender komponen 3D yang sudah tidak dijual. |

---

## 5. Kontrak Integrasi Frontend (`orbie-configurator` — Gate 2B & Gate 3)

### Jalur Lindung Ketat di `orbie-configurator`
- **JANGAN UBAH:** `src/domain/**`, `src/scene/**`, `public/assets/glb/**`, `tests/bootstrap/**`, `package.json`, `package-lock.json` (kecuali ada persetujuan eksplisit Owner untuk paket baru).
- **Wajib Tetap Hijau:**
  - `orbie.locale.v1` tetap satu-satunya kunci `localStorage` (`src/ui/migrationBoundaries.test.ts` wajib PASS).
  - Semua 454+ tes Vitest & 8/8 tes bootstrap tetap PASS.
  - Seluruh fitur Fase 1 (`WP-6` 5 slot tamu, `CR-STUDIO-01` Layar Penuh/Subtree Delete/Opsi 1, `CR-STUDIO-02` Order WA modal) tetap berfungsi penuh.

### Arsitektur Hybrid Guest-to-Cloud (Gate 2B)
1. **Mode Tamu (Belum Login):** Tetap memakai `IndexedDBDesignRepository` (5 slot lokal tetap, tanpa hambatan login).
2. **Mode Login:** `src/data/` menambahkan `LaravelApiDesignRepository` yang mengimplementasikan antarmuka `DesignRepository` (atau adapter setara) + `src/data/apiClient.ts` membaca `import.meta.env.VITE_API_BASE_URL` dengan `credentials: 'include'` (Sanctum SPA cookie).
3. **Dialog Migrasi Eksplisit Pasca Login:** Jika saat login terdeteksi `>= 1` slot valid di IndexedDB lokal, tampilkan dialog modal: *"Kamu punya N desain tersimpan di browser ini. Pindahkan ke akun Cloud?"* dengan opsi **"Pindahkan ke Cloud"** atau **"Biarkan di Browser"**. Jangan pernah menghapus slot IndexedDB sebelum server mengembalikan konfirmasi sukses.
4. **Rute `/design/:shareCode`:** Memuat desain dari `GET /api/v1/shared/{shareCode}`, menampilkan pratinjau 3D *read-only* (orbit/zoom/fullscreen) + ringkasan BOM + tombol **"Salin & Edit di Studio"** (membuka salinan desain ke sesi aktif Studio tanpa mengubah milik pemilik asli).

### Loader Katalog Dinamis (Gate 3)
- Jika `VITE_API_BASE_URL` aktif dan mode katalog API diaktifkan (`VITE_CATALOG_SOURCE=api`), frontend memuat katalog dari `GET /api/v1/catalog/active` dan memvalidasinya menggunakan validator domain yang sudah ada; jika `VITE_CATALOG_SOURCE` tidak disetel (default dev/offline/test), tetap menggunakan fixture lokal `2.4.0 / 1.4.0` sehingga seluruh tes offline & CI tetap 100% deterministik.
- Jika desain cloud yang dibuka mengandung produk berstatus `archived`, frontend mengambil metadata arsip lewat `GET /api/v1/catalog/products/{productId}`, tetap merender model 3D-nya, dan menampilkan banner info ramah (ID/EN) bahwa komponen tersebut sudah diarsipkan/tidak tersedia untuk pesanan baru.

---

## 6. Panel Admin FilamentPHP (Gate 3 — `orbie-api`)

Akses khusus `users.role === 'admin'` pada `/admin`:
1. **Product Resource:** CRUD produk (`name_id`, `name_en`, `role`, `collection`, `unit_price_idr`, `stock_qty`, `fulfillment_type`, `po_lead_time_days`, `status: active|archived`), *soft-delete only* (tombol force-delete disembunyikan/dinonaktifkan).
2. **GLB & Variant Asset Upload:** Upload `.glb` ke bucket Cloudflare R2 (`assets/v{version}/...`), sistem otomatis menghitung & menyimpan `glb_byte_size` dan `glb_sha256` di server, serta menolak file > 2 MB atau non-glTF binary (`magic !== "glTF"`).
3. **Color & Catalog Release Resource:** Kelola token warna (`catalog_colors`) dan terbitkan rilis katalog aktif (`catalog_releases`) dengan tombol invalidate cache `/api/v1/catalog/active`.

---

## 7. Checklist Kriteria Lulus (Acceptance Criteria per Gerbang)

### Exit Criteria Gate 2A (`orbie-api` PR #1)
- [ ] Migrasi `users` & `saved_designs` berjalan bersih di PostgreSQL 18 (`migrate:fresh`).
- [ ] `SavedDesignV3Validator` lolos unit test: terima starter Gold `2.4.0/1.4.0`; tolak v1/v2, field ekstra, >32 instans, depth >12, siklus, anchor ganda, dan 2 charm resin langsung pada 1 ring `10 mm` (Opsi 1).
- [ ] Uji `PUT /api/v1/designs/{id}` dengan `revisionToken` lama mengembalikan **`409 Conflict`** tanpa menimpa data.
- [ ] Uji upload thumbnail: PNG/WebP `<= 256 KiB` tersimpan di disk R2 (`Storage::fake('r2')`); file > 256 KiB atau non-gambar ditolak `422`.
- [ ] Uji `POST /api/v1/designs/import-local` dan siklus `share` (buat → akses publik `200` tanpa bocor email → cabut → `404`).
- [ ] `php artisan test` & `./vendor/bin/pint --test` exit `0`; 0 secret di git diff.

### Exit Criteria Gate 2B (`orbie-configurator` PR #1)
- [ ] Mode Tamu (belum login) tetap bekerja 100% seperti WP-6 (IndexedDB 5 slot) tanpa memanggil API yang error.
- [ ] Login Google → dialog migrasi lokal muncul jika ada slot lokal → migrasi sukses masuk Cloud Save tanpa *silent overwrite*.
- [ ] Edit & simpan desain cloud di 2 tab memicu penanganan konflik `409` yang ramah (tidak diam-diam menimpa).
- [ ] Tautan `/design/:shareCode` menampilkan pratinjau 3D *read-only* dan tombol **Salin & Edit di Studio** bekerja bersih.
- [ ] 5 gerbang cek frontend lulus exit `0` (`typecheck`, `lint`, `npm test`, `test:bootstrap`, `build`) dan `localStorage` tetap hanya berisi `orbie.locale.v1`.

### Exit Criteria Gate 3 (`orbie-api` PR #2 + `orbie-configurator` PR #2)
- [ ] `CatalogV140Seeder` mengisi tepat 18 produk, 74 anchor, dan starter Gold Rp 8.180 dari golden fixture `2.4.0/1.4.0`.
- [ ] Respons `GET /api/v1/catalog/active` lolos validasi frontend dan memuat URL R2 + SHA-256 valid.
- [ ] Mengubah 1 produk menjadi `archived` di FilamentPHP **tidak merusak** pembukaan & render 3D desain cloud lama yang memakai produk tersebut.
- [ ] Upload GLB di FilamentPHP otomatis menghitung SHA-256 dan menolak file non-GLB / kebesaran.
- [ ] Seluruh test suite backend (`php artisan test`) dan 5 gerbang cek frontend lulus exit `0`.