<?php
declare(strict_types=1);
require_once __DIR__.'/database.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    $sessionPath = session_save_path();
    if ($sessionPath === '' || !is_writable($sessionPath)) session_save_path(sys_get_temp_dir());
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
set_exception_handler(function (Throwable $e): void {
    http_response_code(500);
    $message = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan saat memproses halaman. Periksa konfigurasi dan ketersediaan database PostgreSQL.';
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>SIM-Tugas · Perlu konfigurasi</title><link rel="stylesheet" href="assets/style.css"><main class="wrap"><section class="card"><h1>SIM-Tugas belum siap</h1><div class="alert">'.htmlspecialchars($message, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8').'</div><p>Atur database dan jalankan berkas SQL sesuai README.md.</p><a href="login.php">Kembali ke login</a></section></main></html>';
});
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function user(): ?array { return $_SESSION['user'] ?? null; }
function need_login(): void { if (!user()) { header('Location: login.php'); exit; } if (!empty(user()['wajib_ganti_password']) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'profil.php' && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'logout.php') { header('Location: profil.php?ganti=1'); exit; } }
function role_guard(array $roles): void { need_login(); if (!in_array(user()['jenis_pengguna'],$roles,true)) { http_response_code(403); exit('Akses tidak diizinkan.'); } }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) { http_response_code(400); exit('Sesi formulir kedaluwarsa. Muat ulang halaman.'); /* 419 tidak dikenal Apache dan berubah jadi 500 */ } }
function go(string $url): never { header('Location: '.$url); exit; }
function login_throttle(PDO $pdo, string $email): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = $email.'|'.$ip;
    $now = time();
    if (!isset($_SESSION['login_fail'][$key])) $_SESSION['login_fail'][$key] = [];
    $_SESSION['login_fail'][$key] = array_filter($_SESSION['login_fail'][$key], fn($t)=>$now-$t<300);
    if (count($_SESSION['login_fail'][$key]) >= 5) throw new RuntimeException('Terlalu banyak percobaan gagal. Silakan coba lagi dalam 5 menit.');
    // Batas per akun yang tidak bisa diakali dengan menghapus cookie: kegagalan
    // sudah tercatat sebagai 'login_gagal' di log aktivitas (pk = username).
    if ($email !== '') {
        $s = $pdo->prepare("SELECT COUNT(*) FROM public.aktivitas WHERE aksi='login_gagal' AND lower(pk)=lower(:u) AND dibuat > CURRENT_TIMESTAMP - INTERVAL '10 minutes'");
        $s->execute(['u' => $email]);
        if ((int)$s->fetchColumn() >= 10) throw new RuntimeException('Terlalu banyak percobaan gagal untuk akun ini. Silakan coba lagi dalam 10 menit.');
    }
}
function tautan_aman(?string $url): bool { return is_string($url) && preg_match('~^https?://[^\s]+$~i', trim($url)) === 1; }
/** Apakah pengguna adalah Komti (satu-satunya pemegang wewenang PJ). */
function is_komti(?array $u = null): bool {
    $u = $u ?? user();
    if (!$u || $u['jenis_pengguna'] !== 'pj') return false;
    static $cache = [];
    $id = (int)$u['id_pengguna'];
    if (!array_key_exists($id, $cache)) {
        $s = db()->prepare('SELECT komti FROM pj_matakuliah WHERE id_pengguna=:id');
        $s->execute(['id' => $id]);
        $cache[$id] = (bool)$s->fetchColumn();
    }
    return $cache[$id];
}
/** NIM pengguna bila punya profil mahasiswa. */
function nim_pengguna(?array $u = null): ?string {
    $u = $u ?? user();
    if (!$u) return null;
    $s = db()->prepare('SELECT nim FROM mahasiswa WHERE id_pengguna=:id');
    $s->execute(['id' => $u['id_pengguna']]);
    $nim = $s->fetchColumn();
    return $nim === false ? null : (string)$nim;
}
/** Komti memegang wewenang PJ sekaligus tetap bisa memakai fitur mahasiswa. */
function boleh_fitur_mahasiswa(?array $u = null): bool {
    $u = $u ?? user();
    if (!$u) return false;
    if ($u['jenis_pengguna'] === 'mahasiswa') return true;
    return is_komti($u) && nim_pengguna($u) !== null;
}
function need_fitur_mahasiswa(): void { need_login(); if (!boleh_fitur_mahasiswa()) { http_response_code(403); exit('Akses tidak diizinkan.'); } }
/** Label peran yang ditampilkan di antarmuka. */
function role_label(?array $u = null): string {
    $u = $u ?? user();
    if (!$u) return '';
    if ($u['jenis_pengguna'] === 'pj') return is_komti($u) ? 'Komti' : 'PJ Mata Kuliah';
    return ucfirst($u['jenis_pengguna']);
}
function waktu_input(string $raw, string $label): string {
    $raw = trim($raw);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $raw)) throw new RuntimeException($label.' tidak valid. Gunakan pemilih tanggal dan waktu.');
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', substr($raw, 0, 16), new DateTimeZone('Asia/Jakarta'));
    $err = DateTimeImmutable::getLastErrors();
    $strict = $dt && ($err === false || ($err['warning_count'] === 0 && $err['error_count'] === 0)) && $dt->format('Y-m-d\TH:i') === substr($raw, 0, 16);
    if (!$strict) throw new RuntimeException($label.' tidak valid.');
    return $dt->format('Y-m-d H:i:s').' Asia/Jakarta';
}
/** Ganti singkatan bulan Inggris (format 'M') dengan singkatan Indonesia. */
function bulan_id(string $teks): string { return strtr($teks, ['May'=>'Mei','Aug'=>'Agu','Oct'=>'Okt','Dec'=>'Des']); }
function waktu_wib(?string $nilai, string $format = 'd M Y, H:i'): string {
    if ($nilai === null || trim($nilai) === '') return '—';
    try { $dt = new DateTimeImmutable($nilai); } catch (Throwable $e) { return (string)$nilai; }
    return bulan_id($dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format($format)).' WIB';
}
/**
 * Label singkat jarak ke tenggat, mis. "Sisa 5 jam" atau "Lewat 3 jam lalu".
 * Mengembalikan [teks, kelas badge]. Menggantikan "Terlewat 0 hari" dan
 * "masih 1 hari" (padahal tinggal beberapa jam).
 */
function label_tenggat(string $tenggat): array {
    $selisih = strtotime($tenggat) - time();
    if ($selisih >= 0) {
        if ($selisih < 3600) return ['Sisa '.max(1, intdiv($selisih, 60)).' menit', 'warning'];
        if ($selisih < 86400) return ['Sisa '.intdiv($selisih, 3600).' jam', 'warning'];
        $hari = intdiv($selisih, 86400);
        return ['Sisa '.$hari.' hari', $hari <= 2 ? 'warning' : ''];
    }
    $lewat = -$selisih;
    if ($lewat < 3600) return ['Lewat '.max(1, intdiv($lewat, 60)).' menit lalu', 'danger'];
    if ($lewat < 86400) return ['Lewat '.intdiv($lewat, 3600).' jam lalu', 'danger'];
    return ['Lewat '.intdiv($lewat, 86400).' hari', ''];
}
function badge_tenggat(string $tenggat): string {
    [$teks, $kelas] = label_tenggat($tenggat);
    return '<span class="badge'.($kelas !== '' ? ' '.$kelas : '').'">'.e($teks).'</span>';
}
/** Jumlah seluruh mahasiswa (penyebut progres "x/71 lapor"). */
function jumlah_mahasiswa(PDO $pdo): int {
    static $n = null;
    if ($n === null) { $s = $pdo->prepare('SELECT COUNT(*) FROM mahasiswa'); $s->execute(); $n = (int)$s->fetchColumn(); }
    return $n;
}
function csv_aman(?string $nilai): string {
    $s = (string)$nilai;
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) return "'".$s;
    return $s;
}
function jumlah_pertanyaan_belum(PDO $pdo, string $role, int $idPengguna): int {
    if ($role === 'mahasiswa') {
        $sql = 'SELECT COUNT(*) FROM pertanyaan p JOIN mahasiswa m ON m.nim=p.nim WHERE m.id_pengguna=:uid AND p.jawaban IS NULL';
    } elseif ($role === 'pj') {
        $sql = 'SELECT COUNT(*) FROM pertanyaan p JOIN matakuliah mk ON mk.kode_mk=p.kode_mk JOIN pj_matakuliah pj ON pj.id_pj=mk.id_pj WHERE pj.id_pengguna=:uid AND p.jawaban IS NULL';
    } else {
        $sql = 'SELECT COUNT(*) FROM pertanyaan WHERE jawaban IS NULL';
    }
    $s = $pdo->prepare($sql);
    if ($role === 'koordinator') $s->execute(); else $s->execute(['uid'=>$idPengguna]);
    return (int)$s->fetchColumn();
}
function aktifkan_audit(PDO $pdo): void { $s=$pdo->prepare('CREATE TABLE IF NOT EXISTS public.aktivitas (id_aktivitas BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY, id_pengguna BIGINT, aksi TEXT NOT NULL, tabel TEXT, pk TEXT, rincian TEXT, dibuat TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP)'); $s->execute(); }
function catat_aktivitas(PDO $pdo, ?array $u, string $aksi, ?string $tabel=null, ?string $pk=null, string $rincian=''): void { $s=$pdo->prepare('INSERT INTO public.aktivitas(id_pengguna,aksi,"tabel",pk,rincian) VALUES(:uid,:aksi,:tabel,:pk,:rincian)'); $s->execute(['uid'=>$u['id_pengguna']??null,'aksi'=>$aksi,'tabel'=>$tabel,'pk'=>$pk,'rincian'=>$rincian]); }
function kirim_pengingat_jatuh_tempo(PDO $pdo): void {
    static $sudah=false; if($sudah) return; $sudah=true;
    try {
        $s=$pdo->prepare("INSERT INTO pengirimanpengingat(kode_mk,nomor_tugas,id_pengingat,nim,waktu_terkirim_aktual,status_pengiriman) SELECT r.kode_mk,r.nomor_tugas,r.id_pengingat,m.nim,r.waktu_kirim_terjadwal,'terkirim' FROM pengingat r CROSS JOIN mahasiswa m WHERE r.waktu_kirim_terjadwal <= CURRENT_TIMESTAMP ON CONFLICT (kode_mk,nomor_tugas,id_pengingat,nim) DO NOTHING");
        $s->execute();
    } catch (Throwable $e) { error_log('SIM-Tugas pengingat: '.$e->getMessage()); }
}
function notifikasi(PDO $pdo, array $u): array {
    $out=[]; $role=$u['jenis_pengguna'];
    if($role==='mahasiswa') {
        // Hanya tugas yang tenggatnya dalam 24 jam ke depan dan belum dilaporkan.
        // Versi lama ikut menghitung semua tugas yang sudah lewat, sehingga angkanya
        // tidak pernah turun dan peringatannya berubah jadi kebisingan permanen.
        $s=$pdo->prepare("SELECT COUNT(*) FROM tugas t LEFT JOIN konfirmasipengumpulan k ON k.kode_mk=t.kode_mk AND k.nomor_tugas=t.nomor_tugas AND k.nim=(SELECT m.nim FROM mahasiswa m WHERE m.id_pengguna=:uid) WHERE t.tenggat_waktu >= CURRENT_TIMESTAMP AND t.tenggat_waktu < CURRENT_TIMESTAMP + INTERVAL '24 hours' AND k.nim IS NULL"); $s->execute(['uid'=>$u['id_pengguna']]); $n=(int)$s->fetchColumn(); if($n)$out[]=['teks'=>"$n tugas bertenggat dalam 24 jam dan belum Anda laporkan",'link'=>'dashboard.php?status=belum&waktu=datang','level'=>'warning'];
        $s=$pdo->prepare("SELECT x.kode_mk,x.nomor_tugas,x.id_pengingat,r.isi_pesan_template,r.waktu_kirim_terjadwal FROM pengirimanpengingat x JOIN pengingat r ON r.kode_mk=x.kode_mk AND r.nomor_tugas=x.nomor_tugas AND r.id_pengingat=x.id_pengingat WHERE x.nim=(SELECT m.nim FROM mahasiswa m WHERE m.id_pengguna=:uid) AND x.status_pengiriman='terkirim' AND x.waktu_terkirim_aktual > CURRENT_TIMESTAMP - INTERVAL '7 days' ORDER BY x.waktu_terkirim_aktual DESC LIMIT 6"); $s->execute(['uid'=>$u['id_pengguna']]); foreach($s->fetchAll() as $rp) $out[]=['teks'=>$rp['isi_pesan_template'],'link'=>task_url($rp['kode_mk'],(int)$rp['nomor_tugas']),'level'=>'info'];
        $s=$pdo->prepare("SELECT COUNT(*) FROM konfirmasipengumpulan k JOIN mahasiswa m ON m.nim=k.nim WHERE m.id_pengguna=:uid AND k.status_pengumpulan='terverifikasi'"); $s->execute(['uid'=>$u['id_pengguna']]); $n=(int)$s->fetchColumn(); if($n)$out[]=['teks'=>"$n pengumpulan telah terverifikasi",'link'=>'dashboard.php?status=terverifikasi','level'=>'success'];
        $n=jumlah_pertanyaan_belum($pdo, $role, (int)$u['id_pengguna']); if($n)$out[]=['teks'=>"$n pertanyaan belum dijawab",'link'=>'dashboard.php#pertanyaan','level'=>'info'];
    } elseif($role==='pj') {
        $n=jumlah_pertanyaan_belum($pdo, $role, (int)$u['id_pengguna']); if($n)$out[]=['teks'=>"$n pertanyaan belum dijawab",'link'=>'dashboard.php#pertanyaan','level'=>'info'];
        $s=$pdo->prepare("SELECT COUNT(*) FROM konfirmasipengumpulan k JOIN matakuliah m ON m.kode_mk=k.kode_mk JOIN pj_matakuliah pj ON pj.id_pj=m.id_pj WHERE pj.id_pengguna=:uid AND k.status_pengumpulan='menunggu'");$s->execute(['uid'=>$u['id_pengguna']]);$n=(int)$s->fetchColumn();if($n)$out[]=['teks'=>"$n pengumpulan menunggu verifikasi",'link'=>'dashboard.php?status=menunggu','level'=>'warning'];
        // "n pengumpulan telah terverifikasi" dihapus untuk Komti: angkanya hanya naik
        // dan bukan sesuatu yang perlu ditindaklanjuti, jadi lonceng tidak pernah bersih.
    } elseif($role==='koordinator') {
        $s=$pdo->prepare("SELECT (SELECT COUNT(*) FROM tugas) AS tugas,(SELECT COUNT(*) FROM konfirmasipengumpulan WHERE status_pengumpulan='menunggu') AS menunggu");$s->execute();$r=$s->fetch();$unanswered=jumlah_pertanyaan_belum($pdo, $role, (int)$u['id_pengguna']);$out[]=['teks'=>"Lintasan: {$r['tugas']} tugas, {$unanswered} pertanyaan belum dijawab, {$r['menunggu']} menunggu verifikasi",'link'=>'dashboard.php','level'=>'info'];
    }
    return $out;
}
function notification_menu_html(array $notifications): string {
    ob_start(); ?><details class="notification-menu"><summary aria-label="Notifikasi"><svg class="bell" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg><span class="notif-label">Notifikasi</span><?php if(count($notifications)):?><span class="notif-count"><?=count($notifications)?></span><?php endif?></summary><div class="notification-list"><div class="notification-head">Notifikasi<?php if(count($notifications)):?> <span class="muted"><?=count($notifications)?> baru</span><?php endif?></div><?php if(!$notifications):?><p class="notification-empty">Tidak ada notifikasi.</p><?php else:foreach($notifications as $notification):?><a class="notification-item <?=e($notification['level'])?>" href="<?=e($notification['link'])?>"><span class="notif-dot" aria-hidden="true"></span><span class="notif-text"><?=e($notification['teks'])?></span></a><?php endforeach;endif?></div></details><?php return (string)ob_get_clean();
}
function header_html(string $title): void {
    $u=user();
    $notifications=$u?notifikasi(db(),$u):[];
    if(!headers_sent()){header('X-Content-Type-Options: nosniff',true);header('X-Frame-Options: SAMEORIGIN',true);header('Referrer-Policy: same-origin',true);}
    $script=basename($_SERVER['SCRIPT_NAME']??'');
    $komti=$u?is_komti($u):false; $sayaAktif=$komti&&$script==='dashboard.php'&&($_GET['saya']??'')==='1';
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#fbfbfa"><title><?=e($title)?> · SIM-Tugas</title><link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/notion.css"></head><body class="nb<?=$u?'':' nb-guest'?>">
<?php if($u): ?><div class="nb-shell"><aside class="nb-sidebar" id="sidebar" aria-label="Navigasi utama"><div class="nb-side-head"><a class="nb-brand" href="dashboard.php"><span class="nb-brand-mark">S</span>SIM-Tugas</a><button class="nb-icon-btn nb-side-close" type="button" aria-label="Tutup menu" data-sidebar-close><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div><nav class="nb-nav"><p class="nb-nav-label">Ruang kerja</p><a class="nb-nav-item<?=$script==='dashboard.php'&&!$sayaAktif?' is-active':''?>" href="dashboard.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a><?php if($komti):?><a class="nb-nav-item<?=$sayaAktif?' is-active':''?>" href="dashboard.php?saya=1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l2.5 2.5L16 9"/><rect x="3.5" y="3.5" width="17" height="17" rx="2"/></svg>Tugas saya</a><?php endif?><a class="nb-nav-item<?=$script==='kalender.php'?' is-active':''?>" href="kalender.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M8 2.5v4M16 2.5v4M3 10.5h18"/></svg>Kalender</a><?php if($komti):?><a class="nb-nav-item<?=$script==='matakuliah.php'?' is-active':''?>" href="matakuliah.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5z"/><path d="M13 4h5.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H13z"/></svg>Mata kuliah</a><a class="nb-nav-item<?=$script==='digest.php'?' is-active':''?>" href="digest.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-12.6 7.4L3 20.5l1.6-5.2A8.5 8.5 0 1 1 21 11.5z"/></svg>Kirim ke grup WA</a><?php endif?><?php if($u['jenis_pengguna']==='koordinator'):?><a class="nb-nav-item<?=$script==='audit.php'?' is-active':''?>" href="audit.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>Audit</a><?php endif?><p class="nb-nav-label">Akun</p><a class="nb-nav-item<?=$script==='profil.php'?' is-active':''?>" href="profil.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>Profil</a><a class="nb-nav-item" href="logout.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 12H4M10 7l-5 5 5 5"/><path d="M13 4h6v16h-6"/></svg>Keluar</a></nav><div class="nb-side-foot"><div class="nb-user"><span class="nb-avatar" aria-hidden="true"><?=e(strtoupper(mb_substr($u['nama'],0,1)))?></span><span class="nb-user-meta"><b><?=e($u['nama'])?></b><small><?=e(role_label($u))?></small></span></div></div></aside><div class="nb-overlay" data-sidebar-close></div><div class="nb-main"><header class="nb-topbar"><button class="nb-icon-btn nb-menu-btn" type="button" aria-label="Buka menu" data-sidebar-open><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button><nav class="nb-crumb" aria-label="Breadcrumb"><a href="dashboard.php">SIM-Tugas</a><span class="nb-crumb-sep">/</span><span class="nb-crumb-current"><?=e($title)?></span></nav><div class="nb-top-actions"><?=notification_menu_html($notifications)?></div></header><main class="nb-content">
<?php else: ?><main class="nb-content nb-content-auth">
<?php endif; }
function footer_html(): void {
    if(user()): ?></main><footer class="nb-footer">SIM-Tugas · Sistem Informasi Tugas Mahasiswa</footer></div></div><?php else: ?></main><?php endif; ?><script>document.addEventListener('click',function(ev){if(ev.target.closest('[data-sidebar-open]')){document.body.classList.add('nb-side-open');return;}if(ev.target.closest('[data-sidebar-close]')){document.body.classList.remove('nb-side-open');}});document.addEventListener('keydown',function(ev){if(ev.key==='Escape')document.body.classList.remove('nb-side-open');});</script></body></html><?php }
function task_url(string $mk,int $n): string { return 'detail_tugas.php?mk='.rawurlencode($mk).'&n='.$n; }
function proof_html(string $path): void { if(!str_starts_with($path,'uploads/')): ?><p>Bukti tersimpan pada tautan eksternal lama: <?php if(tautan_aman($path)):?><a href="<?=e($path)?>" target="_blank" rel="noopener noreferrer">Buka bukti</a><?php else:?><code><?=e($path)?></code> <span class="muted">(tautan tidak valid)</span><?php endif?></p><?php return; endif; $url='file.php?f='.rawurlencode($path); $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION)); ?><div class="card"><h3>Pratinjau bukti</h3><?php if($ext==='pdf'):?><iframe src="<?=e($url)?>" title="Pratinjau PDF" style="width:100%;height:480px;border:1px solid #ccd6e2;border-radius:7px"></iframe><?php elseif(in_array($ext,['jpg','jpeg','png'],true)):?><img src="<?=e($url)?>" alt="Bukti pengumpulan" style="display:block;max-width:100%;height:auto"><?php else:?><p>Dokumen DOC/DOCX tidak dapat dipratinjau.</p><?php endif?><p><a href="<?=e($url)?>" target="_blank" rel="noopener">Buka di tab baru</a> · <a href="<?=e($url)?>" download>Unduh</a></p></div><?php }
