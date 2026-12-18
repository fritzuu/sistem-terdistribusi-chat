# Sistem Komunikasi Terdistribusi (Adaptasi Arsitektur WhatsApp)

Sistem chat Client–Server terdistribusi untuk tugas **Sistem Terdistribusi**.
Setiap anggota menjalankan **application server** sendiri di perangkatnya, semua
server terhubung ke **satu Cloud Database (Supabase/Postgres)**, dan satu
perangkat bertindak sebagai **Backup Storage**. Komunikasi memakai **HTTP**.

## Arsitektur

```
 Client A ──HTTP──► App Server A ┐
 Client B ──HTTP──► App Server B ├──►  Cloud Database (Supabase Postgres)
 Client C ──HTTP──► App Server C ┘           ▲
                                            │ HTTP (backup/restore)
                                   Backup Storage (Desktop/PC)
```

- **Satu codebase** (folder ini) dijalankan identik di perangkat tiap anggota.
- **Cloud DB** = Supabase Postgres, sumber data bersama + acuan waktu (`now()`).
- **Backup Storage** = script PHP yang menarik snapshot ke file JSON lokal.

## Komponen

| Komponen | Peran |
|----------|-------|
| Client / User | Browser yang mengakses aplikasi (per perangkat) |
| Application Server | PHP server per user (`php -S` / XAMPP / Laragon) |
| Cloud Database | Supabase Postgres, pusat data + waktu sistem |
| Backup Storage | Desktop pengelola, menyimpan salinan data (bukan Google Drive) |

## Pembagian Peran (5 Orang)

| Peran | Anggota |
|-------|---------|
| Client/User + Application Server | 3 orang (jalankan aplikasi + server sendiri) |
| Pengelola Cloud Database | 1 orang (setup Supabase, skema, kredensial) |
| Pengelola Backup Storage | 1 orang (jalankan & kelola backup/restore) |

## Prasyarat

- PHP **8.1+** dengan ekstensi `pdo_pgsql`.
- Akun Supabase (atau Postgres cloud lainnya).
- (Opsional) XAMPP/Laragon. Atau cukup PHP CLI bawaan.

## Setup

### 1. Siapkan Cloud Database (Supabase)
1. Buat project di https://supabase.com.
2. Buka **SQL Editor** → tempel isi `db/schema.sql` → Run.
3. (Opsional) Jalankan `db/seed.sql` untuk 4 user demo (password: `password123`).
4. Ambil kredensial di **Project Settings → Database**: host, port, db, user, password.

### 2. Konfigurasi aplikasi
```bash
cp .env.example .env
```
Isi `.env` dengan kredensial Supabase:
```env
DB_HOST=db.xxxx.supabase.co
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres
DB_PASS=password_kamu
DB_SSL=require
```

### 3. Jalankan server (di perangkat masing-masing)
```bash
php -S 0.0.0.0:8000 -t public
```
Buka `http://localhost:8000`. Setiap anggota menjalankan perintah ini di
perangkatnya sendiri, semua menunjuk ke `.env` yang sama (DB cloud yang sama).

> Dengan XAMPP/Laragon: arahkan document root ke folder `public/`.

## Akun Demo (jika seed dijalankan)

| Username | Email | Password | Role |
|----------|-------|----------|------|
| alice | alice@example.com | password123 | user |
| bob | bob@example.com | password123 | user |
| carol | carol@example.com | password123 | user |
| admin | admin@example.com | password123 | backup_admin |

## Endpoint API (HTTP/JSON)

| Method | Path | Keterangan |
|--------|------|------------|
| GET | `/health` | Cek server + koneksi DB |
| POST | `/api/register` | Registrasi user |
| POST | `/api/login` | Login (username/email + password) |
| POST | `/api/logout` | Logout |
| GET | `/api/me` | Profil user aktif |
| GET | `/api/users` | Daftar user lain |
| GET | `/api/conversations` | Daftar percakapan milik user |
| POST | `/api/conversations` | Buka percakapan 1:1 |
| GET | `/api/conversations/{id}/messages` | Baca pesan (hanya 2 pihak) |
| POST | `/api/conversations/{id}/messages` | Kirim pesan |
| GET | `/api/conversations/{id}/sync?after=` | Polling pesan baru |
| GET | `/api/backups` | Daftar file backup (admin) |
| POST | `/api/backup` | Buat backup (admin) |
| POST | `/api/restore` | Restore dari backup (admin) |
| GET | `/api/time` | Waktu acuan cloud DB (ms + ISO UTC) |
| POST | `/api/ntp` | Sinkronisasi NTP 4-timestamp (offset + delay) |

Autentikasi: header `Authorization: Bearer <token>`.

## Sinkronisasi Waktu
Cloud Database (`now()` `) menjadi acuan waktu tunggal untuk timestamp pesan.

**Berkeley Clock Synchronization** (algoritma kelompok, Tugas 2) — master/slave via TCP:
```bash
php bin/berkeley-master.php 5000                     # koordinator (maks 4 slave)
php bin/berkeley-slave.php <IP_MASTER> 5000 1500      # slave (arg ke-3 = skew simulasi ms)
```
Master meminta waktu logis slave, menghitung offset `t_slave - (t1+t3)/2`,
rata-rata offset (master=0), lalu mengirim koreksi. Implementasi: `src/BerkeleySync.php`.

Pelengkap, sinkronisasi ke acuan cloud (Cristian/NTP):
```bash
php bin/sync-clock.php                        # langsung ke cloud DB
php bin/sync-clock.php --via-url http://127.0.0.1:8000  # lewat HTTP /api/time
```
Implementasi: `src/ClockSync.php` (Cristian + NTP) dan `bin/sync-clock.php`.


## Privasi Data
- Setiap endpoint memverifikasi bahwa user hanya mengakses datanya sendiri.
- Akses percakapan oleh bukan pihak terkait → **403 Forbidden**.
- Password disimpan ter-hash **bcrypt**.

## Mekanisme Backup & Restore
- Pengelola (role `backup_admin`) memicu backup dari UI/endpoint.
- Snapshot data cloud (users, conversations, messages) ditulis ke
  `storage/backups/backup_*.json` di perangkat pengelola.
- Restore memuat ulang snapshot ke cloud DB (dipakai saat DB bermasalah).
- Aktivitas dicatat di tabel `backup_logs`.

## Struktur Proyek
```
├── public/index.php         # Entry point + routing
├── bin/sync-clock.php       # Sinkronisasi ke acuan cloud (Cristian/NTP)
├── bin/berkeley-master.php  # Master Berkeley (koordinator)
├── bin/berkeley-slave.php   # Slave Berkeley
├── views/app.html           # UI klien (SPA vanilla)
├── src/
│   ├── Env.php              # Loader .env
│   ├── Database.php         # Koneksi PDO Postgres
│   ├── Router.php           # Router minimal
│   ├── Response.php         # Helper JSON
│   ├── Auth.php             # Register/login/token
│   ├── BerkeleySync.php     # Algoritma Berkeley (rumus inti)
│   ├── ClockSync.php        # Sinkronisasi jam (Cristian + NTP)
│   ├── TimeIso.php          # Normalisasi timestamp ISO 8601
│   ├── Validator.php        # Validasi input
│   └── Controllers/         # Auth, Message, Backup
├── db/schema.sql            # Skema tabel
├── db/seed.sql              # Data demo
├── storage/backups/         # Tujuan file backup
└── docs/                    # PRD, PLAN, LAPORAN
```

## Catatan Presentasi
Detail laporan (arsitektur, alur, pembagian tugas, demo step) ada di
[`docs/LAPORAN.md`](docs/LAPORAN.md).