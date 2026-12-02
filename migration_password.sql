-- Ekstensi skema Fase 4 untuk login website. schema.sql Fase 3 tetap tidak diubah.
ALTER TABLE sim_tugas.Pengguna ADD COLUMN password_hash VARCHAR(60);
