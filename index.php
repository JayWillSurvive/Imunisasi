<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif         = $_SESSION["peran"] ?? "";
$namaPengguna       = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkun             = $_SESSION["id_akun"] ?? "";
$wilayahAkun        = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah      = ($peranAktif === "Puskesmas");
$bisaLihatImunisasi = !in_array($peranAktif, ["Kader", "Ketua Kader"], true);
$bisaBagiTugasKader = ($peranAktif === "Ketua Kader");

$totalAnak   = 0;
$totalAktif  = 0;
$totalJadwal = 0;

if ($lintasWilayah || $wilayahAkun === "") {
    $stmtAnak  = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM anak");
    $stmtAktif = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM anak WHERE status_anak = 'Aktif'");
} else {
    $stmtAnak  = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM anak WHERE id_wilayah IN (SELECT id_wilayah FROM wilayah WHERE CONCAT(kecamatan,' / ',kelurahan) = ?)");
    $stmtAktif = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM anak WHERE id_wilayah IN (SELECT id_wilayah FROM wilayah WHERE CONCAT(kecamatan,' / ',kelurahan) = ?) AND status_anak = 'Aktif'");
    if ($stmtAnak) {
        mysqli_stmt_bind_param($stmtAnak, "s", $wilayahAkun);
    }
    if ($stmtAktif) {
        mysqli_stmt_bind_param($stmtAktif, "s", $wilayahAkun);
    }
}

if ($stmtAnak) {
    mysqli_stmt_execute($stmtAnak);
    $res = mysqli_stmt_get_result($stmtAnak);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalAnak = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtAnak);
}

if ($stmtAktif) {
    mysqli_stmt_execute($stmtAktif);
    $res = mysqli_stmt_get_result($stmtAktif);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalAktif = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtAktif);
}

$stmtJadwal = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM tugas_sweeping");
if ($stmtJadwal) {
    mysqli_stmt_execute($stmtJadwal);
    $res = mysqli_stmt_get_result($stmtJadwal);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalJadwal = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtJadwal);
}

$daftarAnak = [];
if ($lintasWilayah || $wilayahAkun === "") {
    $stmtList = mysqli_prepare(
        $conn,
        "SELECT id_anak, nama, jenis_kelamin, tanggal_lahir, id_wilayah, status_anak
         FROM anak
         ORDER BY nama ASC
         LIMIT 10"
    );
} else {
    $stmtList = mysqli_prepare(
        $conn,
        "SELECT id_anak, nama, jenis_kelamin, tanggal_lahir, id_wilayah, status_anak
         FROM anak
         WHERE id_wilayah IN (SELECT id_wilayah FROM wilayah WHERE CONCAT(kecamatan,' / ',kelurahan) = ?)
         ORDER BY nama ASC
         LIMIT 10"
    );
    if ($stmtList) {
        mysqli_stmt_bind_param($stmtList, "s", $wilayahAkun);
    }
}

if ($stmtList) {
    mysqli_stmt_execute($stmtList);
    $res = mysqli_stmt_get_result($stmtList);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $daftarAnak[] = $row;
    }
    mysqli_stmt_close($stmtList);
}

$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan"], true);
$bisaEditAnak   = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);
$bisaKelolaAkun = ($peranAktif === "Puskesmas");
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — pencatatan imunisasi bayi-balita dan tugas sweeping Posyandu.">
  <meta name="theme-color" content="#0b3b44">
  <title>Beranda — KANCIL</title>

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
    <aside class="shell__sidebar" id="sidebar-kancil" aria-label="Navigasi utama">
      <div class="shell__merek">
        <span class="shell__logo" aria-hidden="true"><i class="bi bi-shield-plus"></i></span>
        <span class="shell__nama"><strong>KANCIL</strong><small>Pencari Imunisasi</small></span>
      </div>

      <nav id="menu-samping" class="menu-samping">
        <a href="index.php" class="menu-samping__item aktif">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <?php if ($bisaTambahAnak): ?>
          <a href="tambah_anak.php" class="menu-samping__item">
            <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
          </a>
        <?php endif; ?>
        <?php if ($bisaBagiTugasKader): ?>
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
        <?php if ($peranAktif === "Puskesmas"): ?>
          <a href="rekap_semua_kegiatan.php" class="menu-samping__item">
            <i class="bi bi-bar-chart-line" aria-hidden="true"></i> <span>Rekap Semua Kegiatan</span>
          </a>
          <a href="kelola_akun.php" class="menu-samping__item">
            <i class="bi bi-people" aria-hidden="true"></i> <span>Kelola Akun Petugas</span>
          </a>
          <a href="audit_log.php" class="menu-samping__item">
            <i class="bi bi-journal-text" aria-hidden="true"></i> <span>Audit Log</span>
          </a>
        <?php endif; ?>
        <a href="logout.php" class="menu-samping__item">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
        </a>
      </nav>

      <div id="info-pengguna" class="shell__pengguna">
        <strong><?= htmlspecialchars($namaPengguna) ?></strong>
        <small>
          <?= htmlspecialchars($peranAktif) ?>
          <?= $lintasWilayah ? " · Semua Wilayah" : ($wilayahAkun ? " · " . htmlspecialchars($wilayahAkun) : "") ?>
        </small>
      </div>
    </aside>

    <div class="backdrop-sidebar" id="backdrop-sidebar"></div>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
          <button
            type="button"
            class="tombol-burger"
            id="tombol-burger"
            aria-label="Buka atau tutup menu navigasi"
            aria-controls="sidebar-kancil"
            aria-expanded="false"
          >
            <i class="bi bi-list" aria-hidden="true"></i>
          </button>

          <div>
            <h1 class="h4 mb-0">Ruang Kerja <?= htmlspecialchars($peranAktif) ?></h1>
            <small class="teks-redup">
              ID Akun: <?= htmlspecialchars($idAkun) ?> · Cakupan: <?= htmlspecialchars($lintasWilayah ? "Semua Wilayah" : ($wilayahAkun ?: "-")) ?>
            </small>
          </div>
        </div>

        <div class="d-flex align-items-center gap-2">
          <?php if ($bisaTambahAnak): ?>
            <a href="tambah_anak.php" class="tombol tombol--utama">
              <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
            </a>
          <?php endif; ?>
          <a href="logout.php" class="tombol tombol--garis">
            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
          </a>
        </div>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <p class="label-bagian">1. Ringkasan Data</p>

        <div class="row g-3 mb-4">
          <div class="col-md-4">
            <div class="card p-3 h-100">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="teks-redup small fw-semibold">Total Anak Terdata</span>
                <i class="bi bi-emoji-smile fs-5" aria-hidden="true"></i>
              </div>
              <div class="fs-3 fw-bold"><?= $totalAnak ?></div>
              <small class="teks-redup"><?= $lintasWilayah ? "Seluruh wilayah" : "Wilayah " . htmlspecialchars($wilayahAkun ?: "-") ?></small>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card p-3 h-100">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="teks-redup small fw-semibold">Status Anak Aktif</span>
                <i class="bi bi-patch-check fs-5" aria-hidden="true"></i>
              </div>
              <div class="fs-3 fw-bold"><?= $totalAktif ?></div>
              <small class="teks-redup">Sasaran pemantauan aktif</small>
            </div>
          </div>

          <div class="col-md-4">
            <div class="card p-3 h-100">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="teks-redup small fw-semibold">Jadwal Kunjungan</span>
                <i class="bi bi-calendar-event fs-5" aria-hidden="true"></i>
              </div>
              <div class="fs-3 fw-bold"><?= $totalJadwal ?></div>
              <small class="teks-redup">Agenda pemantauan &amp; sweeping</small>
            </div>
          </div>
        </div>

        <p class="label-bagian">2. Akses Cepat Modul</p>

        <div class="d-flex flex-wrap gap-2 mb-4">
          <?php if ($bisaTambahAnak): ?>
            <a href="tambah_anak.php" class="tombol tombol--utama">
              <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak &amp; Orang Tua</span>
            </a>
          <?php endif; ?>
          <?php if ($bisaBagiTugasKader): ?>
            <a href="pembagian_tugas_kader.php" class="tombol tombol--garis">
              <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
            </a>
          <?php endif; ?>
          <a href="jadwal_kunjungan.php" class="tombol tombol--garis">
            <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
          </a>
          <a href="rekap_imunisasi.php" class="tombol tombol--garis">
            <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap Imunisasi</span>
          </a>
          <?php if ($bisaKelolaAkun): ?>
            <a href="kelola_akun.php" class="tombol tombol--garis">
              <i class="bi bi-people" aria-hidden="true"></i> <span>Kelola Akun</span>
            </a>
            <a href="audit_log.php" class="tombol tombol--garis">
              <i class="bi bi-journal-text" aria-hidden="true"></i> <span>Audit Log</span>
            </a>
          <?php endif; ?>
        </div>

        <p class="label-bagian">3. Daftar Anak</p>

        <div class="card p-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th>ID Anak</th>
                  <th>Nama</th>
                  <th>JK</th>
                  <th>Tanggal Lahir</th>
                  <th>Wilayah</th>
                  <th>Status</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftarAnak)): ?>
                  <tr>
                    <td colspan="7" class="text-center teks-redup py-4">Belum ada data anak pada cakupan ini.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarAnak as $anak): ?>
                    <tr>
                      <td><?= htmlspecialchars($anak["id_anak"]) ?></td>
                      <td><strong><?= htmlspecialchars($anak["nama"]) ?></strong></td>
                      <td><?= htmlspecialchars($anak["jenis_kelamin"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["tanggal_lahir"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["id_wilayah"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["status_anak"] ?? "-") ?></td>
                      <td>
                        <?php if ($bisaLihatImunisasi): ?>
                          <a href="imunisasi_anak.php?id=<?= urlencode($anak["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
                            Imunisasi
                          </a>
                        <?php endif; ?>
                        <?php if ($bisaEditAnak): ?>
                          <a href="edit_anak.php?id=<?= urlencode($anak["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
                            Edit
                          </a>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </main>
    </div>

    <nav id="menu-bawah" class="menu-bawah" aria-label="Navigasi bawah">
      <a href="index.php" class="menu-bawah__item aktif">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <?php if ($bisaTambahAnak): ?>
        <a href="tambah_anak.php" class="menu-bawah__item">
          <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah</span>
        </a>
      <?php endif; ?>
      <?php if ($bisaBagiTugasKader): ?>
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

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      const sidebar = document.getElementById("sidebar-kancil");
      const tombolBurger = document.getElementById("tombol-burger");
      const backdrop = document.getElementById("backdrop-sidebar");

      if (!sidebar || !tombolBurger) return;

      function setMenuTerbuka(terbuka) {
        sidebar.classList.toggle("terbuka", terbuka);
        tombolBurger.setAttribute("aria-expanded", String(terbuka));
        if (backdrop) {
          backdrop.classList.toggle("aktif", terbuka);
        }
        document.body.style.overflow = terbuka ? "hidden" : "";
      }

      tombolBurger.addEventListener("click", function (e) {
        e.stopPropagation();
        setMenuTerbuka(!sidebar.classList.contains("terbuka"));
      });

      if (backdrop) {
        backdrop.addEventListener("click", function () {
          setMenuTerbuka(false);
        });
      }

      sidebar.querySelectorAll("a").forEach(function (link) {
        link.addEventListener("click", function () {
          if (window.innerWidth < 992) {
            setMenuTerbuka(false);
          }
        });
      });

      document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && sidebar.classList.contains("terbuka")) {
          setMenuTerbuka(false);
        }
      });
    });
  </script>
</body>
</html>