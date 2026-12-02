<?php
declare(strict_types=1);
require_once __DIR__.'/app.php';
need_login();
$pdo=db(); $u=user(); $role=$u['jenis_pengguna'];
$monthRaw=$_GET['bulan']??date('n'); $yearRaw=$_GET['tahun']??date('Y');
$month=filter_var($monthRaw,FILTER_VALIDATE_INT); $year=filter_var($yearRaw,FILTER_VALIDATE_INT);
if($month===false||$month===null||$month<1||$month>12)$month=(int)date('n');
if($year===false||$year===null||$year<2000||$year>2100)$year=(int)date('Y');
$zone=new DateTimeZone('Asia/Jakarta');
$first=new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00',$year,$month),$zone);
$next=$first->modify('first day of next month');
$prev=$first->modify('first day of previous month');
$rangeStart=$first->format('Y-m-d H:i:sP'); $rangeEnd=$next->format('Y-m-d H:i:sP');
$sql='SELECT t.kode_mk,t.nomor_tugas,t.jenis_tugas,t.tenggat_waktu,m.nama_mk FROM tugas t JOIN matakuliah m ON m.kode_mk=t.kode_mk WHERE t.tenggat_waktu >= :awal AND t.tenggat_waktu < :akhir';
$params=['awal'=>$rangeStart,'akhir'=>$rangeEnd];
if($role==='pj'){$sql.=' AND EXISTS (SELECT 1 FROM pj_matakuliah p WHERE p.id_pj=m.id_pj AND p.id_pengguna=:uid)';$params['uid']=$u['id_pengguna'];}
$sql.=' ORDER BY t.tenggat_waktu,m.kode_mk,t.nomor_tugas';
$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
$tasksByDay=[]; foreach($rows as $task){$dt=(new DateTimeImmutable($task['tenggat_waktu']))->setTimezone($zone);$tasksByDay[(int)$dt->format('j')][]=$task;}
$offset=(int)$first->format('N')-1; $days=(int)$first->format('t'); $cells=(int)(ceil(($offset+$days)/7)*7); $today=(new DateTimeImmutable('now',$zone))->format('Y-m-d');
$monthNames=[1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];$monthTitle=$monthNames[$month].' '.$year;
// Pre-group by date for mobile agenda list
$grouped=[];
foreach($rows as $task){
  $deadline=(new DateTimeImmutable($task['tenggat_waktu']))->setTimezone($zone);
  $late=$deadline<new DateTimeImmutable('now',$zone);
  $dayKey=$deadline->format('Y-m-d');
  if(!isset($grouped[$dayKey])) $grouped[$dayKey]=[];
  $grouped[$dayKey][]=['task'=>$task,'deadline'=>$deadline,'late'=>$late];
}
header_html('Kalender tenggat');
?>
<div class="heading"><div><p class="eyebrow">Agenda tenggat</p><h1>Kalender tugas</h1><p><?= $role==='mahasiswa'?'Tenggat semua mata kuliah angkatan. Hari dengan tiga tenggat atau lebih ditandai.':'Tenggat tugas yang dapat Anda akses. Hari dengan tiga tenggat atau lebih ditandai.'?></p></div></div>
<section class="card">
<div class="calendar-heading"><a class="button-link" href="kalender.php?bulan=<?=e($prev->format('n'))?>&amp;tahun=<?=e($prev->format('Y'))?>">← Sebelumnya</a><h2><?=e($monthTitle)?></h2><a class="button-link" href="kalender.php?bulan=<?=e($next->format('n'))?>&amp;tahun=<?=e($next->format('Y'))?>">Berikutnya →</a></div>
<div class="calendar-grid" role="grid" aria-label="Kalender tenggat bulan <?=e($monthTitle)?>">
<?php foreach(['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'] as $weekday):?><div class="calendar-weekday" role="columnheader"><?=e($weekday)?></div><?php endforeach?>
<?php for($i=0;$i<$cells;$i++):$day=$i-$offset+1;$valid=$day>=1&&$day<=$days;$date=$valid?$first->setDate($year,$month,$day)->format('Y-m-d'):'';$isToday=$valid&&$date===$today;?><div class="calendar-day<?=$valid?'':' outside'?><?=$isToday?' today':''?>" role="gridcell"<?= $valid?' aria-label="'.e($date).'"':''?>><?php if($valid):?><strong class="calendar-date"><?=e($day)?><?php if($isToday):?> <span class="badge success">Hari ini</span><?php endif?><?php if(count($tasksByDay[$day]??[])>=3):?> <span class="badge warning"><?=e(count($tasksByDay[$day]))?> tenggat</span><?php endif?></strong><?php foreach($tasksByDay[$day]??[] as $task):$deadline=(new DateTimeImmutable($task['tenggat_waktu']))->setTimezone($zone);$late=$deadline<new DateTimeImmutable('now',$zone);?><article class="calendar-task<?=$late?' overdue':''?>"><a href="<?=e(task_url($task['kode_mk'],(int)$task['nomor_tugas']))?>"><?=e($task['jenis_tugas'])?></a><small><?=e($task['kode_mk'])?> · <?=e($task['nama_mk'])?></small><small><?=e($deadline->format('H:i'))?><?php if($late):?> <span class="badge warning">Lewat</span><?php else:?> tenggat<?php endif?></small></article><?php endforeach?><?php endif?></div><?php endfor?>
</div>
<!-- Mobile agenda list (replaces broken calendar grid on small screens) -->
<?php if($rows):?>
<div class="calendar-agenda" aria-label="Daftar tenggat bulan <?=e($monthTitle)?>">
  <?php foreach($grouped as $dateKey=>$dayTasks):$firstTask=$dayTasks[0];?>
  <div class="agenda-day">
    <div class="agenda-date">
      <strong><?=e($firstTask['deadline']->format('d'))?></strong>
      <span><?=e(bulan_id($firstTask['deadline']->format('M Y')))?><?php if(count($dayTasks)>=3):?> · <?=e(count($dayTasks))?> tenggat<?php endif?></span>
    </div>
    <div class="agenda-tasks">
      <?php foreach($dayTasks as $item):?>
      <a class="agenda-task<?=$item['late']?' overdue':''?>" href="<?=e(task_url($item['task']['kode_mk'],(int)$item['task']['nomor_tugas']))?>">
        <span class="agenda-task-title"><?=e($item['task']['jenis_tugas'])?></span>
        <span class="agenda-task-meta"><?=e($item['task']['nama_mk'])?> (<?=e($item['task']['kode_mk'])?>)</span>
        <span class="agenda-task-time"><?=e($item['deadline']->format('H:i'))?><?=$item['late']?' <span class="badge warning">Lewat</span>':' tenggat'?></span>
      </a>
      <?php endforeach;?>
    </div>
  </div>
  <?php endforeach;?>
</div>
<?php endif;?>
<p class="muted">Total <?=e(count($rows))?> tenggat pada bulan ini. Waktu ditampilkan dalam WIB.</p>
</section>
<?php footer_html();
