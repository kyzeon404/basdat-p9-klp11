<?php
// digest.php — susun pesan tenggat untuk grup WhatsApp kelas (Komti).
// Tanpa API WhatsApp: tombol membuka https://wa.me/?text=... dengan teks terisi,
// lalu Komti tinggal memilih grup kelas dan menekan kirim.
require_once __DIR__.'/app.php';
require_once __DIR__.'/class_links.php';
need_login(); $u=user(); $pdo=db();
if(!is_komti($u)){http_response_code(403);exit('Akses tidak diizinkan.');}

$pilihanHari=[3,7,14];
$hari=(int)($_GET['hari']??7); if(!in_array($hari,$pilihanHari,true)) $hari=7;
$denganTautan=($_GET['tautan']??'1')!=='0';
$zone=new DateTimeZone('Asia/Jakarta');
$now=new DateTimeImmutable('now',$zone);
$hariIni=$now->setTime(0,0);
$batas=$hariIni->modify('+'.$hari.' days'); // s.d. akhir hari ke-n (hari ini dihitung hari pertama)

$s=$pdo->prepare('SELECT t.kode_mk,t.nomor_tugas,t.jenis_tugas,t.tenggat_waktu,t.tempat_pengumpulan,mk.nama_mk FROM tugas t JOIN matakuliah mk ON mk.kode_mk=t.kode_mk JOIN pj_matakuliah pj ON pj.id_pj=mk.id_pj WHERE pj.id_pengguna=:uid AND t.tenggat_waktu>=:awal AND t.tenggat_waktu<:akhir ORDER BY t.tenggat_waktu,mk.nama_mk,t.nomor_tugas');
$s->execute(['uid'=>$u['id_pengguna'],'awal'=>$now->format('Y-m-d H:i:sP'),'akhir'=>$batas->format('Y-m-d H:i:sP')]);
$rows=$s->fetchAll();

$namaHari=[1=>'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];
$namaBulan=[1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$tglId=fn(DateTimeImmutable $d)=>$namaHari[(int)$d->format('N')].', '.$d->format('j').' '.$namaBulan[(int)$d->format('n')];

$perHari=[];
foreach($rows as $r){ $d=(new DateTimeImmutable($r['tenggat_waktu']))->setTimezone($zone); $perHari[$d->format('Y-m-d')][]=['row'=>$r,'dt'=>$d]; }
$hariPadat=array_filter($perHari,fn($items)=>count($items)>=3);

$baris=[];
$baris[]='*Tenggat '.$hari.' hari ke depan*';
$baris[]='_per '.$tglId($now).' '.$now->format('Y').', pukul '.$now->format('H.i').' WIB_';
foreach($perHari as $tgl=>$items){
    $d=$items[0]['dt'];
    $selisih=(int)$hariIni->diff($d->setTime(0,0))->format('%a');
    $ket=$selisih===0?' (hari ini)':($selisih===1?' (besok)':'');
    $baris[]='';
    $baris[]='*'.$tglId($d).'*'.$ket.(count($items)>=3?' ⚠️ '.count($items).' tenggat':'');
    foreach($items as $it){
        $r=$it['row'];
        $baris[]='• '.$r['jenis_tugas'];
        $baris[]='  '.$r['nama_mk'].' · pukul '.$it['dt']->format('H.i');
        if($denganTautan) $baris[]='  '.tautan_pengumpulan($r['tempat_pengumpulan'],$r['kode_mk']);
    }
}
$baris[]='';
$baris[]='Pengumpulan tetap lewat IPB Class.';
$teks=implode("\n",$baris);
$waUrl='https://wa.me/?text='.rawurlencode($teks);

$tautanDigest=fn(array $set)=>'digest.php?'.http_build_query(array_merge(['hari'=>$hari,'tautan'=>$denganTautan?'1':'0'],$set));
header_html('Kirim ke grup WA');
?>
<div class="heading"><div><p class="eyebrow">Pesan grup kelas</p><h1>Kirim tenggat ke grup WA</h1><p>Teks disusun otomatis dari tugas yang tercatat. Tekan <b>Buka WhatsApp</b>, pilih grup kelas, lalu kirim.</p></div></div>
<section class="card">
<nav class="nb-chips" aria-label="Rentang hari"><?php foreach($pilihanHari as $h):?><a class="nb-chip<?=$h===$hari?' is-active':''?>" href="<?=e($tautanDigest(['hari'=>$h]))?>"<?=$h===$hari?' aria-current="true"':''?>><?=e($h)?> hari</a><?php endforeach?><span class="nb-chip-sep" aria-hidden="true"></span><a class="nb-chip<?=$denganTautan?' is-active':''?>" href="<?=e($tautanDigest(['tautan'=>'1']))?>">Dengan tautan</a><a class="nb-chip<?=!$denganTautan?' is-active':''?>" href="<?=e($tautanDigest(['tautan'=>'0']))?>">Tanpa tautan</a></nav>
<?php if(!$rows):?>
<p class="muted">Tidak ada tenggat dalam <?=e($hari)?> hari ke depan, jadi tidak ada yang perlu dikirim.<?php if($hari<14):?> <a href="<?=e($tautanDigest(['hari'=>14]))?>">Lihat 14 hari</a><?php endif?></p>
<?php else:?>
<p class="nb-digest-summary"><b><?=e(count($rows))?> tenggat</b> dalam <?=e($hari)?> hari<?php if($hariPadat):?> · <span class="badge warning"><?=e(count($hariPadat))?> hari padat (≥3 tenggat)</span><?php endif?></p>
<div class="nb-digest-actions"><a class="button-link button-primary" href="<?=e($waUrl)?>" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a><button type="button" class="button-secondary" data-copy="#digest-text">Salin teks</button></div>
<label class="nb-digest-label" for="digest-text">Pratinjau pesan</label>
<textarea id="digest-text" class="nb-digest-text" readonly rows="<?=e(min(28,count($baris)+1))?>"><?=e($teks)?></textarea>
<p class="muted nb-digest-note">WhatsApp tidak bisa memilih grup secara otomatis; pilih grupnya setelah aplikasi terbuka. Tanda ⚠️ menandai hari dengan tiga tenggat atau lebih.</p>
<?php endif?>
</section>
<script>document.addEventListener('click',function(ev){var b=ev.target.closest('[data-copy]');if(!b)return;var t=document.querySelector(b.getAttribute('data-copy'));if(!t)return;var ok=false;if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t.value);ok=true;}else{t.focus();t.select();try{ok=document.execCommand('copy');}catch(e){ok=false;}}b.textContent=ok?'Tersalin':'Pilih teks lalu salin manual';});</script>
<?php footer_html();
