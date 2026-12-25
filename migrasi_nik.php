<?php
/**
 * Migrasi NIK polos -> terenkripsi, untuk DATABASE LAMA yang kolom `anak.nik`-nya masih berisi NIK asli.
 * (Kalau memakai db_imunisasi_3.sql terbaru, file ini TIDAK diperlukan.)
 *
 * Jalankan dari terminal, di folder project, dengan KANCIL_KK_KEY sudah terpasang di environment:
 *   php migrasi_nik.php             -> tahap 1: tambah kolom baru, enkripsi semua NIK, verifikasi
 *   php migrasi_nik.php finalisasi  -> tahap 2: hapus kolom nik polos, pasang UNIQUE pada nik_hash
 *
 * BACKUP DATABASE DULU. Hapus file ini setelah selesai.
 */
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    die("Jalankan dari terminal.");
}

require_once __DIR__ . "/koneksi.php";
require_once __DIR__ . "/kripto_kk.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function ada_kolom(mysqli $conn, string $nama): bool
{
    $r = mysqli_query($conn, "SHOW COLUMNS FROM anak LIKE '" . mysqli_real_escape_string($conn, $nama) . "'");
    return mysqli_num_rows($r) > 0;
}

function ada_indeks(mysqli $conn, string $nama): bool
{
    $r = mysqli_query($conn, "SHOW INDEX FROM anak WHERE Key_name = '" . mysqli_real_escape_string($conn, $nama) . "'");
    return mysqli_num_rows($r) > 0;
}

// Cek semua baris: nik_cipher bisa didekripsi dan hasilnya sama dengan nik polos. Mengembalikan jumlah baris yang gagal.
function verifikasi(mysqli $conn): int
{
    $gagal = 0;
    $q = mysqli_query($conn, "SELECT id_anak, nik, nik_cipher, nik_iv, nik_tag, nik_hash FROM anak");
    while ($r = mysqli_fetch_assoc($q)) {
        if ($r["nik_cipher"] === null) {
            $gagal++;
            continue;
        }
        $p = dekripsi_nik($r["nik_cipher"], $r["nik_iv"], $r["nik_tag"], $r["id_anak"]);
        if ($p !== $r["nik"] || hash_nik($r["nik"]) !== $r["nik_hash"]) {
            $gagal++;
        }
    }
    return $gagal;
}

$tahap = $argv[1] ?? "1";

if ($tahap === "1") {
    if (!ada_kolom($conn, "nik")) {
        die("Kolom nik polos tidak ditemukan. Database ini sepertinya sudah dimigrasi.\n");
    }
    if (!ada_kolom($conn, "nik_cipher")) {
        mysqli_query($conn, "ALTER TABLE anak
            ADD nik_cipher varchar(64) NULL,
            ADD nik_iv     char(16)    NULL,
            ADD nik_tag    char(24)    NULL,
            ADD nik_hash   char(64)    NULL");
        echo "Kolom nik_cipher, nik_iv, nik_tag, nik_hash ditambahkan.\n";
    }

    $upd = mysqli_prepare($conn, "UPDATE anak SET nik_cipher = ?, nik_iv = ?, nik_tag = ?, nik_hash = ? WHERE id_anak = ?");
    $q = mysqli_query($conn, "SELECT id_anak, nik FROM anak WHERE nik_cipher IS NULL");
    $n = 0;
    mysqli_begin_transaction($conn);
    while ($r = mysqli_fetch_assoc($q)) {
        [$ct, $iv, $tag] = enkripsi_nik($r["nik"], $r["id_anak"]);
        $h = hash_nik($r["nik"]);
        mysqli_stmt_bind_param($upd, "sssss", $ct, $iv, $tag, $h, $r["id_anak"]);
        mysqli_stmt_execute($upd);
        $n++;
    }
    mysqli_commit($conn);
    echo "$n baris dienkripsi.\n";

    $gagal = verifikasi($conn);
    if ($gagal > 0) {
        die("VERIFIKASI GAGAL pada $gagal baris. Jangan lanjut ke finalisasi.\n");
    }
    echo "Verifikasi OK. Lanjutkan dengan: php migrasi_nik.php finalisasi\n";
    exit;
}

if ($tahap === "finalisasi") {
    if (!ada_kolom($conn, "nik")) {
        die("Kolom nik polos sudah tidak ada. Tidak ada yang perlu dilakukan.\n");
    }
    if (!ada_kolom($conn, "nik_cipher")) {
        die("Jalankan tahap 1 dulu: php migrasi_nik.php\n");
    }
    $gagal = verifikasi($conn);
    if ($gagal > 0) {
        die("Verifikasi gagal pada $gagal baris. Finalisasi dibatalkan, NIK polos tidak dihapus.\n");
    }

    // View dibuat ulang TANPA kolom nik sebelum kolomnya dihapus
    mysqli_query($conn, "CREATE OR REPLACE VIEW v_anak_detail AS
        SELECT a.id_anak AS id_anak, a.nama AS nama, a.jenis_kelamin AS jenis_kelamin,
               a.tanggal_lahir AS tanggal_lahir,
               TIMESTAMPDIFF(MONTH, a.tanggal_lahir, CURDATE()) AS usia_bulan,
               a.status_anak AS status_anak, w.id_wilayah AS id_wilayah, w.kota AS kota,
               w.kecamatan AS kecamatan, w.kelurahan AS kelurahan, w.rw AS rw, w.rt AS rt
        FROM anak a JOIN wilayah w ON w.id_wilayah = a.id_wilayah");

    if (ada_indeks($conn, "uq_anak_nik")) {
        mysqli_query($conn, "ALTER TABLE anak DROP INDEX uq_anak_nik");
    }
    mysqli_query($conn, "ALTER TABLE anak
        DROP COLUMN nik,
        MODIFY nik_cipher varchar(64) NOT NULL,
        MODIFY nik_iv     char(16)    NOT NULL,
        MODIFY nik_tag    char(24)    NOT NULL,
        MODIFY nik_hash   char(64)    NOT NULL");
    if (!ada_indeks($conn, "uq_anak_nik_hash")) {
        mysqli_query($conn, "ALTER TABLE anak ADD UNIQUE KEY uq_anak_nik_hash (nik_hash)");
    }
    echo "Selesai. Kolom nik polos dihapus, UNIQUE kini pada nik_hash. Hapus file migrasi_nik.php.\n";
    exit;
}

die("Perintah tidak dikenal. Pakai: php migrasi_nik.php   atau   php migrasi_nik.php finalisasi\n");
