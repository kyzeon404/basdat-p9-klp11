# SIM-Tugas

Sistem informasi manajemen tugas dan pengingat perkuliahan. Proyek akhir mata kuliah
**Basis Data** (Paralel 8, P9), Program Studi Kecerdasan Buatan, IPB.

| | |
|---|---|
| Anggota | Raden Ayesha Amatul Wakeel (M0405251025), Riegel Safiyaldo (M0405251084), Syauqi Mumtaaz Mujaddid (M0405251046) |
| Stack | PHP 8.3 (native, tanpa framework) · PostgreSQL 16 · Apache · Docker Compose |
| Skema | 10 tabel pada schema `sim_tugas` + 1 tabel audit `public.aktivitas` |

## Fitur

**Mahasiswa**
- Melihat daftar tugas, tenggat, dan sisa waktu (`Sisa 5 jam`, `Lewat 3 hari`).
- Kalender tenggat (grid di desktop, agenda di ponsel).
- Melaporkan pengumpulan beserta bukti/tautan, lalu mengajukan pertanyaan ke Komti.
- Notifikasi dalam aplikasi untuk tugas yang bertenggat dalam 24 jam dan pengingat terjadwal.

**Komti (Ketua Komite) — peran `pj` dengan penanda `pj_matakuliah.komti`**
- Dashboard progres per tugas (`4/71 lapor · 3 menunggu`), filter cepat, pencarian terlipat.
- Halaman **Mata kuliah** untuk mengelola mata kuliah dan membuat tugas.
- Verifikasi pengumpulan: **Terima** / **Tolak**, dan dapat membuka bukti mahasiswa.
- **Kirim ke grup WA**: menyusun teks tenggat 3/7/14 hari, dikelompokkan per hari, dengan
  tanda ⚠️ bila satu hari punya ≥3 tenggat. Tombol membuka WhatsApp dengan teks terisi;
  pengiriman ke grup tetap dilakukan manual (tanpa API/bot).
- Mode pribadi (`?saya=1`) untuk memakai fitur mahasiswa dengan akun yang sama.

**Koordinator**
- Memantau seluruh data, halaman audit aktivitas, dan ekspor CSV.

## Struktur berkas

```
app.php                 Helper inti: sesi, CSRF, peran, notifikasi, layout, format waktu
action.php              Semua aksi POST (CRUD, verifikasi, jawab pertanyaan)
dashboard.php           Dashboard per peran (tabel/papan, filter, progres)
detail_tugas.php        Detail tugas, pengingat, konfirmasi, verifikasi
matakuliah.php          Kelola mata kuliah dan buat tugas (Komti)
digest.php              Susun teks tenggat untuk grup WhatsApp (Komti)
kalender.php            Kalender bulanan + agenda
profil.php              Profil dan ganti kata sandi
audit.php, ekspor.php   Audit dan ekspor CSV (koordinator)
file.php                Penyaji bukti pengumpulan dengan pemeriksaan kepemilikan
sync_class.php          Sinkron kalender IPB Class -> tabel tugas
login.php, logout.php, index.php
assets/style.css        Gaya dasar
assets/notion.css       Tema antarmuka (shell, kartu, tabel, kalender)
schema.sql              Skema Fase 3 (DDL + contoh data kecil)
migration_*.sql         Ekstensi aplikasi (password, audit, sync, komti, semester)
Dockerfile              PHP 8.3 + Apache + konfigurasi keamanan
apache-sim-tugas.conf   Menolak dotfile, *.sql, *.md, dan akses langsung /uploads
docker-compose.yml      Layanan `web` dan `db`
```

## Menjalankan

```bash
cp .env.example .env      # isi POSTGRES_PASSWORD
docker compose up -d --build
```

Buka `http://localhost:8080` (atau `http://<IP-LAN>:8080` dari ponsel).

Perintah harian:

```bash
docker compose logs -f web        # log Apache/PHP
docker compose down               # berhenti, volume tetap
docker compose down -v            # HAPUS database dan berkas upload
```

## Menyiapkan akun pertama

Skema tidak memuat akun pengguna. Buat satu akun Komti secara manual:

```bash
# 1. Buat hash kata sandi (ganti KATA_SANDI_ANDA)
docker compose exec -T web php -r 'echo password_hash("KATA_SANDI_ANDA", PASSWORD_BCRYPT), PHP_EOL;'
```

```bash
# 2. Masukkan akun, lalu tandai sebagai Komti
docker compose exec -T db psql -U simtugas -d sim_tugas
```

```sql
SET search_path=sim_tugas,public;

INSERT INTO pengguna (nama,email,jenis_pengguna,password_hash,wajib_ganti_password)
VALUES ('Nama Anda','email@contoh.ac.id','pj','<HASH_DARI_LANGKAH_1>',FALSE)
RETURNING id_pengguna;

INSERT INTO pj_matakuliah (id_pengguna,jabatan,komti)
VALUES (<ID_PENGGUNA>,'Ketua Komti',TRUE) RETURNING id_pj;

INSERT INTO mahasiswa (nim,id_pengguna,angkatan) VALUES ('M0405251012',<ID_PENGGUNA>,2025);

INSERT INTO matakuliah (kode_mk,id_pj,nama_mk,semester)
VALUES ('KOM2206',<ID_PJ>,'Basis Data',3);
```

Login memakai email atau NIM, lalu setel ulang kata sandi lewat halaman Profil.

## Sinkron kalender IPB Class

`sync_class.php` membaca `CLASS_ICAL_URL` dari `.env` (URL ekspor kalender, berisi
`authtoken`) lalu menambah/memperbarui tugas berdasarkan `id_moodle_event`.

```bash
docker compose exec -T web php sync_class.php --dry-run   # pratinjau
docker compose exec -T web php sync_class.php             # jalankan
```

Tugas baru otomatis mendapat pengingat H-3 dan H-1 pukul 08.00 WIB. Event untuk mata
kuliah yang belum ada di tabel `matakuliah` akan dilewati dan dilaporkan.

## Catatan keamanan

- `.dockerignore` mengecualikan `.env`, `*.sql`, `*.md`, dan `docker-compose*.yml`
  sehingga berkas rahasia tidak ikut masuk ke image.
- `apache-sim-tugas.conf` menjadi lapisan kedua: dotfile, `*.sql`, `*.md`, dan akses
  langsung ke `/uploads` dijawab `403`. Bukti pengumpulan hanya bisa diambil lewat
  `file.php`, yang memeriksa sesi dan kepemilikan.
- Semua formulir memakai CSRF; kegagalan verifikasi menjawab `400`.
- Login dibatasi 5 percobaan per 5 menit per kombinasi akun+IP, dan 10 percobaan gagal
  per akun dalam 10 menit (dihitung dari tabel `aktivitas`).
- Port PostgreSQL hanya terbuka di `127.0.0.1` host; yang terekspos ke jaringan hanya 8080.
- Ganti `POSTGRES_PASSWORD` di `.env` sebelum dipakai di jaringan bersama.

## Yang sengaja tidak disertakan

Repositori ini tidak memuat berkas berisi data pribadi maupun rahasia: `.env`, `seed.sql`
(hash kata sandi akun demo), `import_mahasiswa_ai.sql` (roster mahasiswa), dan
`migration_angkatan_2025.sql`. Data mahasiswa asli tidak pernah masuk ke repositori.

## Lisensi

Dibuat untuk keperluan akademik mata kuliah Basis Data IPB.
