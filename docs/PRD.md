# PRD — Sistem Komunikasi Terdistribusi (Adaptasi Arsitektur WhatsApp)

## 1. Ringkasan Produk
Aplikasi chat/client-server terdistribusi yang mengadaptasi komponen arsitektur
WhatsApp. Setiap anggota kelompok menjalankan **application server sendiri** di
perangkatnya; seluruh server membaca/menulis ke **satu cloud database** sebagai
sumber data bersama; satu anggota bertindak sebagai **pengelola backup storage**
di desktop/PC-nya. Komunikasi antarsistem memakai protokol **HTTP**.

Bukan replika WhatsApp penuh—hanya mengadopsi komponen relevan (Client–Server,
single source of truth database, sinkronisasi waktu ke waktu server) dengan
satu modifikasi: **backup storage tambahan**.

## 2. Tujuan & Non-Tujuan
Tujuan:
- Demonstrasi arsitektur Client–Server nyata dengan banyak server, satu DB.
- Pertukaran pesan antar pengguna melalui server masing-masing.
- Privasi data: user hanya bisa akses data miliknya sendiri.
- Login username/email + password (password ter-hash).
- Mekanisme backup & restore database utama.
- Waktu sistem mengacu pada waktu server cloud (database).

Non-tujuan (versi ini):
- Enkripsi end-to-end (E2E) pesan.
- Push notification realtime (WhatsApp WebSocket) — pakai polling HTTP.
- Group chat, media/gambar, voice/video call.
- Integrasi Google Drive (dilarang oleh ketentuan).

## 3. Persona & Peran (Kelompok 5 Orang)
| Peran | Jumlah | Tanggung jawab |
|-------|--------|----------------|
| Client/User + Application Server | 3 | Menjalankan aplikasi + server masing-masing, kirim/terima pesan |
| Pengelola Cloud Database | 1 | Konfigurasi, skema, kredensial, integrasi cloud DB (Supabase) |
| Pengelola Backup Storage | 1 | Sediakan desktop/PC, jalankan proses backup & restore |

## 4. Fitur & Requirement Fungsional

### 4.1 Autentikasi
- FR-1: Registrasi user (username, email, password, nama).
- FR-2: Login dengan username/email + password.
- FR-3: Password disimpan ter-hash (bcrypt `password_hash`).
- FR-4: Sesi memakai token yang disimpan di DB (tanpa JWT eksternal).

### 4.2 Pesan & Percakapan
- FR-5: User melihat daftar percakapan miliknya saja (private 1:1).
- FR-6: User mengirim pesan ke user lain (percakapan private).
- FR-7: User membaca pesan pada percakapan yang melibatkan dirinya saja.
- FR-8: Pesan baru terlihat via polling berkala (HTTP, interval pendek).
- FR-9: Pengirim & penerima hanya pihak yang terlibat (privasi).

### 4.3 Cloud Database (Supabase / Postgres)
- FR-10: Satu database Postgres di Supabase sebagai pusat data.
- FR-11: Semua server terkoneksi ke DB yang sama (kredensial dibagi).
- FR-12: Timestamp (`created_at`, dsb.) memakai `now()` server DB — acuan waktu.

### 4.4 Backup Storage
- FR-13: User berizin bisa memicu backup data dari cloud DB.
- FR-14: Backup ditulis ke storage lokal desktop pengelola (file SQLite / dump SQL).
- FR-15: Restore dari backup saat DB utama gangguan.
- FR-16: Log aktivitas backup (siapa, kapan, status, lokasi file).

### 4.5 Privasi
- FR-17: API menolak akses data user lain (403) tanpa izin.
- FR-18: Pesan hanya bisa dibaca dua pihak dalam percakapan.

## 5. Requirement Non-Fungsional
- NFR-1: Stack PHP 8.x vanilla (tanpa framework) + PDO `pgsql`.
- NFR-2: Jalan di XAMPP/Laragon (atau `php -S`) per perangkat anggota.
- NFR-3: Komunikasi antarkomponen memakai HTTP/JSON.
- NFR-4: Konfigurasi DB lewat file env (tidak hardcode kredensial di source).
- NFR-5: Validasi & sanitasi input di setiap endpoint (anti-SQLi, anti-XSS).

## 6. Arsitektur Komponen (Adaptasi WhatsApp)
```
[Client A] --HTTP--> [App Server A] ┐
[Client B] --HTTP--> [App Server B] ├──► [ Cloud DB (Supabase Postgres) ]
[Client C] --HTTP--> [App Server C] ┘           ▲
                                               │ HTTP (panggil backup)
                                        [ Backup Storage (Desktop) ]
```
- Tiap App Server identik (satu codebase), terkoneksi ke DB yang sama.
- Pertukaran pesan = server pengirim menulis ke DB, server penerima membaca (polling).
- Backup Storage pull snapshot DB ke file lokal, dipicu atas permintaan user berizin.

## 7. Sukses/Keberterimaan
- Demo live: 3 anggota login di 3 perangkat, kirim/terima pesan antar perangkat.
- Data user A tidak terbaca user lain (privasi terbukti).
- Backup berhasil dibuat & restore berhasil saat DB direset.
- Laporan (dokumentasi) selesai untuk presentasi.