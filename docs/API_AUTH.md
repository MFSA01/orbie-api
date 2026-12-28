# ORBIÉ API — Autentikasi email, profil, dan kata sandi

Dokumen ini melengkapi `docs/HANDOVER_FASE_2_3_SPEC.md` untuk endpoint akun yang ditambahkan setelah Gate 2A/3.

Semua alamat di bawah ini berawalan `/api/v1/auth`. Permintaan dari browser harus memakai Sanctum SPA (cookie HttpOnly + CSRF): panggil `GET /sanctum/csrf-cookie` dulu, lalu kirim kredensial beserta `X-XSRF-TOKEN`. Semua respons sukses/gagal memakai envelope `{ "error": { "code", "message", "details" } }`.

## Ringkasan endpoint

| Metode | Alamat | Auth | Body | Sukses |
|---|---|---|---|---|
| `POST` | `/register` | publik | `name`, `email`, `password`, `passwordConfirmation` | `202 { "message": "..." }` |
| `POST` | `/email/resend` | publik | `email` | `202 { "message": "..." }` |
| `POST` | `/email/verify/{id}/{hash}?expires=…&signature=…` | publik | `password` | `200 { "user": {...} }` + sesi |
| `POST` | `/login` | publik | `email`, `password` | `200 { "user": {...} }` |
| `PATCH` | `/profile` | login | `name`, `phoneWa` | `200 { "user": {...} }` |
| `PUT` | `/password` | login | `currentPassword` (bila sudah punya), `password`, `passwordConfirmation` | `204` |

## Aturan penting

- Email selalu disimpan dan dicocokkan dalam huruf kecil.
- Kata sandi baru pelanggan minimal 8 karakter (`Password::min(8)`). Bila pengguna yang masuk berperan admin, kata sandi baru lewat web tetap minimal 12 karakter, sama seperti kata sandi yang ditetapkan di panel admin atau lewat `user:make-admin`.
- `POST /register` tidak membuat sesi. Responsnya sama (202) baik email baru maupun sudah terdaftar.
- Akun yang emailnya sudah terverifikasi tidak diubah sama sekali saat didaftarkan lagi; email "kamu sudah punya akun, silakan masuk" dikirim.
- Akun yang emailnya belum terverifikasi: nama dan password diganti dengan yang terbaru, lalu verifikasi dikirim ulang.
- `POST /login` mengembalikan `EMAIL_NOT_VERIFIED` (403) tanpa sesi bila password benar tetapi email belum terverifikasi.
- `PATCH /profile` hanya mengubah `name` dan `phone_wa`. Field lain yang ikut dikirim (misalnya `email`, `role`, `google_id`) diabaikan.
- `phoneWa`: hanya angka, spasi, `+`, `-`, maksimal 25. String kosong atau `null` mengosongkan nomor.
- `PUT /password`: akun Google tanpa password bisa membuat password tanpa `currentPassword`. Akun berpassword wajib mengirim `currentPassword` yang benar.
- Setelah ganti/buat password: sesi lain di tabel `sessions` dan token Sanctum lain dihapus, `remember_token` diputar, dan email pemberitahuan dikirim. Gagal kirim email tetap mengembalikan `204`.
- `UserResource` menambahkan `phoneWa`, `emailVerified`, `googleLinked`, `hasPassword`. Hash password dan `google_id` tidak pernah keluar.

## Tautan verifikasi

Tautan verifikasi berlaku 60 menit, ditandatangani secara relatif (tanpa host), dan diverifikasi dengan `hasValidRelativeSignature()`.

Email dikirim ke:

```
{frontend_url}/verifikasi-email?id=…&hash=…&expires=…&signature=…
```

Frontend kemudian memanggil:

```
POST /api/v1/auth/email/verify/{id}/{hash}?expires=…&signature=…
Content-Type: application/json

{ "password": "..." }
```

Catatan kontrak penting: pada panggilan API, `id` dan `hash` ada di path, sedangkan query string hanya berisi `expires` lalu `signature` (urutan harus dipertahankan, karena signature dihitung atas path API + query `expires=…`). Jangan menambahkan `id`/`hash` ke query string panggilan API.

Kode `hash` adalah `sha1(email lowercase)`. Password salah mengembalikan `INVALID_CREDENTIALS` (401) dan email tetap belum terverifikasi. Tautan rusak/kedaluwarsa mengembalikan `VERIFICATION_LINK_INVALID` (422).

## Pembatasan (rate limit)

Selain `auth` per IP (10/menit):

- login dan verifikasi: 5/menit per email/id + IP;
- pengiriman email: 3 per 10 menit per alamat email.

Respons 429 memakai kode `RATE_LIMITED` dan header `Retry-After`.

## Email

Bawaan `MAIL_MAILER=log`, sehingga email ditulis ke `storage/logs/laravel.log` alih-alih dikirim. Untuk pengiriman sungguhan, ubah ke SMTP di server saja (jangan commit kredensial). Jika pengiriman gagal, galat dicatat dan respons tetap `202`/`204`.

## Uji manual cepat

1. Jalankan API dan frontend.
2. Daftar lewat `/daftar` atau endpoint register.
3. Buka `storage/logs/laravel.log`, cari URL `http://localhost:5173/verifikasi-email?…`.
4. Buka URL tersebut, masukkan password yang didaftarkan.
5. Setelah terverifikasi, coba ganti profil dan password di `/akun`.