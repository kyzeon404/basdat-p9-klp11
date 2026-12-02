<?php
require_once __DIR__.'/app.php'; role_guard(['koordinator']); $pdo=db();
$aksi=trim($_GET['aksi']??''); $dari=trim($_GET['dari']??''); $sampai=trim($_GET['sampai']??'');
foreach(['dari','sampai'] as $key) if($$key!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$$key)) $$key='';
$filters=[];$params=[];if($aksi!==''){$filters[]='a.aksi=:aksi';$params['aksi']=$aksi;}if($dari!==''){$filters[]='a.dibuat>=CAST(:dari AS date)';$params['dari']=$dari;}if($sampai!==''){$filters[]="a.dibuat<CAST(:sampai AS date)+INTERVAL '1 day'";$params['sampai']=$sampai;}
$where=$filters?' WHERE '.implode(' AND ',$filters):'';
$q=$pdo->prepare('SELECT DISTINCT aksi FROM public.aktivitas ORDER BY aksi');$q->execute();$actions=$q->fetchAll(PDO::FETCH_COLUMN);
$perPage=25;$page=max(1,(int)($_GET['page']??1));
$q=$pdo->prepare('SELECT COUNT(*) FROM public.aktivitas a'.$where);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/$perPage));if($page>$pages)$page=$pages;
$q=$pdo->prepare('SELECT a.dibuat,u.nama,a.aksi,a."tabel",a.pk,a.rincian FROM public.aktivitas a LEFT JOIN pengguna u ON u.id_pengguna=a.id_pengguna'.$where.' ORDER BY a.dibuat DESC,a.id_aktivitas DESC LIMIT :lim OFFSET :off');foreach($params as $key=>$value)$q->bindValue(':'.$key,$value);$q->bindValue(':lim',$perPage,PDO::PARAM_INT);$q->bindValue(':off',($page-1)*$perPage,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll();
$from=$total?($page-1)*$perPage+1:0;$to=min($page*$perPage,$total);
function audit_link(int $target): string { $params=$_GET;unset($params['csrf']);$params['page']=$target;return 'audit.php?'.http_build_query($params); }
header_html('Log aktivitas'); ?>
<div class="heading"><div><p class="eyebrow">Administrasi</p><h1>Log aktivitas</h1><p>Menampilkan <?=e($from)?>–<?=e($to)?> dari <?=e($total)?> aktivitas<?= $filters?' yang sesuai filter':''?>.</p></div></div>
<section class="card"><form method="get" class="inline-form"><label>Aksi<select name="aksi"><option value="">Semua aksi</option><?php foreach($actions as $item):?><option value="<?=e($item)?>" <?=$aksi===$item?'selected':''?>><?=e($item)?></option><?php endforeach?></select></label><label>Dari<input type="date" name="dari" value="<?=e($dari)?>"></label><label>Sampai<input type="date" name="sampai" value="<?=e($sampai)?>"></label><div class="form-actions"><button>Filter</button><a href="audit.php">Reset</a></div></form>
<div class="table-wrap"><table class="audit-table"><thead><tr><th>Waktu</th><th>Nama pengguna</th><th>Aksi</th><th>Tabel</th><th>Rincian</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td data-label="Waktu"><?=e(waktu_wib($r['dibuat']))?></td><td data-label="Nama"><?=e($r['nama']??'Pengguna dihapus / belum login')?></td><td data-label="Aksi"><span class="badge"><?=e($r['aksi'])?></span></td><td data-label="Tabel"><?=e($r['tabel']??'—')?><?= $r['pk']!==null?'<small>'.e($r['pk']).'</small>':''?></td><td data-label="Rincian"><?=e($r['rincian']??'')?></td></tr><?php endforeach?><?php if(!$rows):?><tr><td colspan="5">Belum ada aktivitas yang sesuai filter.</td></tr><?php endif?></tbody></table></div>
<?php if($total>$perPage):?><div class="row"><span>Halaman <?=e($page)?> dari <?=e($pages)?></span><span><?php if($page>1):?><a href="<?=e(audit_link($page-1))?>">Sebelumnya</a><?php endif?> <?php if($page<$pages):?><a href="<?=e(audit_link($page+1))?>">Berikutnya</a><?php endif?></span></div><?php endif?>
</section><?php footer_html();
