<?php
require_once __DIR__.'/app.php';
if(user()) go('dashboard.php'); $error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    try {
        $pdo = db();
        login_throttle($pdo, $username);
        $q = $pdo->prepare('SELECT u.id_pengguna,u.nama,u.email,u.jenis_pengguna,u.password_hash,u.wajib_ganti_password FROM pengguna u LEFT JOIN mahasiswa m ON m.id_pengguna=u.id_pengguna WHERE lower(u.email)=lower(:username) OR m.nim=:nim');
        $q->execute(['username'=>$username,'nim'=>$username]);
        $u = $q->fetch();
        if ($u && $u['password_hash'] && password_verify($password, $u['password_hash'])) {
            session_regenerate_id(true);
            unset($u['password_hash']);
            $u['wajib_ganti_password'] = (bool)($u['wajib_ganti_password'] ?? false);
            $_SESSION['user'] = $u;
            unset($_SESSION['login_fail']);
            catat_aktivitas($pdo, $u, 'login', null, null, 'Login berhasil');
            if ($u['wajib_ganti_password']) go('profil.php?ganti=1');
            go('dashboard.php');
        }
        $key = $username.'|'.($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $_SESSION['login_fail'][$key][] = time();
        catat_aktivitas($pdo, null, 'login_gagal', 'pengguna', $username, 'Percobaan login gagal');
        $error = 'Username atau password tidak cocok.';
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        $error = 'Database belum siap. Periksa config.local.php, jalankan schema.sql, migration_password.sql dan seed.sql.';
    }
}
header_html('Masuk'); ?><section class="login card"><h1>Masuk ke SIM-Tugas</h1><p>Gunakan akun pengguna yang terdaftar.</p><?php if($error):?><div class="alert"><?=e($error)?></div><?php endif ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label>Username<input type="text" name="username" required autocomplete="username" autocapitalize="none" spellcheck="false"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button>Masuk</button></form></section><?php footer_html();