<?php
declare(strict_types=1);

/**
 * class_links.php — Tautan IPB Class yang dijamin tidak 404.
 *
 * Data lama menyimpan alamat karangan seperti /upload/sta2211 (404 di Moodle),
 * dan sinkronisasi kalender dulu menyimpan tautan halaman hari kalender yang
 * bukan halaman pengumpulan. Semua kasus itu dialihkan ke halaman mata kuliah
 * yang nyata: https://class.ipb.ac.id/course/view.php?id=<id>.
 */

/** ID mata kuliah Moodle untuk kode mata kuliah yang dipakai SIM-Tugas. */
function class_course_id(string $kodeMk): ?int
{
    $courseIds = [
        'KEB2206' => 9677,
        'KOM2203' => 9836,
        'KOM2204' => 9837,
        'KOM2205' => 9838,
        'KOM2206' => 9839,
        'STA2202' => 7278,
        'STA2211' => 7279,
    ];

    return $courseIds[strtoupper(trim($kodeMk))] ?? null;
}

/** URL mata kuliah; kode yang belum terdaftar di peta memakai pencarian Moodle. */
function class_course_url(string $kodeMk): string
{
    $id = class_course_id($kodeMk);

    return $id !== null
        ? 'https://class.ipb.ac.id/course/view.php?id=' . $id
        : 'https://class.ipb.ac.id/course/search.php?search=' . rawurlencode(strtoupper(trim($kodeMk)));
}

/** Apakah URL tersimpan layak ditampilkan apa adanya kepada mahasiswa. */
function tautan_class_valid(?string $url): bool
{
    $url = trim((string)$url);

    if ($url === '' || !preg_match('~^https?://[^\s]+$~i', $url)) {
        return false;
    }

    // Jangan menganggap URL Moodle selain course page bisa dipakai; endpoint
    // /upload/<kode> pada data seed terbukti 404, dan event kalender bukan form.
    // Untuk domain CLASS-IPB, hanya pertahankan halaman course yang dikenal.
    if (preg_match('~^https?://class\.ipb\.ac\.id/~i', $url)) {
        foreach (['KEB2206','KOM2203','KOM2204','KOM2205','KOM2206','STA2202','STA2211'] as $kode) {
            $courseUrl = class_course_url($kode);
            if ($url === $courseUrl) return true;
        }
        return false;
    }

    return true;
}

/** Tautan pengumpulan yang aman ditampilkan: URL valid, atau halaman mata kuliah. */
function tautan_pengumpulan(?string $stored, string $kodeMk): string
{
    $url = trim((string)$stored);

    return tautan_class_valid($url) ? $url : class_course_url($kodeMk);
}

/** Label tombol yang sesuai dengan tujuan tautan. */
function label_pengumpulan(?string $stored, string $kodeMk): string
{
    $url = tautan_pengumpulan($stored, $kodeMk);

    if (preg_match('~class\.ipb\.ac\.id/course/view\.php~i', $url)) {
        return 'Buka mata kuliah ' . strtoupper(trim($kodeMk)) . ' di IPB Class';
    }

    if (preg_match('~class\.ipb\.ac\.id/mod/assign/~i', $url)) {
        return 'Buka halaman pengumpulan di IPB Class';
    }

    return 'Buka tautan pengumpulan';
}