-- migration_komti.sql
-- Memusatkan seluruh wewenang PJ pada satu akun Komti (Ketua Komite):
--   Muhammad Aqilla Ramadhan, NIM M0405251012 (sudah ada di tabel Mahasiswa).
--
-- Sebelum migrasi ini skema Fase 3 mengunci relasi 1:1:1
-- (Pengguna → PJ_MataKuliah → MataKuliah), sehingga satu orang tidak mungkin
-- mengampu beberapa mata kuliah. Migrasi ini melonggarkan kunci tersebut.

SET search_path=sim_tugas,public;

-- 1. Satu PJ boleh mengampu banyak mata kuliah.
ALTER TABLE MataKuliah DROP CONSTRAINT IF EXISTS uq_mk_pj;

-- 2. Penanda akun Komti.
ALTER TABLE PJ_MataKuliah ADD COLUMN IF NOT EXISTS komti BOOLEAN NOT NULL DEFAULT FALSE;

-- 3. Akun Komti: role pj, boleh login langsung (tanpa paksa ganti password).
--    Hash dihapus dari repositori; setel ulang lewat halaman Profil setelah login pertama.
UPDATE Pengguna
   SET jenis_pengguna = 'pj',
       wajib_ganti_password = FALSE,
       password_hash = NULL
 WHERE id_pengguna = (SELECT id_pengguna FROM Mahasiswa WHERE NIM = 'M0405251012');

-- 4. Baris PJ untuk Komti.
INSERT INTO PJ_MataKuliah (id_pj, id_pengguna, jabatan, komti)
SELECT COALESCE((SELECT max(id_pj) FROM PJ_MataKuliah), 0) + 1,
       m.id_pengguna,
       'Ketua Komti',
       TRUE
  FROM Mahasiswa m
 WHERE m.NIM = 'M0405251012'
ON CONFLICT (id_pengguna) DO UPDATE SET jabatan = 'Ketua Komti', komti = TRUE;

-- 5. Seluruh mata kuliah dikelola Komti.
UPDATE MataKuliah
   SET id_pj = (SELECT id_pj FROM PJ_MataKuliah WHERE komti LIMIT 1);

-- 6. Pertanyaan yang sudah terhubung ke PJ lama ikut dialihkan.
UPDATE Pertanyaan
   SET id_pj = (SELECT id_pj FROM PJ_MataKuliah WHERE komti LIMIT 1)
 WHERE id_pj IS NOT NULL;

-- 7. Cabut kepemilikan mata kuliah dari 7 akun PJ lama.
--    Hapus baris PJ_MataKuliah sehingga tidak bisa mengelola; peran 'pj'
--    tetap (dosen/asisten tanpa mata kuliah), profil mahasiswa tidak diubah.
DELETE FROM PJ_MataKuliah WHERE NOT komti;

