<?php
// Alat bantu developer: tampilkan NIK plaintext dari terminal.
//   php cek_nik.php ANAK-0001      -> satu anak
//   php cek_nik.php                -> 10 anak pertama
// Butuh KANCIL_KK_KEY di environment. Jangan upload ke server produksi.
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    die("Jalankan dari terminal.");
}
require_once __DIR__ . "/koneksi.php";
require_once __DIR__ . "/kripto_kk.php";

$id = $argv[1] ?? null;
if ($id !== null) {
    $s = mysqli_prepare($conn, "SELECT id_anak, nama, nik_cipher, nik_iv, nik_tag FROM anak WHERE id_anak = ?");
    mysqli_stmt_bind_param($s, "s", $id);
} else {
    $s = mysqli_prepare($conn, "SELECT id_anak, nama, nik_cipher, nik_iv, nik_tag FROM anak ORDER BY id_anak LIMIT 10");
}
mysqli_stmt_execute($s);
$q = mysqli_stmt_get_result($s);
$n = 0;
while ($r = mysqli_fetch_assoc($q)) {
    $nik = dekripsi_nik($r["nik_cipher"], $r["nik_iv"], $r["nik_tag"], $r["id_anak"]);
    printf("%-10s %-22s %s\n", $r["id_anak"], $r["nama"], $nik ?? "(GAGAL DEKRIPSI)");
    $n++;
}
if ($n === 0) {
    echo "Tidak ada data.\n";
}
