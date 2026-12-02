-- migration_class_links.sql
-- Perbaiki tautan pengumpulan yang tidak bisa dibuka.
--
-- 1. Data seed memakai alamat karangan https://class.ipb.ac.id/upload/<kode>
--    yang di Moodle menghasilkan 404 ("An unusual error occurred trying to view
--    a page that does not exist: /upload/<kode>").
-- 2. Sinkronisasi kalender versi pertama menyimpan halaman hari kalender
--    (calendar/view.php?view=day...), yang bukan tempat pengumpulan.
--
-- Keduanya diganti dengan halaman mata kuliah yang nyata di IPB Class:
-- https://class.ipb.ac.id/course/view.php?id=<id>.

SET search_path=sim_tugas,public;

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=9677'
 WHERE kode_mk = 'KEB2206' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=9836'
 WHERE kode_mk = 'KOM2203' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=9837'
 WHERE kode_mk = 'KOM2204' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=9838'
 WHERE kode_mk = 'KOM2205' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=9839'
 WHERE kode_mk = 'KOM2206' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=7278'
 WHERE kode_mk = 'STA2202' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');

UPDATE Tugas SET tempat_pengumpulan = 'https://class.ipb.ac.id/course/view.php?id=7279'
 WHERE kode_mk = 'STA2211' AND (tempat_pengumpulan LIKE '%/upload/%' OR tempat_pengumpulan LIKE '%/calendar/%');
