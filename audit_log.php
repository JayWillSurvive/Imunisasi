<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_peran(["Puskesmas"]);

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";

$sql = "SELECT id_log, waktu, id_akun, aksi, nama_tabel, id_record, keterangan, ip_address
        FROM audit_log
        ORDER BY id_log DESC
        LIMIT 100";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die("Query audit log gagal disiapkan: " . mysqli_error($conn));
}

mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$daftarLog = [];
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $daftarLog[] = $row;
}
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — audit log sistem.">
  <meta name="theme-color" content="#0b3b44">
  <title>Audit Log Sistem — KANCIL</title>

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
        <a href="kelola_akun.php" class="menu-samping__item">
          <i class="bi bi-people" aria-hidden="true"></i> <span>Kelola Akun Petugas</span>
        </a>
        <a href="audit_log.php" class="menu-samping__item aktif">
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
          <h1 class="h4 mb-0">Audit Log Sistem</h1>
          <small class="teks-redup">Akun: <?= htmlspecialchars($idAkunAktif) ?> · Menampilkan maksimal 100 catatan terbaru</small>
        </div>
        <a href="index.php" class="tombol tombol--garis text-decoration-none">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <p class="label-bagian">Riwayat Aktivitas (<?= count($daftarLog) ?>)</p>

        <div class="card p-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th class="text-nowrap">ID Log</th>
                  <th class="text-nowrap">Waktu</th>
                  <th class="text-nowrap">ID Akun</th>
                  <th class="text-nowrap">Aksi</th>
                  <th class="text-nowrap">Tabel</th>
                  <th class="text-nowrap">ID Record</th>
                  <th>Keterangan</th>
                  <th class="text-nowrap">IP</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftarLog)): ?>
                  <tr>
                    <td colspan="8" class="text-center teks-redup py-4">Belum ada catatan audit log.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarLog as $log): ?>
                    <tr>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["id_log"] ?? "-")) ?></td>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["waktu"] ?? "-")) ?></td>
                      <td class="text-nowrap"><strong><?= htmlspecialchars((string) ($log["id_akun"] ?? "-")) ?></strong></td>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["aksi"] ?? "-")) ?></td>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["nama_tabel"] ?? "-")) ?></td>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["id_record"] ?? "-")) ?></td>
                      <td><?= htmlspecialchars((string) ($log["keterangan"] ?? "-")) ?></td>
                      <td class="text-nowrap"><?= htmlspecialchars((string) ($log["ip_address"] ?? "-")) ?></td>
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
      <a href="audit_log.php" class="menu-bawah__item aktif">
        <i class="bi bi-journal-text" aria-hidden="true"></i> <span>Audit</span>
      </a>
      <a href="logout.php" class="menu-bawah__item">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
      </a>
    </nav>
  </div>
</body>
</html>