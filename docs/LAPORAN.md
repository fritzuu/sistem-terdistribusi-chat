# LAPORAN — Sistem Komunikasi Terdistribusi
## Adaptasi Arsitektur WhatsApp dengan Client–Server, Cloud Database, dan Backup Storage

---

## 1. Pendahuluan

### 1.1 Latar Belakang
WhatsApp merupakan aplikasi komunikasi yang menerapkan arsitektur terdistribusi:
banyak klien terhubung ke server, dengan penyimpanan terpusat. Tugas ini meminta
perancangan dan implementasi sistem serupa dengan komponen yang relevan, ditambah
satu modifikasi berupa **Backup Storage**.

### 1.2 Tujuan
1. Mengimplementasikan sistem berbasis **Client–Server** dengan protokol **HTTP**.
2. Setiap user memiliki **application server** masing-masing di perangkatnya.
3. Menggunakan **satu Cloud Database** sebagai pusat data bersama & acuan waktu.
4. Menyediakan **Backup Storage** pada perangkat desktop sebagai cadangan.
5. Menerapkan **login** dan **privasi data** antarpengguna.

### 1.3 Batasan
- Fokus pada komponen inti (bukan replika WhatsApp penuh).
- Komunikasi realtime memakai **polling HTTP**, bukan WebSocket.
- Tanpa enkripsi end-to-end, group chat, media, atau panggilan.

---

## 2. Arsitektur Sistem

### 2.1 Gambaran Umum
```
   ┌──────────┐  HTTP   ┌──────────────────┐
   │ Client A │ ──────► │ App Server A     │ ┐
   └──────────┘         │ (PHP + PDO)      │ │
   ┌──────────┐  HTTP   ├──────────────────┤ │   SQL/TLS
   │ Client B │ ──────► │ App Server B     │ ├────────────► ┌──────────────────┐
   └──────────┘         ├──────────────────┤ │              │  Cloud Database  │
   ┌──────────┐  HTTP   │ App Server C     │ │              │ (Supabase/Postgres)│
   │ Client C │ ──────► │ (PHP + PDO)      │ ┘              └──────────────────┘
   └──────────┘         └──────────────────┘                        ▲
                                                                    │ HTTP
                                                          ┌─────────┴─────────┐
                                                          │  Backup Storage   │
                                                          │ (Desktop/PC)      │
                                                          └───────────────────┘
```

### 2.2 Komponen
1. **Client/User** — antarmuka web (HTML/CSS/JS) yang diakses tiap pengguna.
2. **Application Server** — proses PHP di perangkat tiap user; menangani request,
   memvalidasi, dan berkomunikasi dengan cloud database.
3. **Cloud Database** — Supabase Postgres; menyimpan user, pesan, sesi, log backup,
   dan menjadi acuan waktu (`now()` server DB).
4. **Backup Storage** — perangkat desktop pengelola; menyimpan salinan data (file
   JSON lokal), dipakai untuk pemulihan.

### 2.3 Alur Pertukaran Data
1. User A login → token diterbitkan, disimpan di tabel `sessions` (cloud).
2. User A membuka percakapan dengan B → row `conversations` dibuat/diambil.
3. User A mengirim pesan → App Server A menulis ke tabel `messages` (cloud).
4. User B (via App Server B) melakukan polling `…/sync?after=…` → menerima pesan.
5. Semua timestamp memakai `now()` dari cloud DB, sehingga waktu antarserver konsisten.

### 2.4 Mengapa Arsitektur Ini Terdistribusi
- **Banyak node server** (satu per perangkat) berjalan independen.
- **Data terpusat** di cloud → konsistensi lintas node.
- **Decoupling** klien–server lewat HTTP.
- **Ketersediaan** data terjaga lewat komponen backup terpisah.

---

## 3. Perancangan Basis Data

### 3.1 Skema
```sql
users(id UUID PK, username UNIQUE, email UNIQUE, nama, password_hash, role, created_at)
sessions(id UUID PK, user_id FK, token UNIQUE, expires_at, created_at)
conversations(id UUID PK, user_a_id FK, user_b_id FK, created_at, CHECK a<>b,
              UNIQUE pair(LEAST(a,b), GREATEST(a,b)))
messages(id UUID PK, conversation_id FK, sender_id FK, body, created_at DEFAULT now())
backup_logs(id UUID PK, triggered_by FK, filename, status, size_bytes, created_at)
```

### 3.2 Relasi
- `sessions.user_id` → `users.id` (1 user banyak sesi).
- `conversations` → dua referensi ke `users` (pasangan unik).
- `messages.conversation_id` → `conversations.id` (1 percakapan banyak pesan).
- `backup_logs.triggered_by` → `users.id`.

### 3.3 Acuan Waktu
Kolom `created_at` memakai `DEFAULT now()` **PostgreSQL** → waktu dari server cloud,
bukan waktu perangkat klien. Ini memenuhi ketentuan sinkronisasi waktu.

---

## 4. Implementasi

### 4.1 Teknologi
- **PHP 8.x** vanilla (tanpa framework) + **PDO pgsql**.
- **PostgreSQL (Supabase)** sebagai cloud database dengan TLS.
- **HTML/CSS/JS** murni untuk antarmuka (tanpa build tool).
- Alternatif deployment: XAMPP/Laragon atau `php -S`.

### 4.2 Modul Utama
| Modul | File | Fungsi |
|-------|------|--------|
| Bootstrap & autoload | `src/bootstrap.php` | Inisialisasi, error handling |
| Koneksi DB | `src/Database.php` | Singleton PDO Postgres |
| Router | `src/Router.php` | Routing method+path, param `{id}` |
| Auth | `src/Auth.php` | Register/login/logout/token |
| Messaging | `src/Controllers/MessageController.php` | Percakapan & pesan + privasi |
| Backup | `src/Controllers/BackupController.php` | Backup/restore + log |
| Validasi | `src/Validator.php` | Sanitasi input |
| Waktu | `src/TimeIso.php` | Normalisasi timestamp ISO 8601 |

### 4.3 Keamanan & Privasi
- Password: `password_hash()` (bcrypt) + `password_verify()`.
- Token sesi acak 32-byte, disimpan di DB, kedaluwarsa `SESSION_TTL`.
- Setiap query pesan memeriksa keanggotaan percakapan → **403** bila bukan pihak.
- Query prepared statement (anti SQL-injection); output di-encode (anti XSS).
- Kredensial DB hanya di `.env` (tidak di source).

### 4.4 Fitur Wajib vs Implementasi
| Ketentuan | Status |
|-----------|--------|
| Client–Server + HTTP | ✅ Client web ↔ App Server PHP |
| Application server per user | ✅ Satu instance per perangkat |
| XAMPP/Laragon | ✅ Kompatibel (`php -S` juga) |
| Satu cloud database | ✅ Supabase Postgres |
| Backup storage desktop | ✅ File JSON lokal + restore |
| Pertukaran data antarpengguna | ✅ Kirim/terima pesan |
| Mekanisme backup DB | ✅ Snapshot & restore |
| Waktu acuan server cloud | ✅ `DEFAULT now()` Postgres |
| Login username/email + password | ✅ bcrypt + token |
| Privasi data per user | ✅ 403 untuk non-pihak |

---

## 5. Pengujian

### 5.1 Skenario Fungsional (diverifikasi)
| Uji | Hasil |
|-----|-------|
| Register user baru | ✅ 201, token terbit |
| Login username/email | ✅ 200, password ter-hash valid |
| Buka percakapan (idempoten) | ✅ Pasangan unik, id sama saat dibuka ulang |
| Kirim & baca pesan | ✅ Pesan tersampaikan |
| User ketiga baca percakapan | ✅ **403 Forbidden** |
| Polling `sync?after` | ✅ Hanya pesan baru |
| Backup oleh admin | ✅ File JSON tersimpan |
| Backup oleh non-admin | ✅ **403 Forbidden** |
| Restore dari backup | ✅ Data pulih, sesi di-refresh |
| Login setelah restore | ✅ Berhasil |

### 5.2 Pengujian Visual (headless)
- Desktop (1440×900) & Mobile (390×844): **0 horizontal overflow**,
  **0 text clipping**, **0 element overlap**, **0 console/network error**.
- Layar diuji: login, daftar chat, jendela chat, modal backup.

### 5.3 Catatan Perbaikan Selama Pengembangan
- Router: parameter dinamis diteruskan sebagai argumen string (bukan array).
- Upsert percakapan diganti cek-lalu-insert untuk kompatibilitas unique index.
- Backup menyertakan `password_hash` agar restore utuh.
- Restore menerbitkan ulang token admin agar tidak ter-logout.
- Timestamp dinormalisasi ISO 8601 agar lintas browser aman.

---

## 6. Pembagian Tugas (Kelompok 5 Orang)

| Anggota | Peran | Tanggung jawab |
|---------|-------|----------------|
| (1) | Client/User + App Server | Menjalankan app + server, uji kirim/terima |
| (2) | Client/User + App Server | Menjalankan app + server, uji privasi |
| (3) | Client/User + App Server | Menjalankan app + server, uji antardevice |
| (4) | Pengelola Cloud Database | Setup Supabase, skema, kredensial, monitoring |
| (5) | Pengelola Backup Storage | Sediakan PC, jalankan backup & restore |

---

## 7. Kesimpulan
Sistem berhasil mengimplementasikan arsitektur Client–Server terdistribusi yang
mengadaptasi komponen WhatsApp: banyak app server per user, satu cloud database
sebagai pusat data & acuan waktu, serta backup storage pada perangkat desktop.
Fitur login, pertukaran pesan, privasi data, dan mekanisme backup/restore
berfungsi sesuai ketentuan tugas.

## 8. Lampiran
- Kode sumber: folder proyek ini.
- Skema DB: `db/schema.sql`, seed: `db/seed.sql`.
- Panduan setup: `README.md`.