<?php

/** Foto KK: dienkripsi AES-256-GCM, disimpan di luar folder web (env KANCIL_KK_DIR). */
require_once __DIR__ . "/kripto_kk.php";

function folder_kk(): string
{
    $dir  = realpath((string) getenv("KANCIL_KK_DIR") ?: "/tidak-diatur");
    $web  = realpath($_SERVER["DOCUMENT_ROOT"] ?? "") ?: __DIR__;
    if ($dir === false || str_starts_with($dir, $web) || str_starts_with($dir, __DIR__)) {
        throw new RuntimeException("KANCIL_KK_DIR belum diatur, tidak ada, atau berada di dalam folder web.");
    }
    return $dir;
}

// null = tidak ada file; string = pesan kesalahan; "" = foto valid
function cek_foto_kk(?array $f): ?string
{
    if (!$f || $f["error"] === UPLOAD_ERR_NO_FILE) return null;
    if ($f["error"] !== UPLOAD_ERR_OK || $f["size"] > 2 * 1024 * 1024) return "Upload gagal. Ukuran foto maksimal 2 MB.";
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);
    if (!in_array($mime, ["image/jpeg", "image/png"], true) || !getimagesize($f["tmp_name"])) return "Foto KK harus berupa JPG atau PNG.";
    return "";
}

// Mengembalikan path file, agar bisa dihapus jika transaksi dibatalkan
function simpan_foto_kk(mysqli $conn, string $idAnak, array $f): string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);
    $iv   = random_bytes(12);
    $tag  = "";
    $ct   = openssl_encrypt(file_get_contents($f["tmp_name"]), KK_CIPHER, kunci_kk(), OPENSSL_RAW_DATA, $iv, $tag, "foto:" . $idAnak, 16);
    $nama = bin2hex(random_bytes(16)) . ".enc";
    $path = folder_kk() . DIRECTORY_SEPARATOR . $nama;
    if ($ct === false || file_put_contents($path, $ct) === false) {
        throw new RuntimeException("Foto KK gagal disimpan.");
    }
    try {
        $iv64 = base64_encode($iv);
        $tag64 = base64_encode($tag);
        $s = mysqli_prepare($conn, "INSERT INTO kk_foto (id_anak, nama_file, mime, iv, tag) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($s, "sssss", $idAnak, $nama, $mime, $iv64, $tag64);
        mysqli_stmt_execute($s);
    } catch (Throwable $e) {
        unlink($path);
        throw $e;
    }
    return $path;
}
