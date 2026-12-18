# PLAN — Sistem Komunikasi Terdistribusi (WhatsApp-like)

**Stack**: PHP 8.x vanilla + PDO pgsql + Supabase (Postgres) + SQLite (backup).  
**Anggota**: 5 orang (3 client+server, 1 cloud DB, 1 backup storage).  
**Deliverable**: Kode jalan + dokumentasi/laporan presentasi.

## Arsitektur Ringkas
- Satu codebase aplikasi, di-deploy identik di perangkat tiap anggota (XAMPP/Laragon/`php -S`).
- Semua instance baca/tulis ke **satu Supabase Postgres** (cloud DB).
- Backup storage = script PHP yang mem-pull data ke file SQLite lokal di desktop pengelola.

---

## TASK A — Fondasi & Konfigurasi
**Branch**: `feat/setup`  
**File**: `config/`, `public/index.php`, `.env.example`, `docker-compose.yml` (optional)

- A1. Struktur direktori + autoload sederhana (`spl_autoload_register`).
- A2. `.env` loader (parse KEY=VALUE) + `.env.example` berisi `DB_*` (Supabase), `APP_*`.
- A3. Koneksi PDO pgsql single instance + mode error exception.
- A4. Router minimal (path -> controller action) via `$_SERVER['REQUEST_URI']`.
- A5. Helper JSON response + error handler.
- **AC**: `php -S localhost:8000 -t public` nyala; `GET /health` → `{"status":"ok","db":true}`.

## TASK B — Skema Database (Cloud DB)
**Branch**: `feat/db-schema`
**File**: `db/schema.sql`, `db/seed.sql`

- B1. Tabel `users` (id, username UNIQUE, email UNIQUE, nama, password_hash, created_at).
- B2. Tabel `conversations` (id, user_a_id, user_b_id, created_at, UNIQUE pasangan).
- B3. Tabel `messages` (id, conversation_id, sender_id, body, created_at default `now()`).
- B4. Tabel `backup_logs` (id, triggered_by, filename, status, size_bytes, created_at).
- B5. `seed.sql`: beberapa user contoh (password `password123`).
- **AC**: `schema.sql` & `seed.sql` berhasil dieksekusi ke Supabase; relasi FK benar.

## TASK C — Autentikasi
**Branch**: `feat/auth`
**File**: `src/Auth.php`, `src/Controllers/AuthController.php`, `routes`

- C1. `POST /api/register` (username, email, nama, password) → validasi + hash.
- C2. `POST /api/login` (identifier, password) → token session di tabel `sessions`.
- C3. Middleware autentikasi (baca `Authorization: Bearer`).
- C4. `POST /api/logout`.
- **AC**: register/login berhasil; password ter-hash (bcrypt); login salah ditolak 401.

## TASK D — Pesan & Percakapan (Privasi)
**Branch**: `feat/messaging`
**File**: `src/Controllers/MessageController.php`, `src/Message.php`

- D1. `GET /api/conversations` — hanya percakapan user aktif (403 selainnya).
- D2. `GET /api/conversations/{id}/messages` — hanya jika user bagian percakapan.
- D3. `POST /api/conversations/{id}/messages` — kirim pesan (sender = user aktif).
- D4. `POST /api/conversations` — buka percakapan 1:1 dengan user lain (dedup pasangan).
- D5. Polling / sinkronisasi pesan baru (endpoint with `after` timestamp).
- **AC**: user A kirim ke B; B baca; C dilarang (403); timestamp pakai `now()` DB.

## TASK E — Backup & Restore Storage
**Branch**: `feat/backup`
**File**: `src/Controllers/BackupController.php`, `src/Backup.php`, `storage/`

- E1. `POST /api/backup` (butuh role `backup_admin`) → dump data ke file SQLite/JSON lokal.
- E2. Simpan metadata ke `backup_logs`.
- E3. `POST /api/restore` (role `backup_admin`) → kembalikan dari file backup.
- E4. `GET /api/backups` — daftar backup (user berizin).
- **AC**: backup menghasilkan file valid di `storage/backups/`; restore mengembalikan data.

## TASK F — UI Web Klien (Sederhana)
**Branch**: `feat/ui`
**File**: `public/` (HTML+CSS+JS vanilla)

- F1. Halaman login/register.
- F2. Halaman daftar percakapan + jendela chat.
- F3. Polling realtime ringan (setInterval fetch).
- F4. Tombol trigger backup (hanya role backup admin).
- **AC**: alur login → kirim pesan → terima → backup tampil benar di 2 browser.

## TASK G — Dokumentasi & Laporan
**Branch**: `docs/laporan`
**File**: `docs/LAPORAN.md`, `README.md`

- G1. README: cara setup, konfigurasi Supabase, deploy per perangkat.
- G2. Laporan: arsitektur, pembagian peran, alur komunikasi, mekanisme backup/restore.
- G3. Diagram arsitektur + skema DB (mermaid/text).
- **AC**: anggota bisa presentasi & reproduksi sistem dari README saja.

---

## Urutan Eksekusi
A → B → C → D → E → F → G

## Command Verifikasi
```
php -l  (lint per file)
php -S localhost:8000 -t public  (run)
```
*(Tanpa test framework; verifikasi = lint + smoke test endpoint via curl.)*