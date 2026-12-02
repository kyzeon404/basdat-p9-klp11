-- migration_wajib_ganti_password.sql
-- Tandai akun yang harus mengganti password sementara setelah login pertama kali.

SET search_path=sim_tugas,public;
ALTER TABLE Pengguna ADD COLUMN IF NOT EXISTS wajib_ganti_password BOOLEAN NOT NULL DEFAULT false;
