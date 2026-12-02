<?php
require_once __DIR__.'/app.php';need_login();$u=user();$relative=$_GET['f']??'';
if(!is_string($relative)||str_contains($relative,'..')||str_contains($relative,"\\")||str_starts_with($relative,'/')||!preg_match('~^uploads/[A-Za-z0-9_-]+\.(?:pdf|doc|docx|jpg|jpeg|png)$~i',$relative)){http_response_code(400);exit('Path file tidak valid.');}
$base=__DIR__.'/uploads';$candidate=__DIR__.'/'.$relative;if(is_link($base)||is_link($candidate)){http_response_code(403);exit('Akses file tidak diizinkan.');}
$realBase=realpath($base);$realFile=realpath($candidate);if(!$realBase||!$realFile||dirname($realFile)!==$realBase||!is_file($realFile)){http_response_code(404);exit('File tidak ditemukan.');}
$pdo=db();$sql='SELECT 1 FROM konfirmasipengumpulan k JOIN matakuliah mk ON mk.kode_mk=k.kode_mk';$params=['file'=>$relative];
// Komti (peran pj) juga punya NIM, jadi cek peran pj lebih dulu: boleh melihat bukti
// di mata kuliah yang dikelolanya, ditambah bukti miliknya sendiri (mode pribadi).
if($u['jenis_pengguna']==='pj'){$sql.=' JOIN pj_matakuliah pj ON pj.id_pj=mk.id_pj WHERE k.bukti_file=:file AND (pj.id_pengguna=:uid OR k.nim=(SELECT m.nim FROM mahasiswa m WHERE m.id_pengguna=:uid2))';$params['uid']=$u['id_pengguna'];$params['uid2']=$u['id_pengguna'];}
elseif(boleh_fitur_mahasiswa($u)){$sql.=' JOIN mahasiswa m ON m.nim=k.nim WHERE m.id_pengguna=:uid AND k.bukti_file=:file';$params['uid']=$u['id_pengguna'];}
else{$sql.=' WHERE k.bukti_file=:file';}
$s=$pdo->prepare($sql);$s->execute($params);if(!$s->fetchColumn()){http_response_code(403);exit('Akses bukti tidak diizinkan.');}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($realFile)?:'application/octet-stream';$name=basename($realFile);header('Content-Type: '.$mime);header('Content-Disposition: inline; filename="'.$name.'"');header('X-Content-Type-Options: nosniff');header('Content-Length: '.filesize($realFile));readfile($realFile);
