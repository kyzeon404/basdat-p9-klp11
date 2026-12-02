-- migration_class_sync.sql
-- Tambahkan kolom pelacakan sumber IPB Class (Moodle) pada tabel tugas.

SET search_path=sim_tugas,public;

ALTER TABLE Tugas
  ADD COLUMN IF NOT EXISTS id_moodle_event BIGINT,
  ADD COLUMN IF NOT EXISTS sumber VARCHAR(20) NOT NULL DEFAULT 'lokal';

COMMENT ON COLUMN Tugas.id_moodle_event IS 'ID event Moodle (dari kalender export) untuk sinkronisasi deduplikasi';
COMMENT ON COLUMN Tugas.sumber IS 'Sumber data: lokal (manual) atau class (sinkron dari IPB Class)';

-- Index untuk pencarian cepat saat upsert sinkron
CREATE INDEX IF NOT EXISTS idx_tugas_moodle_event ON Tugas (id_moodle_event);
CREATE INDEX IF NOT EXISTS idx_tugas_sumber ON Tugas (sumber);