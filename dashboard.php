<?php
require_once __DIR__.'/app.php';
need_login();
$u=user(); $pdo=db();
$role=$u['jenis_pengguna'];
$isKomti=$role==='pj'&&is_komti($u);
$saya=$isKomti&&($_GET['saya']??'')==='1';
$sebagaiMhs=$role==='mahasiswa'||$saya;
$kelola=!$sebagaiMhs; // Komti mode kelola, koordinator, PJ lama
$nim=$sebagaiMhs?nim_pengguna($u):null;

/* ------------------------------------------------------------------ filter */
$allowedStatus=['semua','belum','menunggu','terverifikasi','ditolak'];
$filters=['q'=>trim($_GET['q']??''),'mk'=>trim($_GET['mk']??''),'status'=>$_GET['status']??'semua','dari'=>trim($_GET['dari']??''),'sampai'=>trim($_GET['sampai']??'')];
if(!in_array($filters['status'],$allowedStatus,true)) $filters['status']='semua';
foreach(['dari','sampai'] as $d) if($filters[$d]!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$filters[$d])) $filters[$d]='';
if($filters['dari']!=='' && $filters['sampai']!=='' && $filters['dari']>$filters['sampai']){ $tmp=$filters['dari']; $filters['dari']=$filters['sampai']; $filters['sampai']=$tmp; }
$adaFilterLanjut=$filters['q']!==''||$filters['mk']!==''||$filters['dari']!==''||$filters['sampai']!=='';
// Rentang waktu: "datang" (default: tenggat hari ini dan sesudahnya), "arsip", "semua".
// Bila pengguna mencari/memfilter tanpa memilih rentang, cari di semua waktu.
$waktu=$_GET['waktu']??'';
if(!in_array($waktu,['datang','arsip','semua'],true)) $waktu=($adaFilterLanjut||$filters['status']!=='semua')?'semua':'datang';
$page=max(1,(int)($_GET['page']??1)); $qpage=max(1,(int)($_GET['qpage']??1)); $perPage=10;
$view=($sebagaiMhs&&($_GET['view']??'tabel')==='papan')?'papan':'tabel'; // papan hanya bermakna per mahasiswa
$hariIni=(new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

/* ------------------------------------------------------------- mata kuliah */
$courseSql="SELECT mk.kode_mk,mk.nama_mk,mk.semester FROM matakuliah mk"; $courseParams=[];
if($role==='pj') { $courseSql.=' JOIN pj_matakuliah pj ON pj.id_pj=mk.id_pj WHERE pj.id_pengguna=:uid';$courseParams['uid']=$u['id_pengguna']; }
$courseSql.=' ORDER BY mk.nama_mk';$s=$pdo->prepare($courseSql);$s->execute($courseParams);$courses=$s->fetchAll();

/* ------------------------------------------------------------- daftar tugas */
$taskWhere=[];$params=[];$having=[];
if($sebagaiMhs) { $joinConf='LEFT JOIN konfirmasipengumpulan k ON k.kode_mk=t.kode_mk AND k.nomor_tugas=t.nomor_tugas AND k.nim=:nim';$params['nim']=$nim?:''; }
else { $joinConf='LEFT JOIN konfirmasipengumpulan k ON k.kode_mk=t.kode_mk AND k.nomor_tugas=t.nomor_tugas'; }
if($role==='pj' && !$saya) { $taskWhere[]='mk.id_pj=(SELECT pj2.id_pj FROM pj_matakuliah pj2 WHERE pj2.id_pengguna=:uid)';$params['uid']=$u['id_pengguna']; }
if($filters['mk']!=='') { $taskWhere[]='mk.kode_mk=:mk';$params['mk']=$filters['mk']; }
if($filters['q']!=='') { $taskWhere[]="(mk.nama_mk ILIKE '%' || :q1 || '%' OR mk.kode_mk ILIKE '%' || :q2 || '%' OR t.jenis_tugas ILIKE '%' || :q3 || '%')";$params['q1']=$filters['q'];$params['q2']=$filters['q'];$params['q3']=$filters['q']; }
if($filters['dari']!=='') {$taskWhere[]='DATE(t.tenggat_waktu)>=:dari';$params['dari']=$filters['dari'];}
if($filters['sampai']!=='') {$taskWhere[]='DATE(t.tenggat_waktu)<=:sampai';$params['sampai']=$filters['sampai'];}
if($waktu==='datang') {$taskWhere[]='t.tenggat_waktu>=:hari_ini';$params['hari_ini']=$hariIni;}
elseif($waktu==='arsip') {$taskWhere[]='t.tenggat_waktu<:hari_ini';$params['hari_ini']=$hariIni;}
if($sebagaiMhs) {
    if($filters['status']==='belum') $taskWhere[]='k.nim IS NULL';
    elseif($filters['status']!=='semua') { $taskWhere[]='k.status_pengumpulan=:status';$params['status']=$filters['status']; }
} else {
    // Mode kelola: status adalah milik pasangan (mahasiswa, tugas), jadi filter
    // bekerja pada jumlah per tugas, bukan pada satu baris konfirmasi.
    if($filters['status']==='belum') { $having[]='COUNT(k.nim)<:jml_mhs';$params['jml_mhs']=jumlah_mahasiswa($pdo); }
    elseif($filters['status']!=='semua') { $having[]='COUNT(k.nim) FILTER (WHERE k.status_pengumpulan=:status)>0';$params['status']=$filters['status']; }
}
$where=$taskWhere?' WHERE '.implode(' AND ',$taskWhere):'';
$base=" FROM tugas t JOIN matakuliah mk ON mk.kode_mk=t.kode_mk $joinConf $where";
if($kelola) $base.=' GROUP BY mk.kode_mk,mk.nama_mk,t.nomor_tugas,t.jenis_tugas,t.tenggat_waktu'.($having?' HAVING '.implode(' AND ',$having):'');
$countSql=$kelola?'SELECT COUNT(*) FROM (SELECT 1'.$base.') x':'SELECT COUNT(*)'.$base;
$s=$pdo->prepare($countSql);$s->execute($params);$taskTotal=(int)$s->fetchColumn();$taskPages=max(1,(int)ceil($taskTotal/$perPage));if($page>$taskPages)$page=$taskPages;
$select=$kelola
    ? "SELECT mk.kode_mk,mk.nama_mk,t.nomor_tugas,t.jenis_tugas,t.tenggat_waktu,COUNT(k.nim) AS lapor,COUNT(k.nim) FILTER (WHERE k.status_pengumpulan='menunggu') AS menunggu,COUNT(k.nim) FILTER (WHERE k.status_pengumpulan='terverifikasi') AS terverifikasi,COUNT(k.nim) FILTER (WHERE k.status_pengumpulan='ditolak') AS ditolak"
    : 'SELECT mk.kode_mk,mk.nama_mk,t.nomor_tugas,t.jenis_tugas,t.tenggat_waktu,t.tempat_pengumpulan,k.status_pengumpulan,k.bukti_file';
// Urutan: tenggat yang akan datang dulu (terdekat di atas), lalu yang sudah lewat (terbaru di atas).
$order=' ORDER BY (t.tenggat_waktu<:urut1), CASE WHEN t.tenggat_waktu>=:urut2 THEN t.tenggat_waktu END ASC, t.tenggat_waktu DESC, mk.kode_mk, t.nomor_tugas';
$sqlParams=$params+['urut1'=>$hariIni,'urut2'=>$hariIni];
$s=$pdo->prepare($select.$base.$order.($view==='papan'?'':' LIMIT :lim OFFSET :off'));
foreach($sqlParams as $key=>$value)$s->bindValue(':'.$key,$value);
if($view!=='papan'){$s->bindValue(':lim',$perPage,PDO::PARAM_INT);$s->bindValue(':off',($page-1)*$perPage,PDO::PARAM_INT);}
$s->execute();$tasks=$s->fetchAll();
$jmlMhs=$kelola?jumlah_mahasiswa($pdo):0;

/* -------------------------------------------------------------- pertanyaan */
$qWhere=[];$qParams=[];
if($sebagaiMhs) {$qWhere[]='p.nim=:qnim';$qParams['qnim']=$nim?:'';}
if($role==='pj' && !$saya) {$qWhere[]='mk.id_pj=(SELECT pj2.id_pj FROM pj_matakuliah pj2 WHERE pj2.id_pengguna=:quid)';$qParams['quid']=$u['id_pengguna'];}
$qFilter=$qWhere?' WHERE '.implode(' AND ',$qWhere):'';
$qBase=" FROM pertanyaan p JOIN tugas t ON t.kode_mk=p.kode_mk AND t.nomor_tugas=p.nomor_tugas JOIN matakuliah mk ON mk.kode_mk=p.kode_mk JOIN mahasiswa m ON m.nim=p.nim JOIN pengguna pu ON pu.id_pengguna=m.id_pengguna $qFilter";
$s=$pdo->prepare('SELECT COUNT(*)'.$qBase);$s->execute($qParams);$questionTotal=(int)$s->fetchColumn();$questionPages=max(1,(int)ceil($questionTotal/$perPage));if($qpage>$questionPages)$qpage=$questionPages;
$s=$pdo->prepare('SELECT p.*,t.jenis_tugas,mk.nama_mk,pu.nama AS nama_mahasiswa'.$qBase.' ORDER BY p.tanggal_pertanyaan DESC LIMIT :lim OFFSET :off');foreach($qParams as $key=>$value)$s->bindValue(':'.$key,$value);$s->bindValue(':lim',$perPage,PDO::PARAM_INT);$s->bindValue(':off',($qpage-1)*$perPage,PDO::PARAM_INT);$s->execute();$questions=$s->fetchAll();

/* ------------------------------------------------------------------ tautan */
/** URL dashboard yang selalu membawa mode (saya=1) dan tampilan aktif. */
function dash_url(array $set=[]): string {
    $keep=array_intersect_key($_GET,array_flip(['saya','view','q','mk','status','dari','sampai','waktu']));
    if(($keep['saya']??'')!=='1') unset($keep['saya']);
    $params=array_merge($keep,$set);
    $params=array_filter($params,fn($v)=>$v!==''&&$v!==null);
    return 'dashboard.php'.($params?'?'.http_build_query($params):'');
}
function page_link(int $target,array $extra=[]): string { return dash_url($extra+['page'=>$target]); }
function question_page_link(int $target): string { return dash_url(['qpage'=>$target]).'#pertanyaan'; }
function pagination_html(int $current,int $pages,int $total,string $kind='task'): void { if($total<=10) return; $from=$total?($current-1)*10+1:0;$to=min($current*10,$total); ?><div class="row"><span>Menampilkan <?=e($from)?>–<?=e($to)?> dari <?=e($total)?></span><span><?php if($current>1):?><a href="<?=e($kind==='task'?page_link($current-1):question_page_link($current-1))?>">Sebelumnya</a><?php endif?> <?php if($current<$pages):?><a href="<?=e($kind==='task'?page_link($current+1):question_page_link($current+1))?>">Berikutnya</a><?php endif?></span></div><?php }
$modeParam=$saya?'&saya=1':'';
// Tombol preset: satu ketukan menggantikan kombinasi filter yang paling sering dipakai.
$presets=[['Akan datang','datang','semua']];
$presets[]=$sebagaiMhs?['Belum kumpul','datang','belum']:['Perlu verifikasi','semua','menunggu'];
$presets[]=['Sudah lewat','arsip','semua'];
$presets[]=['Semua','semua','semua'];

kirim_pengingat_jatuh_tempo($pdo);
$notifications=notifikasi($pdo,$u);
// "Perlu perhatian" hanya berisi hal yang perlu ditindaklanjuti (peringatan), bukan "Selesai".
$attention=array_values(array_filter($notifications,fn($item)=>$item['level']==='warning'));
header_html($saya?'Tugas saya':'Dashboard');
?>
<div class="heading nb-dash-head"><div><p class="eyebrow"><?= $saya?'Tugas saya · mode pribadi':'Dashboard '.e(role_label($u))?></p><h1>Halo, <?=e($u['nama'])?></h1></div>
<?php if($isKomti):?><div class="nb-head-actions"><?php if($saya):?><a class="button-link" href="dashboard.php">Ke mode kelola</a><?php else:?><a class="button-link button-primary" href="digest.php">Kirim ke grup WA</a><a class="button-link" href="matakuliah.php">Buat tugas</a><?php endif?></div><?php endif?>
</div>
<?php if($role==='koordinator'):
$st=$pdo->prepare('SELECT (SELECT COUNT(*) FROM tugas) AS total_tugas,(SELECT COUNT(*) FROM konfirmasipengumpulan) AS total_konfirmasi,(SELECT COUNT(*) FROM konfirmasipengumpulan WHERE status_pengumpulan=\'menunggu\') AS menunggu,(SELECT COUNT(*) FROM konfirmasipengumpulan WHERE status_pengumpulan=\'terverifikasi\') AS terverifikasi,(SELECT COUNT(*) FROM konfirmasipengumpulan WHERE status_pengumpulan=\'ditolak\') AS ditolak,(SELECT COUNT(*) FROM pertanyaan WHERE jawaban IS NULL) AS pertanyaan_belum');$st->execute();$stats=$st->fetch();
$st=$pdo->prepare('SELECT m.kode_mk,m.nama_mk,COUNT(t.nomor_tugas) AS jumlah FROM matakuliah m LEFT JOIN tugas t ON t.kode_mk=m.kode_mk GROUP BY m.kode_mk,m.nama_mk ORDER BY jumlah DESC,m.kode_mk LIMIT 5');$st->execute();$topCourses=$st->fetchAll();$maxCourse=0;foreach($topCourses as $course)$maxCourse=max($maxCourse,(int)$course['jumlah']);
$statusLabels=['menunggu'=>'Menunggu','terverifikasi'=>'Terverifikasi','ditolak'=>'Ditolak'];
?>
<section class="card" aria-labelledby="stats-title"><h2 id="stats-title">Statistik sistem</h2><div class="stat-cards"><div><strong><?=e($stats['total_tugas'])?></strong><span>Total tugas</span></div><div><strong><?=e($stats['total_konfirmasi'])?></strong><span>Total konfirmasi pengumpulan</span></div><div><strong><?=e($stats['pertanyaan_belum'])?></strong><span>Pertanyaan belum dijawab</span></div></div>
<h3>Status konfirmasi pengumpulan</h3><div class="chart" role="img" aria-label="Grafik jumlah konfirmasi menurut status"><p class="muted">Jumlah dan persentase dari <?=e($stats['total_konfirmasi'])?> konfirmasi</p><?php foreach($statusLabels as $status=>$label):$value=(int)$stats[$status];$percent=(int)$stats['total_konfirmasi']>0?round($value/(int)$stats['total_konfirmasi']*100,1):0;$width=$percent;?><div class="chart-row"><span><?=e($label)?>: <?=e($value)?> (<?=e($percent)?>%)</span><div class="bar-track"><div class="bar" style="width:<?=$width?>%"></div></div></div><?php endforeach?></div>
<h3>Lima mata kuliah dengan tugas terbanyak</h3><?php if(!$topCourses||$maxCourse===0):?><p>Belum ada data tugas untuk digambarkan.</p><?php else:?><div class="chart" role="img" aria-label="Grafik jumlah tugas pada lima mata kuliah teratas"><?php foreach($topCourses as $course):$value=(int)$course['jumlah'];$width=$maxCourse>0?round($value/$maxCourse*100,1):0;?><div class="chart-row"><span><?=e($course['nama_mk'])?> (<?=e($course['kode_mk'])?>): <?=e($value)?> tugas</span><div class="bar-track"><div class="bar course-bar" style="width:<?=$width?>%"></div></div></div><?php endforeach?></div><?php endif?></section>
<?php endif?>
<?php if($role==='pj' && !$courses && !$saya):?>
<section class="card"><h2>Akses kelola dipusatkan</h2><p>Pengelolaan tugas seluruh mata kuliah kini dipegang <b>Komti</b>. Akun ini tidak lagi memiliki mata kuliah untuk dikelola.</p><p class="muted">Hubungi Komti bila ada tugas, tenggat, atau pengingat yang perlu diubah.</p></section>
<?php endif?>
<?php if($attention):?><section class="card attention nb-attention-compact"><ul class="attention-list"><?php foreach($attention as $item):?><li class="attention-item warning"><span class="attention-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5"/><path d="M12 16.5h.01"/></svg></span><span class="attention-body"><span class="attention-tag">Perlu perhatian</span><span class="attention-text"><?=e($item['teks'])?></span></span><a class="attention-link" href="<?=e($item['link'])?>">Lihat</a></li><?php endforeach?></ul></section><?php endif?>
<?php $tampilkanTugas=!($role==='pj' && !$courses && !$saya); if($tampilkanTugas):?>
<section class="card"><h2>Daftar tugas</h2>
<nav class="nb-chips" aria-label="Pilihan cepat"><?php foreach($presets as [$label,$pw,$ps]):$aktif=$waktu===$pw&&$filters['status']===$ps&&$filters['dari']===''&&$filters['sampai']==='';?><a class="nb-chip<?=$aktif?' is-active':''?>" href="<?=e(dash_url(['waktu'=>$pw,'status'=>$ps==='semua'?'':$ps,'dari'=>'','sampai'=>'']))?>"<?=$aktif?' aria-current="true"':''?>><?=e($label)?></a><?php endforeach?></nav>
<details class="nb-fold nb-filter"<?=$adaFilterLanjut?' open':''?>><summary>Cari &amp; filter<?php if($adaFilterLanjut):?> <span class="badge success">aktif</span><?php endif?></summary>
<form class="inline-form" method="get" action="dashboard.php"><?php if($saya):?><input type="hidden" name="saya" value="1"><?php endif?><?php if($view==='papan'):?><input type="hidden" name="view" value="papan"><?php endif?><label>Pencarian<input name="q" value="<?=e($filters['q'])?>" placeholder="Mata kuliah atau nama tugas"></label><label>Mata kuliah<select name="mk"><option value="">Semua mata kuliah</option><?php foreach($courses as $c):?><option value="<?=e($c['kode_mk'])?>" <?=$filters['mk']===$c['kode_mk']?'selected':''?>><?=e($c['nama_mk'])?> (<?=e($c['kode_mk'])?>)</option><?php endforeach?></select></label><label>Status<select name="status"><?php foreach(['semua'=>'Semua','belum'=>$sebagaiMhs?'Belum dikumpulkan':'Belum semua lapor','menunggu'=>$sebagaiMhs?'Menunggu verifikasi':'Ada yang menunggu verifikasi','terverifikasi'=>$sebagaiMhs?'Terverifikasi':'Ada yang terverifikasi','ditolak'=>$sebagaiMhs?'Ditolak':'Ada yang ditolak'] as $v=>$label):?><option value="<?=e($v)?>" <?=$filters['status']===$v?'selected':''?>><?=e($label)?></option><?php endforeach?></select></label><label>Tenggat dari<input type="date" name="dari" value="<?=e($filters['dari'])?>"></label><label>Sampai<input type="date" name="sampai" value="<?=e($filters['sampai'])?>"></label><div class="form-actions"><button>Terapkan</button><a href="<?=e($saya?'dashboard.php?saya=1':'dashboard.php')?>">Reset</a></div></form></details>
<?php if($role==='koordinator'):?><div class="export-actions"><a class="button-link" href="<?=e('ekspor.php?'.http_build_query(array_filter(['jenis'=>'pengumpulan','mk'=>$filters['mk'],'dari'=>$filters['dari'],'sampai'=>$filters['sampai']],fn($v)=>$v!=='')))?>">Ekspor pengumpulan CSV</a><a class="button-link" href="<?=e('ekspor.php?'.http_build_query(array_filter(['jenis'=>'tugas','mk'=>$filters['mk'],'dari'=>$filters['dari'],'sampai'=>$filters['sampai']],fn($v)=>$v!=='')))?>">Ekspor tugas CSV</a><a class="button-link" href="<?=e('ekspor.php?'.http_build_query(array_filter(['jenis'=>'pertanyaan','mk'=>$filters['mk'],'dari'=>$filters['dari'],'sampai'=>$filters['sampai']],fn($v)=>$v!=='')))?>">Ekspor pertanyaan CSV</a></div><?php endif?>
<?php if($sebagaiMhs):?><div class="nb-views"><a class="nb-view<?=$view==='tabel'?' is-active':''?>" href="<?=e(page_link($page,['view'=>'']))?>">Tabel</a><a class="nb-view<?=$view==='papan'?' is-active':''?>" href="<?=e(page_link(1,['view'=>'papan']))?>">Papan</a></div><?php endif?>
<?php if(!$tasks):?><p class="muted"><?php if($waktu==='datang'&&!$adaFilterLanjut&&$filters['status']==='semua'):?>Tidak ada tenggat mulai hari ini. <a href="<?=e(dash_url(['waktu'=>'arsip']))?>">Lihat yang sudah lewat</a><?php else:?>Tidak ada tugas yang sesuai.<?php endif?></p>
<?php elseif($view==='papan'):?><?php $statusOrder=['belum','menunggu','terverifikasi','ditolak'];$statusLabels=['belum'=>'Belum dikumpulkan','menunggu'=>'Menunggu verifikasi','terverifikasi'=>'Terverifikasi','ditolak'=>'Ditolak'];$cols=array_fill_keys($statusOrder,[]);foreach($tasks as $t){$key=(string)($t['status_pengumpulan']??'belum');if(!in_array($key,$statusOrder,true))$key='belum';$cols[$key][]=$t;} ?><div class="nb-board"><?php foreach($cols as $key=>$items):?><div class="nb-board-col"><div class="nb-board-head"><span class="badge badge-<?=e($key)?>"><?=e($statusLabels[$key])?></span><span class="muted"><?=count($items)?></span></div><?php foreach($items as $t):?><a class="nb-card" href="<?=e(task_url($t['kode_mk'],(int)$t['nomor_tugas']).$modeParam)?>"><b><?=e($t['jenis_tugas'])?></b><span class="nb-card-mk"><?=e($t['nama_mk'])?> <small>(<?=e($t['kode_mk'])?>)</small></span><span class="nb-card-time"><?=e(waktu_wib($t['tenggat_waktu']))?></span></a><?php endforeach?></div><?php endforeach?></div>
<?php elseif($kelola):?><div class="table-wrap"><table class="task-table nb-compact"><thead><tr><th>Tugas</th><th>Tenggat</th><th>Pengumpulan</th><th>Aksi</th></tr></thead><tbody><?php foreach($tasks as $t):$lapor=(int)$t['lapor'];$menunggu=(int)$t['menunggu'];?><tr><td data-label="Tugas"><span class="nb-cell-main"><?=e($t['jenis_tugas'])?><small><?=e($t['nama_mk'])?> · <?=e($t['kode_mk'])?></small></span></td><td data-label="Tenggat"><span class="nb-cell-main"><?=e(waktu_wib($t['tenggat_waktu']))?><small><?=badge_tenggat($t['tenggat_waktu'])?></small></span></td><td data-label="Pengumpulan"><span class="nb-cell-main"><?=e($lapor)?>/<?=e($jmlMhs)?> lapor<?php if($menunggu||(int)$t['ditolak']):?><small><?php if($menunggu):?><span class="badge warning"><?=e($menunggu)?> menunggu</span> <?php endif?><?php if((int)$t['ditolak']):?><span class="badge"><?=e($t['ditolak'])?> ditolak</span><?php endif?></small><?php endif?></span></td><td data-label="Aksi"><a href="<?=e(task_url($t['kode_mk'],(int)$t['nomor_tugas']))?>"><?= $menunggu?'Verifikasi':'Kelola'?></a></td></tr><?php endforeach?></tbody></table></div>
<?php else:?><div class="table-wrap"><table class="task-table nb-compact"><thead><tr><th>Tugas</th><th>Tenggat</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach($tasks as $t):?><tr><td data-label="Tugas"><span class="nb-cell-main"><?=e($t['jenis_tugas'])?><small><?=e($t['nama_mk'])?> · <?=e($t['kode_mk'])?></small></span></td><td data-label="Tenggat"><span class="nb-cell-main"><?=e(waktu_wib($t['tenggat_waktu']))?><small><?=badge_tenggat($t['tenggat_waktu'])?></small></span></td><td data-label="Status"><span class="badge<?=($t['status_pengumpulan']??'')==='terverifikasi'?' success':''?>"><?=e($t['status_pengumpulan']??'belum')?></span></td><td data-label="Aksi"><a href="<?=e(task_url($t['kode_mk'],(int)$t['nomor_tugas']).$modeParam)?>">Detail / kumpulkan</a></td></tr><?php endforeach?></tbody></table></div><?php endif?>
<?php if($view==='tabel')pagination_html($page,$taskPages,$taskTotal);?></section>
<section class="card" id="pertanyaan"><h2><?= $sebagaiMhs?'Pertanyaan saya':'Pertanyaan masuk'?></h2><?php if(!$questions):?><p class="muted">Belum ada pertanyaan.</p><?php else:foreach($questions as $r):?><article class="question"><p><a href="<?=e(task_url($r['kode_mk'],(int)$r['nomor_tugas']).$modeParam)?>"><?=e($r['nama_mk'])?> · <?=e($r['jenis_tugas'])?></a> — <?=e($r['nama_mahasiswa'])?>: <?=e($r['isi_pertanyaan'])?> <span class="badge"><?=e($r['status'])?></span></p><?php if($r['jawaban']):?><p>Jawaban: <?=e($r['jawaban'])?></p><?php elseif($role==='pj'&&!$saya):?><details class="nb-fold"><summary>Jawab</summary><form method="post" action="action.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="answer"><input type="hidden" name="mk" value="<?=e($r['kode_mk'])?>"><input type="hidden" name="n" value="<?=e($r['nomor_tugas'])?>"><input type="hidden" name="qid" value="<?=e($r['id_pertanyaan'])?>"><textarea name="answer" required placeholder="Tulis jawaban"></textarea><button>Kirim jawaban</button></form></details><?php endif?></article><?php endforeach;endif?><?php pagination_html($qpage,$questionPages,$questionTotal,'question');?>
</section>
<?php endif?>
<?php if($role==='koordinator'):?>
<section class="card"><h2>Mata kuliah dan PJ</h2><?php $s=$pdo->prepare('SELECT m.kode_mk,m.nama_mk,m.semester,p.jabatan,u.nama AS pj FROM matakuliah m JOIN pj_matakuliah p ON p.id_pj=m.id_pj JOIN pengguna u ON u.id_pengguna=p.id_pengguna ORDER BY m.kode_mk');$s->execute();$rows=$s->fetchAll();?><div class="table-wrap"><table class="course-table"><thead><tr><th>Kode</th><th>Mata kuliah</th><th>Semester</th><th>PJ</th><th>Jabatan</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td data-label="Kode"><?=e($r['kode_mk'])?></td><td data-label="Mata kuliah"><?=e($r['nama_mk'])?></td><td data-label="Semester"><?=e($r['semester'])?></td><td data-label="PJ"><?=e($r['pj'])?></td><td data-label="Jabatan"><?=e($r['jabatan'])?></td></tr><?php endforeach?></tbody></table></div></section>
<section class="card"><h2>Pengingat terjadwal</h2><?php $s=$pdo->prepare('SELECT r.*,t.jenis_tugas,t.tenggat_waktu FROM pengingat r JOIN tugas t ON t.kode_mk=r.kode_mk AND t.nomor_tugas=r.nomor_tugas ORDER BY r.waktu_kirim_terjadwal');$s->execute();$rows=$s->fetchAll();if(!$rows):?><p class="muted">Belum ada pengingat terjadwal.</p><?php else:?><div class="reminder-list"><?php foreach($rows as $r):?><article class="reminder-item"><div class="reminder-head"><span class="badge"><?=e($r['kode_mk'])?></span><span class="reminder-title"><?=e($r['jenis_tugas'])?></span></div><p class="reminder-time">Kirim: <b><?=e(waktu_wib($r['waktu_kirim_terjadwal']))?></b> · Tenggat: <?=e(waktu_wib($r['tenggat_waktu']))?></p><p class="reminder-text"><?=e($r['isi_pesan_template'])?></p></article><?php endforeach?></div><?php endif?></section>
<?php endif?>
<?php footer_html();
