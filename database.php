<?php
declare(strict_types=1);
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!extension_loaded('pdo_pgsql')) throw new RuntimeException('Ekstensi PHP pdo_pgsql belum aktif. Aktifkan/install ekstensi tersebut.');
    $local = __DIR__ . '/config.local.php';
    $cfg = is_file($local) ? require $local : require __DIR__ . '/config.example.php';
    foreach (['host'=>'DB_HOST','port'=>'DB_PORT','dbname'=>'DB_NAME','user'=>'DB_USER'] as $key=>$envKey) {
        $env = getenv($envKey); if ($env !== false && $env !== '') $cfg[$key] = $env;
    }
    $pass = getenv('DB_PASS'); if ($pass !== false) $cfg['password'] = $pass;
    $sp = getenv('DB_SEARCH_PATH'); if ($sp !== false && $sp !== '') $cfg['search_path'] = $sp;
    if (!$cfg['dbname'] || !$cfg['user']) throw new RuntimeException('Konfigurasi database belum lengkap. Salin config.example.php menjadi config.local.php atau atur DB_NAME dan DB_USER.');
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $cfg['host'], $cfg['port'], $cfg['dbname']);
    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['password'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    } catch (PDOException $e) {
        throw new RuntimeException('Tidak dapat terhubung ke PostgreSQL. Pastikan server aktif, database tersedia, dan konfigurasi DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS benar.');
    }
    $stmt = $pdo->prepare('SET search_path TO ' . implode(', ', array_map(fn($s) => '"' . str_replace('"','',trim($s)) . '"', explode(',', $cfg['search_path'] ?? 'sim_tugas,public')))); $stmt->execute();
    return $pdo;
}
