<?php
// Lihat NIK anak (plaintext) setelah didekripsi. Pola akses sama dengan lihat_kk.php.
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "akses_bidan.php";
require_once "kripto_kk.php";
wajib_peran(["Bidan", "Puskesmas"]);

$id = (string) ($_GET["id"] ?? "");
$s = mysqli_prepare($conn, "SELECT id_anak, nama, id_wilayah, nik_cipher, nik_iv, nik_tag FROM anak WHERE id_anak = ?");
mysqli_stmt_bind_param($s, "s", $id);
mysqli_stmt_execute($s);
$d = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
if (!$d) {
    http_response_code(404);
    exit("Data anak tidak ditemukan.");
}
// Selain Puskesmas, petugas hanya boleh melihat anak di wilayah kerjanya
if (!boleh_lihat_data_sensitif($conn, $d["id_wilayah"])) {
    http_response_code(403);
    exit("Akses ditolak: anak di luar wilayah kerja Anda.");
}

$nik = dekripsi_nik($d["nik_cipher"], $d["nik_iv"], $d["nik_tag"], $d["id_anak"]);

// Setiap pembukaan NIK tercatat di audit_log
catat_audit($conn, "LIHAT", "anak", $d["id_anak"], $nik === null ? "NIK rusak/diubah" : "Buka NIK");

header("Cache-Control: no-store");
if ($nik === null) {
    http_response_code(409);
    exit("NIK rusak, diubah, atau kunci enkripsi salah.");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>NIK Anak</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
  <div class="container py-5" style="max-width: 480px;">
    <div class="card shadow-sm">
      <div class="card-body">
        <h5 class="card-title mb-3">NIK Anak</h5>
        <p class="mb-1"><strong><?= htmlspecialchars($d["nama"]) ?></strong> (<?= htmlspecialchars($d["id_anak"]) ?>)</p>
        <p class="display-6 font-monospace"><?= htmlspecialchars($nik) ?></p>
        <p class="text-muted small mb-0">Akses ini dicatat di audit log.</p>
      </div>
    </div>
  </div>
</body>
</html>
