<?php
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "kripto_sandi.php";
wajib_peran(["Puskesmas"]);

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";

$pesan  = "";
$sukses = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $aksiForm = trim($_POST["aksi_form"] ?? "");

    if ($aksiForm === "tambah_akun") {
        $idAkunBaru   = trim($_POST["id_akun"] ?? "");
        $usernameBaru = trim($_POST["username"] ?? "");
        $namaBaru     = trim($_POST["nama_lengkap"] ?? "");
        $peranBaru    = trim($_POST["peran"] ?? "");
        $wilayahBaru  = trim($_POST["id_wilayah"] ?? "");
        $passwordBaru = (string) ($_POST["password"] ?? "");

        $peranValid = ["Kader", "Ketua Kader", "Bidan", "Puskesmas"];

        // Kecamatan/kelurahan diambil dari tabel wilayah (kolom ini wajib di tabel akun_kader_bidan)
        $kecSimpan = "";
        $kelSimpan = "";
        $wilayahDitemukan = true;
        if ($wilayahBaru !== "" && $peranBaru !== "Puskesmas") {
            $wilayahDitemukan = false;
            $stmtW = mysqli_prepare($conn, "SELECT kecamatan, kelurahan FROM wilayah WHERE id_wilayah = ? LIMIT 1");
            if ($stmtW) {
                mysqli_stmt_bind_param($stmtW, "s", $wilayahBaru);
                mysqli_stmt_execute($stmtW);
                $resW = mysqli_stmt_get_result($stmtW);
                if ($resW && ($rowW = mysqli_fetch_assoc($resW))) {
                    $kecSimpan = (string) $rowW["kecamatan"];
                    $kelSimpan = (string) $rowW["kelurahan"];
                    $wilayahDitemukan = true;
                }
                mysqli_stmt_close($stmtW);
            }
        }

        if ($idAkunBaru === "" || $usernameBaru === "" || $namaBaru === "" || !in_array($peranBaru, $peranValid, true)) {
            $pesan = "Lengkapi ID Akun, Username, Nama Lengkap, dan Peran yang valid.";
        } elseif (strlen($passwordBaru) < 6) {
            $pesan = "Password minimal 6 karakter.";
        } elseif (!$wilayahDitemukan) {
            $pesan = "ID Wilayah " . $wilayahBaru . " tidak ditemukan di tabel wilayah.";
        } else {
            $wilayahSimpan = ($peranBaru === "Puskesmas" || $wilayahBaru === "") ? null : $wilayahBaru;
            $hashPass      = hash_sandi($passwordBaru);
            $noHpSimpan    = "";

            $stmtIns = mysqli_prepare(
                $conn,
                "INSERT INTO akun_kader_bidan (id_akun, username, nama, role, id_wilayah, password_hash, no_hp, kecamatan, kelurahan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            if ($stmtIns) {
                mysqli_stmt_bind_param(
                    $stmtIns,
                    "sssssssss",
                    $idAkunBaru,
                    $usernameBaru,
                    $namaBaru,
                    $peranBaru,
                    $wilayahSimpan,
                    $hashPass,
                    $noHpSimpan,
                    $kecSimpan,
                    $kelSimpan
                );
                try {
                    mysqli_stmt_execute($stmtIns);

                    $aksiLog  = "INSERT";
                    $tabelLog = "akun_kader_bidan";
                    $ketLog   = "Tambah akun petugas: " . $usernameBaru . " (" . $peranBaru . ")";
                    $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

                    $stmtLog = mysqli_prepare(
                        $conn,
                        "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    if ($stmtLog) {
                        mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idAkunBaru, $ketLog, $ipLog);
                        mysqli_stmt_execute($stmtLog);
                        mysqli_stmt_close($stmtLog);
                    }

                    $sukses = "Akun petugas berhasil ditambahkan.";
                } catch (mysqli_sql_exception $e) {
                    $pesan = "Gagal menambah akun: " . $e->getMessage();
                }
                mysqli_stmt_close($stmtIns);
            }
        }
    }
}

$daftarAkun = [];
$stmtList = mysqli_prepare(
    $conn,
    "SELECT id_akun, username, nama AS nama_lengkap, role AS peran, id_wilayah
     FROM akun_kader_bidan
     ORDER BY role ASC, nama ASC"
);
if ($stmtList) {
    mysqli_stmt_execute($stmtList);
    $res = mysqli_stmt_get_result($stmtList);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $daftarAkun[] = $row;
    }
    mysqli_stmt_close($stmtList);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — kelola akun petugas Puskesmas, Bidan, dan Kader.">
  <meta name="theme-color" content="#0b3b44">
  <title>Kelola Akun Petugas — KANCIL</title>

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
          <h1 class="h4 mb-0">Kelola Akun Petugas</h1>
          <small class="teks-redup">Akun: <?= htmlspecialchars($idAkunAktif) ?> · Manajemen akses peran &amp; wilayah</small>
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
        <?php endif; ?>

        <p class="label-bagian">1. Tambah Akun Petugas Baru</p>

        <form method="POST" class="card p-4 mb-4">
          <input type="hidden" name="aksi_form" value="tambah_akun">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label" for="id_akun">ID Akun</label>
              <input id="id_akun" type="text" name="id_akun" class="form-control" required placeholder="Contoh: KDR-002">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="username">Username</label>
              <input id="username" type="text" name="username" class="form-control" required placeholder="Contoh: kader_wil01">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="nama_lengkap">Nama Lengkap</label>
              <input id="nama_lengkap" type="text" name="nama_lengkap" class="form-control" required placeholder="Nama petugas">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="peran">Peran</label>
              <select id="peran" name="peran" class="form-select" required>
                <option value="">-- Pilih Peran --</option>
                <option value="Kader">Kader</option>
                <option value="Ketua Kader">Ketua Kader</option>
                <option value="Bidan">Bidan</option>
                <option value="Puskesmas">Puskesmas</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="id_wilayah">ID Wilayah (opsional untuk Puskesmas)</label>
              <input id="id_wilayah" type="text" name="id_wilayah" class="form-control" placeholder="Contoh: WIL-0001 (kosongkan = semua wilayah)">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="password">Password Awal (min. 6 karakter)</label>
              <input id="password" type="password" name="password" class="form-control" minlength="6" required>
            </div>
          </div>

          <div class="mt-3">
            <button type="submit" class="tombol tombol--utama">
              <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Simpan Akun</span>
            </button>
          </div>
        </form>

        <p class="label-bagian">2. Daftar Akun Petugas (<?= count($daftarAkun) ?>)</p>

        <div class="card p-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th>ID Akun</th>
                  <th>Username</th>
                  <th>Nama Lengkap</th>
                  <th>Peran</th>
                  <th>Wilayah</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftarAkun)): ?>
                  <tr>
                    <td colspan="6" class="text-center teks-redup py-4">Belum ada data akun petugas.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarAkun as $ak): ?>
                    <tr>
                      <td><?= htmlspecialchars($ak["id_akun"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($ak["username"] ?? "-") ?></td>
                      <td><strong><?= htmlspecialchars($ak["nama_lengkap"] ?? "-") ?></strong></td>
                      <td><?= htmlspecialchars($ak["peran"] ?? "-") ?></td>
                      <td><?= htmlspecialchars(($ak["id_wilayah"] ?? "") !== "" ? $ak["id_wilayah"] : "Semua Wilayah") ?></td>
                      <td>
                        <a href="reset_akun.php?id=<?= urlencode($ak["id_akun"]) ?>" class="btn btn-sm btn-outline-secondary">
                          Reset Password
                        </a>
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