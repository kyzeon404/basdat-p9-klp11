<?php
// matakuliah.php — kelola mata kuliah dan buat tugas (Komti).
// Dipindah dari bawah dashboard: dipakai sekali per semester, jadi tidak perlu
// memenuhi layar dashboard setiap hari.
require_once __DIR__.'/app.php';
require_once __DIR__.'/class_links.php';
need_login(); $u=user(); $pdo=db();
if(!is_komti($u)){http_response_code(403);exit('Akses tidak diizinkan.');}
$s=$pdo->prepare('SELECT mk.kode_mk,mk.nama_mk,mk.semester,COUNT(t.nomor_tugas) AS jumlah_tugas,COUNT(t.nomor_tugas) FILTER (WHERE t.tenggat_waktu>=CURRENT_TIMESTAMP) AS tugas_aktif FROM matakuliah mk JOIN pj_matakuliah pj ON pj.id_pj=mk.id_pj LEFT JOIN tugas t ON t.kode_mk=mk.kode_mk WHERE pj.id_pengguna=:uid GROUP BY mk.kode_mk,mk.nama_mk,mk.semester ORDER BY mk.nama_mk');
$s->execute(['uid'=>$u['id_pengguna']]);$courses=$s->fetchAll();
header_html('Mata kuliah');
?>
<div class="heading"><div><p class="eyebrow">Kelola</p><h1>Mata kuliah</h1></div></div>
<?php foreach($courses as $c):?>
<section class="card nb-course"><div class="nb-course-head"><h2><?=e($c['nama_mk'])?> <small>(<?=e($c['kode_mk'])?>)</small></h2></div>
<p class="muted nb-course-meta"><?=e($c['tugas_aktif'])?> tugas belum lewat tenggat · <?=e($c['jumlah_tugas'])?> total · <a href="<?=e(class_course_url($c['kode_mk']))?>" target="_blank" rel="noopener noreferrer">Buka di IPB Class</a></p>
<details class="nb-fold"><summary>Buat tugas</summary><form class="inline-form" method="post" action="action.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="task_create"><input type="hidden" name="mk" value="<?=e($c['kode_mk'])?>"><label>Nama tugas<input required name="jenis" placeholder="mis. LKP 15"></label><label>Tempat/URL pengumpulan<input required name="tempat" value="<?=e(class_course_url($c['kode_mk']))?>"></label><label>Tenggat<input type="datetime-local" name="deadline" required></label><div class="form-actions"><button>Buat tugas</button></div></form></details>
<details class="nb-fold"><summary>Ubah atau hapus mata kuliah</summary><form class="inline-form" method="post" action="action.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="course_update"><input type="hidden" name="mk" value="<?=e($c['kode_mk'])?>"><input type="hidden" name="semester" value="<?=e($c['semester'])?>"><label>Nama mata kuliah<input name="nama" value="<?=e($c['nama_mk'])?>" required maxlength="100"></label><div class="form-actions"><button>Simpan nama</button></div></form>
<div class="nb-danger-zone"><p class="muted">Menghapus mata kuliah ikut menghapus semua tugas, pengingat, dan pertanyaannya.</p><form method="post" action="action.php" onsubmit="return confirm('Hapus mata kuliah ini beserta tugas dan pertanyaannya?')"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="course_delete"><input type="hidden" name="mk" value="<?=e($c['kode_mk'])?>"><button class="danger">Hapus mata kuliah</button></form></div></details></section>
<?php endforeach?>
<section class="card"><details class="nb-fold nb-fold-flat"><summary>Tambah mata kuliah</summary><form class="inline-form" method="post" action="action.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="course_create"><label>Kode mata kuliah<input name="kode" required maxlength="15" placeholder="mis. KOM2207"></label><label>Nama mata kuliah<input name="nama" required maxlength="100" placeholder="Nama mata kuliah"></label><input type="hidden" name="semester" value="3"><div class="form-actions"><button>Tambah</button></div></form></details></section>
<?php footer_html();
