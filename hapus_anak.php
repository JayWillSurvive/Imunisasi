<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_peran(["Kader", "Ketua Kader", "Bidan"]);

$peranAktif    = $_SESSION["peran"] ?? "";
$namaPengguna  = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif   = $_SESSION["id_akun"] ?? "";
$wilayahAkun   = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah = ($peranAktif === "Puskesmas");

$idAnak = trim($_GET["id"] ?? ($_POST["id_anak"] ?? ""));
if ($idAnak === "") {
    header("Location: index.php");
    exit;
}

$pesan   = "";
$sukses  = "";
$terhapus = false;

$dataAnak = null;
$stmtGet = mysqli_prepare(
    $conn,
    "SELECT id_anak, nama, jenis_kelamin, tanggal_lahir, id_wilayah, status_anak
     FROM anak
     WHERE id_anak = ?
     LIMIT 1"
);
if ($stmtGet) {
    mysqli_stmt_bind_param($stmtGet, "s", $idAnak);
    mysqli_stmt_execute($stmtGet);
    $res = mysqli_stmt_get_result($stmtGet);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $dataAnak = $row;
    }
    mysqli_stmt_close($stmtGet);
}

if (!$dataAnak) {
    $pesan = "Data anak dengan ID " . $idAnak . " tidak ditemukan.";
} elseif (!$lintasWilayah && $wilayahAkun !== "" && ($dataAnak["id_wilayah"] ?? "") !== $wilayahAkun) {
    $pesan = "Anda tidak memiliki akses untuk menghapus data anak di luar wilayah " . $wilayahAkun . ".";
    $dataAnak = null;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $dataAnak && isset($_POST["konfirmasi_hapus"])) {
    $namaAnakLog = $dataAnak["nama"] ?? $idAnak;

    mysqli_begin_transaction($conn);
    try {
        $stmtDel = mysqli_prepare($conn, "DELETE FROM anak WHERE id_anak = ?");
        if (!$stmtDel) {
            throw new Exception("Gagal menyiapkan query penghapusan anak.");
        }
        mysqli_stmt_bind_param($stmtDel, "s", $idAnak);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);

        $aksiLog  = "DELETE";
        $tabelLog = "anak";
        $ketLog   = "Hapus data anak: " . $namaAnakLog . " (" . $idAnak . ")";
        $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

        $stmtLog = mysqli_prepare(
            $conn,
            "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if ($stmtLog) {
            mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idAnak, $ketLog, $ipLog);
            mysqli_stmt_execute($stmtLog);
            mysqli_stmt_close($stmtLog);
        }

        mysqli_commit($conn);
        $sukses   = "Data anak (" . $namaAnakLog . ") berhasil dihapus.";
        $terhapus = true;
        $dataAnak = null;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        if ($e instanceof mysqli_sql_exception && (int) $e->getCode() === 1451) {
            // Masih ada data terkait (riwayat imunisasi, orang tua, tugas sweeping, dsb.)
            $pesan = "Data anak tidak dapat dihapus karena masih memiliki data terkait (riwayat imunisasi, orang tua, atau tugas sweeping). "
                   . "Ubah Status Pemantauan menjadi Nonaktif/Pindah lewat menu Edit sebagai gantinya.";
        } else {
            $pesan = "Gagal menghapus data anak: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — konfirmasi hapus data anak.">
  <meta name="theme-color" content="#0b3b44">
  <title>Hapus Data Anak — KANCIL</title>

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

<<<<<<< HEAD
      <?php $menuAktif = ""; require __DIR__ . "/menu_samping.php"; ?>
=======
      <nav id="menu-samping" class="menu-samping">
        <a href="index.php" class="menu-samping__item">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <a href="tambah_anak.php" class="menu-samping__item">
          <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
        </a>
        <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
          <a href="pembagian_tugas_kader.php" class="menu-samping__item">
            <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
          </a>
        <?php endif; ?>
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="rekap_imunisasi.php" class="menu-samping__item">
          <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap Imunisasi</span>
        </a>
        <a href="logout.php" class="menu-samping__item">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
        </a>
      </nav>

      <div id="info-pengguna" class="shell__pengguna">
        <strong><?= htmlspecialchars($namaPengguna) ?></strong>
        <small>
          <?= htmlspecialchars($peranAktif) ?>
          <?= $lintasWilayah ? " · Semua Wilayah" : ($wilayahAkun !== "" ? " · " . htmlspecialchars($wilayahAkun) : "") ?>
        </small>
      </div>
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Hapus Data Anak</h1>
          <small class="teks-redup">ID Anak: <?= htmlspecialchars($idAnak) ?> · Petugas: <?= htmlspecialchars($idAkunAktif) ?></small>
        </div>
        <a href="index.php" class="tombol tombol--garis">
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
          <a href="index.php" class="tombol tombol--utama">
            <i class="bi bi-house-door" aria-hidden="true"></i> <span>Kembali ke Beranda</span>
          </a>
        <?php endif; ?>

        <?php if ($dataAnak && !$terhapus): ?>
          <p class="label-bagian">1. Konfirmasi Penghapusan Data</p>

          <div class="card p-4">
            <div class="pesan-galat mb-3" role="alert">
              <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
              <span>Tindakan ini akan menghapus data anak dari tabel <strong>anak</strong> dan tercatat di <strong>audit_log</strong>.</span>
            </div>

            <div class="row g-3 mb-4">
              <div class="col-md-3">
                <small class="teks-redup d-block">ID Anak</small>
                <strong><?= htmlspecialchars($dataAnak["id_anak"] ?? "-") ?></strong>
              </div>
              <div class="col-md-4">
                <small class="teks-redup d-block">Nama Lengkap</small>
                <strong><?= htmlspecialchars($dataAnak["nama"] ?? "-") ?></strong>
              </div>
              <div class="col-md-2">
                <small class="teks-redup d-block">Tanggal Lahir</small>
                <strong><?= htmlspecialchars($dataAnak["tanggal_lahir"] ?? "-") ?></strong>
              </div>
              <div class="col-md-3">
                <small class="teks-redup d-block">Wilayah &amp; Status</small>
                <strong><?= htmlspecialchars($dataAnak["id_wilayah"] ?? "-") ?></strong>
                <small class="d-block teks-redup"><?= htmlspecialchars($dataAnak["status_anak"] ?? "-") ?></small>
              </div>
            </div>

            <form method="POST" class="d-flex gap-2 flex-wrap">
              <input type="hidden" name="id_anak" value="<?= htmlspecialchars($dataAnak["id_anak"]) ?>">
              <button type="submit" name="konfirmasi_hapus" value="1" class="btn btn-danger">
                <i class="bi bi-trash" aria-hidden="true"></i> Ya, Hapus Data Anak
              </button>
              <a href="index.php" class="tombol tombol--garis text-decoration-none">Batal</a>
            </form>
          </div>
        <?php endif; ?>
      </main>
    </div>

    <nav id="menu-bawah" class="menu-bawah" aria-label="Navigasi bawah">
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <a href="tambah_anak.php" class="menu-bawah__item">
        <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah</span>
      </a>
      <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
        <a href="pembagian_tugas_kader.php" class="menu-bawah__item">
          <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Bagi Tugas</span>
        </a>
      <?php endif; ?>
      <a href="jadwal_kunjungan.php" class="menu-bawah__item">
        <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal</span>
      </a>
      <a href="rekap_imunisasi.php" class="menu-bawah__item">
        <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap</span>
      </a>
      <a href="logout.php" class="menu-bawah__item">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
      </a>
    </nav>
  </div>
</body>
</html>