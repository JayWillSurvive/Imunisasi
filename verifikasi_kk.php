<?php
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "akses_bidan.php";
require_once "foto_kk.php";
wajib_peran(["Bidan", "Puskesmas"]);

$peran  = $_SESSION["peran"] ?? "";
$idAnak = trim((string) ($_GET["id"] ?? ""));

$s = mysqli_prepare($conn, "SELECT id_anak, nama, id_wilayah FROM anak WHERE id_anak = ?");
mysqli_stmt_bind_param($s, "s", $idAnak);
mysqli_stmt_execute($s);
$anak = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
if (!$anak) {
    http_response_code(404);
    exit("Data anak tidak ditemukan.");
}
// Selain Puskesmas, wilayah wajib sama (akun tanpa wilayah ditolak)
if (!boleh_lihat_data_sensitif($conn, $anak["id_wilayah"])) {
    http_response_code(403);
    exit("Akses ditolak: anak di luar wilayah kerja Anda.");
}

$s = mysqli_prepare($conn, "SELECT kk_cipher, kk_iv, kk_tag, gagal, terkunci_sampai > NOW() AS terkunci FROM kk_anak WHERE id_anak = ?");
mysqli_stmt_bind_param($s, "s", $idAnak);
mysqli_stmt_execute($s);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($s));

$_SESSION["csrf"] ??= bin2hex(random_bytes(32));
$pesan = "";
$jenis = "danger";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string) ($_POST["csrf"] ?? ""))) {
        http_response_code(403);
        exit("Sesi formulir tidak valid. Muat ulang halaman.");
    }
    if (isset($_FILES["foto_kk"])) {
        $cek = cek_foto_kk($_FILES["foto_kk"]);
        if ($cek !== "") {
            $pesan = $cek ?? "Pilih foto KK dulu.";
        } else {
            try {
                simpan_foto_kk($conn, $anak["id_anak"], $_FILES["foto_kk"]);
                catat_audit($conn, "INSERT", "kk_foto", $anak["id_anak"], "Upload foto KK");
                $pesan = "Foto KK tersimpan.";
                $jenis = "success";
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $pesan = "Foto gagal disimpan. Mungkin sudah ada, atau folder KK belum diatur.";
            }
        }
    } else {
        $noKk = preg_replace('/\s+/', "", (string) ($_POST["no_kk"] ?? ""));

        try {
            if (!preg_match('/^\d{16}$/', $noKk)) {
                $pesan = "Nomor KK harus 16 digit angka.";
            } elseif (!$data) {
                // Pendaftaran pertama: semua peran, setelah melihat KK asli
                [$ct, $iv, $tag] = enkripsi_kk($noKk, $anak["id_anak"]);
                $s = mysqli_prepare($conn, "INSERT INTO kk_anak (id_anak, kk_cipher, kk_iv, kk_tag) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($s, "ssss", $anak["id_anak"], $ct, $iv, $tag);
                mysqli_stmt_execute($s);
                catat_audit($conn, "INSERT", "kk_anak", $anak["id_anak"], "Daftar KK");
                $data  = ["kk_cipher" => $ct];
                $pesan = "KK berhasil didaftarkan.";
                $jenis = "success";
            } elseif ($data["terkunci"]) {
                $pesan = "Terlalu banyak percobaan. Coba lagi dalam 15 menit.";
            } else {
                $asli = dekripsi_kk($data["kk_cipher"], $data["kk_iv"], $data["kk_tag"], $anak["id_anak"]);
                if ($asli === null) {
                    catat_audit($conn, "VERIFIKASI", "kk_anak", $anak["id_anak"], "Tag tidak valid");
                    $pesan = "Data KK tersimpan rusak atau telah diubah. Hubungi Puskesmas.";
                } else {
                    $cocok = hash_equals($asli, $noKk);
                    // Setelah 5 kali salah, kunci 15 menit (urutan SET penting di MySQL)
                    $sql = $cocok
                        ? "UPDATE kk_anak SET gagal = 0, terkunci_sampai = NULL WHERE id_anak = ?"
                        : "UPDATE kk_anak SET terkunci_sampai = IF(gagal >= 4, NOW() + INTERVAL 15 MINUTE, NULL), gagal = IF(gagal >= 4, 0, gagal + 1) WHERE id_anak = ?";
                    $s = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($s, "s", $anak["id_anak"]);
                    mysqli_stmt_execute($s);
                    catat_audit($conn, "VERIFIKASI", "kk_anak", $anak["id_anak"], $cocok ? "KK cocok" : "KK tidak cocok");
                    $pesan = $cocok ? "Identitas terverifikasi: nomor KK cocok." : "Nomor KK tidak cocok.";
                    $jenis = $cocok ? "success" : "danger";
                }
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $pesan = "Verifikasi gagal diproses. Hubungi admin.";
        }
    }
}
$s = mysqli_prepare($conn, "SELECT 1 FROM kk_foto WHERE id_anak = ?");
mysqli_stmt_bind_param($s, "s", $anak["id_anak"]);
mysqli_stmt_execute($s);
$adaFoto = (bool) mysqli_fetch_row(mysqli_stmt_get_result($s));
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi KK — KANCIL</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <main class="container py-4" style="max-width:480px">
        <h1 class="h4">Verifikasi KK</h1>
        <p><?= $h($anak["nama"]) ?> (<?= $h($anak["id_anak"]) ?>)</p>
        <?php if ($pesan): ?><div class="alert alert-<?= $jenis ?>" role="alert"><?= $h($pesan) ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION["csrf"]) ?>">
            <label class="form-label" for="no_kk">Nomor KK (16 digit)</label>
            <input class="form-control mb-3" id="no_kk" name="no_kk" inputmode="numeric" pattern="\d{16}" maxlength="16" required>
            <button class="btn btn-primary w-100"><?= $data ? "Verifikasi KK" : "Daftarkan KK" ?></button>
        </form>
        <?php if (!$adaFoto): ?>
            <form method="post" enctype="multipart/form-data" class="mt-4">
                <input type="hidden" name="csrf" value="<?= $h($_SESSION["csrf"]) ?>">
                <label class="form-label" for="foto_kk">Foto KK (JPG/PNG, maks. 2 MB)</label>
                <input class="form-control mb-2" type="file" id="foto_kk" name="foto_kk" accept="image/jpeg,image/png" required>
                <button class="btn btn-outline-primary w-100">Upload foto KK</button>
            </form>
        <?php elseif (punya_peran(["Bidan", "Puskesmas"])): ?>
            <a class="btn btn-outline-primary w-100 mt-4" target="_blank" href="lihat_kk.php?id=<?= urlencode($anak["id_anak"]) ?>">Lihat foto KK</a>
        <?php endif; ?>
        <a class="d-inline-block mt-3" href="imunisasi_anak.php?id=<?= urlencode($anak["id_anak"]) ?>">Kembali ke data anak</a>
    </main>
</body>

</html>