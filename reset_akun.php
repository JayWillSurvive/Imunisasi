<?php
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "kripto_sandi.php";
wajib_peran(["Puskesmas"]);

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";

$idTarget = trim($_GET["id"] ?? ($_POST["id_akun"] ?? ""));
if ($idTarget === "") {
    header("Location: kelola_akun.php");
    exit;
}

$pesan  = "";
$sukses = "";

$akunTarget = null;
$stmtGet = mysqli_prepare(
    $conn,
    "SELECT id_akun, username, nama AS nama_lengkap, role AS peran, id_wilayah
     FROM akun_kader_bidan
     WHERE id_akun = ?
     LIMIT 1"
);
if ($stmtGet) {
    mysqli_stmt_bind_param($stmtGet, "s", $idTarget);
    mysqli_stmt_execute($stmtGet);
    $res = mysqli_stmt_get_result($stmtGet);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $akunTarget = $row;
    }
    mysqli_stmt_close($stmtGet);
}

if (!$akunTarget) {
    $pesan = "Akun petugas dengan ID " . $idTarget . " tidak ditemukan.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $akunTarget) {
    $passwordBaru = (string) ($_POST["password_baru"] ?? "");
    $konfirmasi   = (string) ($_POST["konfirmasi_password"] ?? "");

    if (strlen($passwordBaru) < 6) {
        $pesan = "Password baru minimal 6 karakter.";
    } elseif ($passwordBaru !== $konfirmasi) {
        $pesan = "Konfirmasi password tidak cocok.";
    } else {
        $hashBaru = hash_sandi($passwordBaru);
        $stmtUpd = mysqli_prepare(
            $conn,
            "UPDATE akun_kader_bidan SET password_hash = ? WHERE id_akun = ?"
        );
        if ($stmtUpd) {
            mysqli_stmt_bind_param($stmtUpd, "ss", $hashBaru, $idTarget);
            try {
                mysqli_stmt_execute($stmtUpd);

                $aksiLog  = "UPDATE";
                $tabelLog = "akun_kader_bidan";
                $ketLog   = "Reset password akun: " . ($akunTarget["username"] ?? $idTarget);
                $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

                $stmtLog = mysqli_prepare(
                    $conn,
                    "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                if ($stmtLog) {
                    mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idTarget, $ketLog, $ipLog);
                    mysqli_stmt_execute($stmtLog);
                    mysqli_stmt_close($stmtLog);
                }

                $sukses = "Password akun berhasil direset.";
            } catch (mysqli_sql_exception $e) {
                $pesan = "Gagal mereset password: " . $e->getMessage();
            }
            mysqli_stmt_close($stmtUpd);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — reset password akun petugas.">
  <meta name="theme-color" content="#0b3b44">
  <title>Reset Password Akun — KANCIL</title>

  <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32.png">
  <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="KANCIL">

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= file_exists('assets/css/style.css') ? filemtime('assets/css/style.css') : '1' ?>">
</head>
<body data-peran="<?= htmlspecialchars(strtoupper($peranAktif)) ?>">
  <div id="layar-aplikasi" class="shell">
    <aside class="shell__sidebar" aria-label="Navigasi utama">
      <div class="shell__merek">
        <span class="shell__logo" aria-hidden="true"><i class="bi bi-shield-plus"></i></span>
        <span class="shell__nama"><strong>KANCIL</strong><small>Pencari Imunisasi</small></span>
      </div>

      <nav id="menu-samping" class="menu-samping">
        <a href="index.php" class="menu-samping__item">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="rekap_imunisasi.php" class="menu-samping__item">
          <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap Imunisasi</span>
        </a>
        <a href="rekap_semua_kegiatan.php" class="menu-samping__item">
          <i class="bi bi-bar-chart-line" aria-hidden="true"></i> <span>Rekap Semua Kegiatan</span>
        </a>
        <a href="kelola_akun.php" class="menu-samping__item aktif">
          <i class="bi bi-people" aria-hidden="true"></i> <span>Kelola Akun Petugas</span>
        </a>
        <a href="audit_log.php" class="menu-samping__item">
          <i class="bi bi-journal-text" aria-hidden="true"></i> <span>Audit Log</span>
        </a>
        <a href="logout.php" class="menu-samping__item">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
        </a>
      </nav>

      <div id="info-pengguna" class="shell__pengguna">
        <strong><?= htmlspecialchars($namaPengguna) ?></strong>
        <small><?= htmlspecialchars($peranAktif) ?> · Semua Wilayah</small>
      </div>
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Reset Password Akun</h1>
          <small class="teks-redup">Target ID: <?= htmlspecialchars($idTarget) ?> · Admin: <?= htmlspecialchars($idAkunAktif) ?></small>
        </div>
        <a href="kelola_akun.php" class="tombol tombol--garis">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <?php if ($pesan !== ""): ?>
          <div class="pesan-galat mb-3" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span><?= htmlspecialchars($pesan) ?></span>
          </div>
        <?php endif; ?>

        <?php if ($sukses !== ""): ?>
          <div class="alert alert-success mb-3" role="alert">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <?= htmlspecialchars($sukses) ?>
          </div>
        <?php endif; ?>

        <?php if ($akunTarget): ?>
          <p class="label-bagian">1. Informasi Akun Target</p>

          <div class="card p-3 mb-4">
            <div class="row g-3">
              <div class="col-md-3">
                <small class="teks-redup d-block">ID Akun</small>
                <strong><?= htmlspecialchars($akunTarget["id_akun"] ?? "-") ?></strong>
              </div>
              <div class="col-md-3">
                <small class="teks-redup d-block">Username</small>
                <strong><?= htmlspecialchars($akunTarget["username"] ?? "-") ?></strong>
              </div>
              <div class="col-md-3">
                <small class="teks-redup d-block">Nama Lengkap</small>
                <strong><?= htmlspecialchars($akunTarget["nama_lengkap"] ?? "-") ?></strong>
              </div>
              <div class="col-md-3">
                <small class="teks-redup d-block">Peran &amp; Wilayah</small>
                <strong><?= htmlspecialchars($akunTarget["peran"] ?? "-") ?></strong>
                <small class="d-block teks-redup"><?= htmlspecialchars(($akunTarget["id_wilayah"] ?? "") !== "" ? $akunTarget["id_wilayah"] : "Semua Wilayah") ?></small>
              </div>
            </div>
          </div>

          <p class="label-bagian">2. Tetapkan Password Baru</p>

          <form method="POST" class="card p-4">
            <input type="hidden" name="id_akun" value="<?= htmlspecialchars($akunTarget["id_akun"]) ?>">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="password_baru">Password Baru (min. 6 karakter)</label>
                <input id="password_baru" type="password" name="password_baru" class="form-control" minlength="6" required>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="konfirmasi_password">Konfirmasi Password Baru</label>
                <input id="konfirmasi_password" type="password" name="konfirmasi_password" class="form-control" minlength="6" required>
              </div>
            </div>

            <div class="mt-4 d-flex gap-2">
              <button type="submit" class="tombol tombol--utama">
                <i class="bi bi-key" aria-hidden="true"></i> <span>Simpan Password Baru</span>
              </button>
              <a href="kelola_akun.php" class="tombol tombol--garis text-decoration-none">Batal</a>
            </div>
          </form>
        <?php endif; ?>
      </main>
    </div>

    <nav id="menu-bawah" class="menu-bawah" aria-label="Navigasi bawah">
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <a href="jadwal_kunjungan.php" class="menu-bawah__item">
        <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal</span>
      </a>
      <a href="rekap_imunisasi.php" class="menu-bawah__item">
        <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap</span>
      </a>
      <a href="kelola_akun.php" class="menu-bawah__item aktif">
        <i class="bi bi-people" aria-hidden="true"></i> <span>Akun</span>
      </a>
      <a href="logout.php" class="menu-bawah__item">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
      </a>
    </nav>
  </div>
</body>
</html>