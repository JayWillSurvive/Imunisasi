<?php
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "foto_kk.php";
wajib_peran(["Bidan", "Puskesmas"]);

$id = (string) ($_GET["id"] ?? "");
$s = mysqli_prepare($conn, "SELECT f.nama_file, f.mime, f.iv, f.tag, a.id_anak, a.id_wilayah FROM kk_foto f JOIN anak a USING (id_anak) WHERE a.id_anak = ?");
mysqli_stmt_bind_param($s, "s", $id);
mysqli_stmt_execute($s);
$d = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
if (!$d) {
    http_response_code(404);
<<<<<<< HEAD
    exit("Foto KK belum ada. <a href=\"verifikasi_kk.php?id=" . urlencode($id) . "\">Upload foto atau verifikasi KK</a>");
=======
    exit("Foto KK belum ada.");
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
}
if (!punya_peran(["Puskesmas"]) && (wilayah_akun() === "" || wilayah_akun() !== $d["id_wilayah"])) {
    http_response_code(403);
    exit("Akses ditolak: anak di luar wilayah kerja Anda.");
}

$path = folder_kk() . DIRECTORY_SEPARATOR . basename($d["nama_file"]);
$ct   = is_file($path) ? file_get_contents($path) : false;
$foto = $ct === false ? false : openssl_decrypt($ct, KK_CIPHER, kunci_kk(), OPENSSL_RAW_DATA,
    base64_decode($d["iv"]), base64_decode($d["tag"]), "foto:" . $d["id_anak"]);

catat_audit($conn, "LIHAT", "kk_foto", $d["id_anak"], $foto === false ? "Foto KK rusak/diubah" : "Buka foto KK");
if ($foto === false) {
    http_response_code(409);
    exit("Foto KK hilang, rusak, atau telah diubah.");
}
header("Content-Type: " . $d["mime"]);
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
echo $foto;
