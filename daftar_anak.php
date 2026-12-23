<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif    =$_SESSION["peran"] ?? "";
$namaPengguna  = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkun        =$_SESSION["id_akun"] ?? "";
$wilayahAkun   = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah = ($peranAktif === "Puskesmas");
$cari          = trim($_GET["cari"] ?? "");

$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan"], true);
$bisaEditAnak   = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);

$sql = "SELECT a.id_anak, a.nama, a.jenis_kelamin, a.tanggal_lahir, a.id_wilayah, a.status_anak
        FROM anak a
        WHERE 1=1";
$params = [];$types  = "";

if (!$lintasWilayah &&$wilayahAkun !== "") {
    $sql .= " AND (a.id_wilayah = ? OR a.id_wilayah IN (
                SELECT id_wilayah FROM wilayah WHERE CONCAT(kecamatan,' / ',kelurahan) = ?
              ))";
    $params[] =$wilayahAkun;
    $params[] =$wilayahAkun;
    $types   .= "ss";
}

if ($cari !== "") {
    $sql .= " AND (a.id_anak LIKE ? OR a.nama LIKE ? OR COALESCE(a.id_wilayah, '') LIKE ?)";
<<<<<<< HEAD
    $like = "%" . $cari . "%";
=======
    $like = "\%" . $cari . "%";
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    $params[] =$like;
    $params[] =$like;
    $params[] =$like;
    $types   .= "sss";
}

$sql .= " ORDER BY a.id_anak ASC";

$daftarAnak = [];$stmt = mysqli_prepare($conn,$sql);
if ($stmt) {
    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $daftarAnak[] =$row;
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b3b44">
  <title>Daftar Anak — KANCIL</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= file_exists('assets/css/style.css') ? filemtime('assets/css/style.css') : '1' ?>">
</head>
<body data-peran="<?= htmlspecialchars(strtoupper($peranAktif)) ?>">
  <div id="layar-aplikasi" class="shell">
    <aside class="shell__sidebar" id="sidebar-kancil" aria-label="Navigasi utama">
      <div class="shell__merek">
        <span class="shell__logo" aria-hidden="true"><i class="bi bi-shield-plus"></i></span>
        <span class="shell__nama"><strong>KANCIL</strong><small>Pencari Imunisasi</small></span>
      </div>

<<<<<<< HEAD
      <?php $menuAktif = "daftar_anak.php"; require __DIR__ . "/menu_samping.php"; ?>
=======
      <nav id="menu-samping" class="menu-samping">
        <a href="index.php" class="menu-samping__item">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <?php if ($bisaTambahAnak): ?>
          <a href="tambah_anak.php" class="menu-samping__item">
            <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
          </a>
        <?php endif; ?>
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="daftar_anak.php" class="menu-samping__item aktif" aria-current="page">
          <i class="bi bi-people" aria-hidden="true"></i> <span>Daftar Anak</span>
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
          <?= $lintasWilayah ? " · Semua Wilayah" : ($wilayahAkun !== "" ? " · " . htmlspecialchars($wilayahAkun) : "") ?>
        </small>
      </div>
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    </aside>

    <div class="backdrop-sidebar" id="backdrop-sidebar"></div>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
          <button type="button" class="tombol-burger" id="tombol-burger" aria-label="Buka atau tutup menu navigasi" aria-controls="sidebar-kancil" aria-expanded="false">
            <i class="bi bi-list" aria-hidden="true"></i>
          </button>
          <div>
            <h1 class="h4 mb-0">Daftar Anak</h1>
            <small class="teks-redup">ID Akun: <?= htmlspecialchars($idAkun) ?> · Peran: <?= htmlspecialchars($peranAktif) ?></small>
          </div>
        </div>
        <a href="index.php" class="tombol tombol--garis">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali ke Beranda</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <form method="GET" class="card p-3 mb-4">
          <div class="row g-2 align-items-center">
            <div class="col-md-8">
              <input type="text" name="cari" class="form-control" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari ID anak, nama, atau wilayah...">
            </div>
            <div class="col-md-4 d-flex gap-2">
              <button type="submit" class="tombol tombol--utama">
                <i class="bi bi-search" aria-hidden="true"></i> <span>Cari</span>
              </button>
              <a href="daftar_anak.php" class="tombol tombol--garis text-decoration-none">Reset</a>
            </div>
          </div>
        </form>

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
                    <td colspan="7" class="text-center teks-redup py-4">Tidak ada data anak.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarAnak as$anak): ?>
                    <tr>
                      <td><?= htmlspecialchars($anak["id_anak"]) ?></td>
                      <td><strong><?= htmlspecialchars($anak["nama"]) ?></strong></td>
                      <td><?= htmlspecialchars($anak["jenis_kelamin"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["tanggal_lahir"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["id_wilayah"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($anak["status_anak"] ?? "-") ?></td>
                      <td>
                        <?php if ($bisaEditAnak): ?>
                          <a href="edit_anak.php?id=<?= urlencode($anak["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
                            Edit
                          </a>
                        <?php endif; ?>
<<<<<<< HEAD
                        <?php if ($lintasWilayah || ($wilayahAkun !== "" && $wilayahAkun === (string) $anak["id_wilayah"])): ?>
                          <a href="verifikasi_kk.php?id=<?= urlencode($anak["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
                            Verifikasi KK
                          </a>
                        <?php endif; ?>
=======
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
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
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <?php if ($bisaTambahAnak): ?>
        <a href="tambah_anak.php" class="menu-bawah__item">
          <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah</span>
        </a>
      <?php endif; ?>
      <a href="jadwal_kunjungan.php" class="menu-bawah__item">
        <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal</span>
      </a>
      <a href="daftar_anak.php" class="menu-bawah__item aktif" aria-current="page">
        <i class="bi bi-people" aria-hidden="true"></i> <span>Anak</span>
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
        if (backdrop) backdrop.classList.toggle("aktif", terbuka);
        document.body.style.overflow = terbuka ? "hidden" : "";
      }

      tombolBurger.addEventListener("click", function (e) {
        e.stopPropagation();
        setMenuTerbuka(!sidebar.classList.contains("terbuka"));
      });
      if (backdrop) backdrop.addEventListener("click", () => setMenuTerbuka(false));
      sidebar.querySelectorAll("a").forEach(link => {
        link.addEventListener("click", () => { if (window.innerWidth < 992) setMenuTerbuka(false); });
      });
      document.addEventListener("keydown", e => {
        if (e.key === "Escape" && sidebar.classList.contains("terbuka")) setMenuTerbuka(false);
      });
    });
  </script>
</body>
</html>