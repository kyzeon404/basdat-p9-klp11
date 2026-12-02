<?php
declare(strict_types=1);
/**
 * sync_class.php — Sinkronisasi tugas dari IPB Class (Moodle) ke SIM-Tugas.
 *
 * Sumber data: URL "Export calendar" Moodle (berisi authtoken permanen, hanya baca).
 * Contoh: https://class.ipb.ac.id/calendar/export_execute.php?userid=...&authtoken=...&preset_what=all&preset_time=recentupcoming
 *
 * Pemakaian (dari host):
 *   docker compose exec -T web php /var/www/html/sync_class.php
 *   docker compose exec -T web php /var/www/html/sync_class.php --dry-run
 *
 * Opsi:
 *   --dry-run        tampilkan rencana tanpa menulis apa pun ke database
 *   --include-past   ikut ambil event yang tenggatnya sudah lewat
 *
 * Sifat: idempoten. Event Moodle dikenali lewat id_moodle_event (UID kalender),
 * jadi menjalankan skrip berulang tidak membuat tugas ganda; tenggat/judul yang
 * berubah di IPB Class akan diperbarui.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("sync_class.php hanya bisa dijalankan dari CLI.\n");
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/class_links.php';

$dryRun      = in_array('--dry-run', $argv, true);
$includePast = in_array('--include-past', $argv, true);

/* ---------------------------------------------------------------- konfigurasi */

$localCfg = is_file(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];
$icalUrl  = getenv('CLASS_ICAL_URL') ?: (string)($localCfg['class_ical_url'] ?? '');

if ($icalUrl === '' || !preg_match('~^https?://~i', $icalUrl)) {
    fwrite(STDERR, "CLASS_ICAL_URL belum diatur.\n"
        . "Ambil URL di IPB Class: Calendar > Import or export calendars > Export > Get calendar URL,\n"
        . "lalu set variabel lingkungan CLASS_ICAL_URL (atau kunci 'class_ical_url' di config.local.php).\n");
    exit(1);
}

/* ------------------------------------------------------------------ pengambilan */

/**
 * Ambil feed ICS dengan beberapa percobaan.
 * Jaringan ke class.ipb.ac.id kadang menutup koneksi pertama (TLS handshake
 * gagal / respons 0 byte) lalu normal lagi beberapa detik kemudian, jadi satu
 * percobaan tunggal membuat sinkron 15 menitan sesekali gagal tanpa sebab nyata.
 */
function fetch_ics(string $url, int $attempts = 4, array &$log = []): ?string
{
    for ($i = 1; $i <= $attempts; $i++) {
        $ctx = stream_context_create([
            'http' => [
                'timeout'       => 30,
                'user_agent'    => 'SIM-Tugas-ClassSync/1.0',
                'ignore_errors' => true,
                'header'        => "Connection: close\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $t0  = microtime(true);
        $raw = @file_get_contents($url, false, $ctx);
        $ms  = (int)round((microtime(true) - $t0) * 1000);
        $status = '(tanpa respons)';
        if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', $http_response_header[0], $m)) {
            $status = $m[1];
        }

        if ($raw !== false && str_contains($raw, 'BEGIN:VEVENT')) {
            $log[] = "percobaan {$i}: OK ({$status}, " . strlen($raw) . " byte, {$ms} ms)";
            return $raw;
        }
        $why = $raw === false ? 'gagal koneksi' : 'respons tanpa VEVENT (' . strlen($raw) . ' byte)';
        $log[] = "percobaan {$i}: {$why}, status {$status}, {$ms} ms";
        if ($i < $attempts) {
            sleep(min(2 ** ($i - 1), 8));
        }
    }
    return null;
}

$fetchLog = [];
$ics = fetch_ics($icalUrl, 4, $fetchLog);

if ($ics === null) {
    fwrite(STDERR, "Gagal mengambil feed kalender IPB Class setelah 4 percobaan (URL salah, token kedaluwarsa, atau jaringan bermasalah).\n");
    foreach ($fetchLog as $line) {
        fwrite(STDERR, "  {$line}\n");
    }
    exit(1);
}

/* --------------------------------------------------------------------- parsing */

/** Buka lipatan baris iCalendar (RFC 5545: baris lanjutan diawali spasi/tab). */
function ics_unfold(string $raw): string
{
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    return preg_replace('/\n[ \t]/', '', $raw) ?? $raw;
}

/** Ambil nilai properti (nama tunggal) dari blok VEVENT. */
function ics_prop(string $block, string $name): ?string
{
    if (preg_match('/^' . preg_quote($name, '/') . '(?:;[^:]*)?:(.*)$/mi', $block, $m)) {
        return trim($m[1]);
    }
    return null;
}

/** Terjemahkan nilai teks iCalendar (escape \, \; \n). */
function ics_text(?string $value): string
{
    if ($value === null) return '';
    return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $value);
}

/** Parse DTSTART menjadi DateTimeImmutable UTC (Moodle menulis ...Z). */
function ics_date(string $block): ?DateTimeImmutable
{
    if (!preg_match('/^DTSTART(?:;[^:]*)?:(\d{8}T\d{6}Z?|\d{8})$/mi', $block, $m)) return null;
    $raw = $m[1];
    $fmt = strlen($raw) === 8 ? 'Ymd' : 'Ymd\THis';
    $dt  = DateTimeImmutable::createFromFormat($fmt, rtrim($raw, 'Z'), new DateTimeZone('UTC'));
    return $dt ?: null;
}

/** Buang akhiran status Moodle dari judul event. */
function clean_title(string $summary): string
{
    $title = preg_replace('/\s*\((due date|due|closed?)\)\s*$/i', '', $summary) ?? $summary;
    $title = preg_replace('/\s+(is due|closes|closed|opens|open)\s*$/i', '', $title) ?? $title;
    $title = trim(preg_replace('/\s+/', ' ', $title) ?? $title);
    return $title !== '' ? $title : trim($summary);
}

$WIB = new DateTimeZone('Asia/Jakarta');
$now = new DateTimeImmutable('now', $WIB);

$blocks = [];
if (preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', ics_unfold($ics), $mm)) {
    $blocks = $mm[1];
}

$events = [];
$skipOpens = 0;
$skipPast  = 0;
$skipBad   = 0;

foreach ($blocks as $block) {
    $uid     = ics_prop($block, 'UID');
    $summary = ics_text(ics_prop($block, 'SUMMARY'));
    $course  = ics_text(ics_prop($block, 'CATEGORIES'));
    $start   = ics_date($block);

    if ($uid === null || $summary === '' || $course === '' || $start === null) { $skipBad++; continue; }

    // Event "opens" hanya menandai dibukanya aktivitas, bukan tenggat.
    if (preg_match('/\bopens?\s*$/i', $summary)) { $skipOpens++; continue; }

    $due = $start->setTimezone($WIB);
    if (!$includePast && $due < $now) { $skipPast++; continue; }

    // UID Moodle berbentuk "<id_event>@class.ipb.ac.id".
    $eventId = preg_match('/^(\d+)@/', $uid, $m) ? (int)$m[1] : null;
    if ($eventId === null) { $skipBad++; continue; }

    $events[] = [
        'id_moodle_event' => $eventId,
        'kode_mk'         => strtoupper(trim($course)),
        'jenis_tugas'     => clean_title($summary),
        'tenggat'         => $due,
        'tempat'          => class_course_url(strtoupper(trim($course))),
    ];
}

/* ------------------------------------------------------------------- database */

$pdo = db();

$courses = [];
foreach ($pdo->query('SELECT kode_mk FROM matakuliah') as $row) {
    $courses[strtoupper($row['kode_mk'])] = true;
}

$existing = [];
foreach ($pdo->query('SELECT id_moodle_event, kode_mk, nomor_tugas, jenis_tugas, tenggat_waktu FROM tugas WHERE id_moodle_event IS NOT NULL') as $row) {
    $existing[(int)$row['id_moodle_event']] = $row;
}

$ins = 0; $upd = 0; $same = 0; $skippedCourse = [];

if (!$dryRun) {
    $pdo->beginTransaction();
}

try {
    $stmtFind = $pdo->prepare('SELECT kode_mk, nomor_tugas, jenis_tugas, tenggat_waktu FROM tugas WHERE id_moodle_event = :eid');
    $stmtNext = $pdo->prepare('SELECT COALESCE(MAX(nomor_tugas), 0) + 1 FROM tugas WHERE kode_mk = :mk');
    $stmtIns  = $pdo->prepare('INSERT INTO tugas (kode_mk, nomor_tugas, jenis_tugas, tempat_pengumpulan, tenggat_waktu, id_moodle_event, sumber)
                               VALUES (:mk, :n, :jenis, :tempat, :tenggat, :eid, \'class\')');
    $stmtUpd  = $pdo->prepare('UPDATE tugas SET jenis_tugas = :jenis, tenggat_waktu = :tenggat, tempat_pengumpulan = :tempat
                               WHERE id_moodle_event = :eid');
    $stmtRem  = $pdo->prepare('INSERT INTO pengingat (kode_mk, nomor_tugas, id_pengingat, waktu_kirim_terjadwal, isi_pesan_template)
                               VALUES (:mk, :n, :rid, :waktu, :pesan)');

    foreach ($events as $ev) {
        if (!isset($courses[$ev['kode_mk']])) {
            $skippedCourse[$ev['kode_mk']] = ($skippedCourse[$ev['kode_mk']] ?? 0) + 1;
            continue;
        }

        $stmtFind->execute(['eid' => $ev['id_moodle_event']]);
        $row = $stmtFind->fetch();

        if ($row) {
            $sameDeadline = (new DateTimeImmutable($row['tenggat_waktu']))->setTimezone($WIB)->format('Y-m-d H:i')
                          === $ev['tenggat']->format('Y-m-d H:i');
            if ($sameDeadline && $row['jenis_tugas'] === $ev['jenis_tugas']) { $same++; continue; }
            if (!$dryRun) {
                $stmtUpd->execute([
                    'jenis'   => $ev['jenis_tugas'],
                    'tenggat' => $ev['tenggat']->format('Y-m-d H:i:sP'),
                    'tempat'  => $ev['tempat'],
                    'eid'     => $ev['id_moodle_event'],
                ]);
            }
            $upd++;
            continue;
        }

        $stmtNext->execute(['mk' => $ev['kode_mk']]);
        $nomor = (int)$stmtNext->fetchColumn();

        if (!$dryRun) {
            $stmtIns->execute([
                'mk'      => $ev['kode_mk'],
                'n'       => $nomor,
                'jenis'   => $ev['jenis_tugas'],
                'tempat'  => $ev['tempat'],
                'tenggat' => $ev['tenggat']->format('Y-m-d H:i:sP'),
                'eid'     => $ev['id_moodle_event'],
            ]);

            // Pengingat bawaan: H-3 dan H-1 pukul 08:00 WIB.
            $deadline = $ev['tenggat'];
            foreach ([3 => 'Pengingat: %s (%s) ditutup %s.', 1 => 'Urgent! Besok tenggat %s (%s).'] as $days => $tpl) {
                $waktu = $deadline->modify("-{$days} day")->setTime(8, 0);
                if ($waktu <= $now) continue;
                $pesan = sprintf($tpl,
                    $ev['jenis_tugas'],
                    $ev['kode_mk'],
                    $deadline->format('d M Y H:i') . ' WIB');
                $stmtRem->execute([
                    'mk'    => $ev['kode_mk'],
                    'n'     => $nomor,
                    'rid'   => $days === 3 ? 1 : 2,
                    'waktu' => $waktu->format('Y-m-d H:i:sP'),
                    'pesan' => $pesan,
                ]);
            }
        }
        $ins++;
    }

    if (!$dryRun) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if (!$dryRun && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Sinkronisasi gagal: " . $e->getMessage() . "\n");
    exit(1);
}

/* ---------------------------------------------------------------- catat audit */

if (!$dryRun && ($ins + $upd) > 0) {
    try {
        $pdo->prepare('INSERT INTO public.aktivitas (id_pengguna, aksi, "tabel", pk, rincian) VALUES (NULL, :aksi, :tabel, :pk, :rincian)')
            ->execute([
                'aksi'    => 'sinkron_class',
                'tabel'   => 'tugas',
                'pk'      => null,
                'rincian' => sprintf('Sinkron IPB Class: %d tugas baru, %d diperbarui', $ins, $upd),
            ]);
    } catch (Throwable $e) {
        // Audit opsional: jangan gagalkan sinkronisasi.
    }
}

/* ---------------------------------------------------------------------- laporan */

printf("%sSinkron IPB Class %s\n", $dryRun ? '[DRY RUN] ' : '', $now->format('Y-m-d H:i') . ' WIB');
if (count($fetchLog) > 1) {
    printf("  feed diambil ulang    : %s\n", implode('; ', $fetchLog));
}
printf("  event dibaca        : %d\n", count($blocks));
printf("  tugas baru          : %d\n", $ins);
printf("  tugas diperbarui    : %d\n", $upd);
printf("  tidak berubah       : %d\n", $same);
printf("  dilewati (lewat)    : %d\n", $skipPast);
printf("  dilewati (opens)    : %d\n", $skipOpens);
printf("  dilewati (tidak valid): %d\n", $skipBad);
if ($skippedCourse) {
    $parts = [];
    foreach ($skippedCourse as $mk => $count) $parts[] = "{$mk} ({$count})";
    printf("  mata kuliah belum terdaftar: %s\n", implode(', ', $parts));
}

exit(($ins + $upd) > 0 ? 0 : 0);