-- migration_optional_fields.sql
-- Menjadikan kolom tambahan opsional agar import NIM+nama tidak perlu mengarang data kontak
SET search_path=sim_tugas,public;

-- 1. Pengguna: email & no_hp boleh NULL (sudah unik, format dicek saat terisi)
ALTER TABLE Pengguna
    ALTER COLUMN email DROP NOT NULL,
    ALTER COLUMN no_hp DROP NOT NULL;

-- 2. Mahasiswa: angkatan & chat_id_telegram boleh NULL (unik dicek saat terisi)
ALTER TABLE Mahasiswa
    ALTER COLUMN angkatan DROP NOT NULL,
    ALTER COLUMN chat_id_telegram DROP NOT NULL;

-- 3. Cek: constraint format email/telepon tetap berlaku saat kolom terisi
-- (ck_pengguna_email_format, ck_pengguna_nohp, ck_mhs_angkatan tetap aktif)

SET search_path=sim_tugas,public;
