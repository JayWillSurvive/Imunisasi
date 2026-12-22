<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif         = $_SESSION["peran"] ?? "";
$namaPengguna       = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif        = $_SESSION["id_akun"] ?? "";
$wilayahAkun        = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah      = ($peranAktif === "Puskesmas");
$bisaTambahAnak     = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan"], true);
$bisaEditAnak       = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan"], true);
$bisaAksesImunisasi = !in_array($peranAktif, ["Kader", "Ketua Kader"], true);
$bisaCatatRiwayat   = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);
$cari               = trim($_GET["cari"] ?? "");

$pesan  = "";
$sukses = "";

// Ambil daftar vaksin dari tabel jenis_vaksin untuk dropdown form
$daftarVaksin = [];
$resVaksin = mysqli_query(
    $conn,
    "SELECT id_vaksin, nama_vaksin, jadwal_usia AS usia_anjuran
     FROM jenis_vaksin
     ORDER BY id_vaksin ASC"
);
if ($resVaksin) {
    while ($rowV = mysqli_fetch_assoc($resVaksin)) {
        $daftarVaksin[] = $rowV;
    }
    mysqli_free_result($resVaksin);
}

// Proses simpan riwayat imunisasi baru langsung dari web
if ($_SERVER["REQUEST_METHOD"] === "POST" && $bisaCatatRiwayat) {
    $aksiForm = trim($_POST["aksi_form"] ?? "");

    if ($aksiForm === "tambah_riwayat") {
        $idRiwayatInput  = strtoupper(trim($_POST["id_riwayat"] ?? ""));
        $idAnakInput     = strtoupper(trim($_POST["id_anak"] ?? ""));
        $idVaksinInput   = strtoupper(trim($_POST["id_vaksin"] ?? ""));
        $tglPemberian    = trim($_POST["tanggal_pemberian"] ?? date("Y-m-d"));
        $statusPemberian = trim($_POST["status_pemberian"] ?? "Diberikan");
        $lokasiInput    = trim($_POST["lokasi_pemberian"] ?? "Posyandu");
        $noBatchInput   = trim($_POST["no_batch"] ?? "");

        $statusValid = ["Diberikan", "Belum Diberikan", "Tertunda", "Belum Jatuh Tempo"];
        $lokasiValid = ["Posyandu", "Puskesmas", "Klinik"];

        if ($idAnakInput === "" || $idVaksinInput === "" || $tglPemberian === "") {
            $pesan = "Lengkapi ID Anak, Jenis Vaksin, dan Tanggal Pemberian.";
        } elseif (!in_array($statusPemberian, $statusValid, true)) {
            $pesan = "Status pemberian imunisasi tidak valid.";
        } elseif (!in_array($lokasiInput, $lokasiValid, true)) {
            $pesan = "Tempat layanan tidak valid.";
        } elseif ($idRiwayatInput !== "" && strlen($idRiwayatInput) > 12) {
            $pesan = "ID Riwayat maksimal 12 karakter (contoh: RWT-010001).";
        } else {
            // 1. Cek data anak & wilayahnya
            $stmtAnak = mysqli_prepare($conn, "SELECT id_wilayah FROM anak WHERE id_anak = ? LIMIT 1");
            $anakAda = false;
            $wilayahAnak = "";
            if ($stmtAnak) {
                mysqli_stmt_bind_param($stmtAnak, "s", $idAnakInput);
                mysqli_stmt_execute($stmtAnak);
                $resAnak = mysqli_stmt_get_result($stmtAnak);
                if ($resAnak && ($rowAnak = mysqli_fetch_assoc($resAnak))) {
                    $anakAda = true;
                    $wilayahAnak = strtoupper(trim($rowAnak["id_wilayah"] ?? ""));
                }
                mysqli_stmt_close($stmtAnak);
            }

            // 2. Cek apakah id_vaksin valid di tabel jenis_vaksin
            $stmtVak = mysqli_prepare($conn, "SELECT nama_vaksin FROM jenis_vaksin WHERE id_vaksin = ? LIMIT 1");
            $vaksinAda = false;
            $namaVaksinTerpilih = $idVaksinInput;
            if ($stmtVak) {
                mysqli_stmt_bind_param($stmtVak, "s", $idVaksinInput);
                mysqli_stmt_execute($stmtVak);
                $resVak = mysqli_stmt_get_result($stmtVak);
                if ($resVak && ($rowVak = mysqli_fetch_assoc($resVak))) {
                    $vaksinAda = true;
                    $namaVaksinTerpilih = $rowVak["nama_vaksin"] ?? $idVaksinInput;
                }
                mysqli_stmt_close($stmtVak);
            }

            if (!$anakAda) {
                $pesan = "Data anak dengan ID " . $idAnakInput . " tidak ditemukan.";
            } elseif (!$lintasWilayah && $wilayahAkun !== "" && $wilayahAnak !== strtoupper(trim($wilayahAkun))) {
                $pesan = "Anda tidak dapat mencatat riwayat imunisasi untuk anak di luar wilayah " . $wilayahAkun . ".";
            } elseif (!$vaksinAda) {
                $pesan = "Jenis vaksin dengan ID " . $idVaksinInput . " tidak terdaftar di tabel jenis_vaksin.";
            } else {
                if ($idRiwayatInput === "") {
                    $idRiwayatFinal = id_berikutnya($conn, "riwayat_imunisasi", "id_riwayat", "RWT-", 6);
                } else {
                    $idRiwayatFinal = $idRiwayatInput;
                }

                $idPetugasFinal = null;
                if ($idAkunAktif !== "") {
                    $stmtPetugas = mysqli_prepare($conn, "SELECT id_akun FROM akun_kader_bidan WHERE id_akun = ? LIMIT 1");
                    if ($stmtPetugas) {
                        mysqli_stmt_bind_param($stmtPetugas, "s", $idAkunAktif);
                        mysqli_stmt_execute($stmtPetugas);
                        $resPetugas = mysqli_stmt_get_result($stmtPetugas);
                        if ($resPetugas && mysqli_fetch_assoc($resPetugas)) {
                            $idPetugasFinal = $idAkunAktif;
                        }
                        mysqli_stmt_close($stmtPetugas);
                    }
                }

                // Sesuai skema: tanggal_pemberian & no_batch hanya terisi jika dosis sudah diberikan
                $tglPemberianFinal = ($statusPemberian === "Diberikan") ? $tglPemberian : null;
                $batchFinal        = ($statusPemberian === "Diberikan" && $noBatchInput !== "") ? $noBatchInput : null;

                $stmtIns = mysqli_prepare(
                    $conn,
                    "INSERT INTO riwayat_imunisasi
                        (id_riwayat, id_anak, id_vaksin, tanggal_jadwal, status_dosis, tanggal_pemberian, no_batch, petugas_id, lokasi_pemberian)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                if ($stmtIns) {
                    mysqli_stmt_bind_param(
                        $stmtIns,
                        "sssssssss",
                        $idRiwayatFinal,
                        $idAnakInput,
                        $idVaksinInput,
                        $tglPemberian,
                        $statusPemberian,
                        $tglPemberianFinal,
                        $batchFinal,
                        $idPetugasFinal,
                        $lokasiInput
                    );

                    try {
                        mysqli_stmt_execute($stmtIns);

                        $aksiLog  = "INSERT";
                        $tabelLog = "riwayat_imunisasi";
                        $ketLog   = "Catat riwayat vaksin " . $namaVaksinTerpilih . " (" . $idVaksinInput . ") untuk " . $idAnakInput;
                        $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

                        $stmtLog = mysqli_prepare(
                            $conn,
                            "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        if ($stmtLog) {
                            $akunLog = $idAkunAktif !== "" ? $idAkunAktif : null;
                            mysqli_stmt_bind_param($stmtLog, "ssssss", $akunLog, $aksiLog, $tabelLog, $idRiwayatFinal, $ketLog, $ipLog);
                            mysqli_stmt_execute($stmtLog);
                            mysqli_stmt_close($stmtLog);
                        }

                        $sukses = "Riwayat imunisasi (" . $idRiwayatFinal . " - " . $namaVaksinTerpilih . ") berhasil disimpan.";
                    } catch (mysqli_sql_exception $e) {
                        $pesan = "Gagal menyimpan riwayat imunisasi: " . $e->getMessage();
                    }

                    mysqli_stmt_close($stmtIns);
                }
            }
        }
    }
}

// Query rekap jumlah riwayat per anak
$sql = "SELECT a.id_anak,
               a.nama AS nama_anak,
               a.id_wilayah,
               a.status_anak,
               COUNT(r.id_riwayat) AS jumlah_riwayat
        FROM anak a
        LEFT JOIN riwayat_imunisasi r ON a.id_anak = r.id_anak
        WHERE 1=1";

$params = [];
$types  = "";

if (!$lintasWilayah && $wilayahAkun !== "") {
    $sql .= " AND UPPER(TRIM(a.id_wilayah)) = ?";
    $params[] = strtoupper(trim($wilayahAkun));
    $types .= "s";
}

if ($cari !== "") {
    $sql .= " AND (a.id_anak LIKE ? OR a.nama LIKE ? OR COALESCE(a.id_wilayah, '') LIKE ?)";
    $like = "%" . $cari . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

$sql .= " GROUP BY a.id_anak, a.nama, a.id_wilayah, a.status_anak
          ORDER BY a.id_anak ASC";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die("Query rekap imunisasi gagal disiapkan: " . mysqli_error($conn));
}
if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$resultRekap = mysqli_stmt_get_result($stmt);

$barisRekap = [];
$totalAnakRekap = 0;
$totalRiwayatRekap = 0;
while ($row = mysqli_fetch_assoc($resultRekap)) {
    $barisRekap[] = $row;
    $totalAnakRekap++;
    $totalRiwayatRekap += (int) ($row["jumlah_riwayat"] ?? 0);
}
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — rekap status imunisasi anak.">
  <meta name="theme-color" content="#0b3b44">
  <title>Rekap Status Imunisasi Anak — KANCIL</title>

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
        <?php if ($bisaTambahAnak): ?>
          <a href="tambah_anak.php" class="menu-samping__item">
            <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
          </a>
        <?php endif; ?>
        <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
          <a href="pembagian_tugas_kader.php" class="menu-samping__item">
            <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
          </a>
        <?php endif; ?>
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="rekap_imunisasi.php" class="menu-samping__item aktif">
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
          <?= (!$lintasWilayah && $wilayahAkun !== "") ? " · " . htmlspecialchars($wilayahAkun) : ($lintasWilayah ? " · Semua Wilayah" : "") ?>
        </small>
      </div>
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Rekap Status Imunisasi Anak</h1>
          <small class="teks-redup">
            Petugas: <?= htmlspecialchars($idAkunAktif) ?> · Peran: <?= htmlspecialchars($peranAktif) ?>
            <?= (!$lintasWilayah && $wilayahAkun !== "") ? " · Wilayah: " . htmlspecialchars($wilayahAkun) : "" ?>
          </small>
        </div>
        <a href="index.php" class="tombol tombol--garis">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali ke Beranda</span>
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

        <?php if ($bisaCatatRiwayat): ?>
          <p class="label-bagian">1. Catat Riwayat Imunisasi Anak</p>

          <form method="POST" class="card p-4 mb-4">
            <input type="hidden" name="aksi_form" value="tambah_riwayat">
            <div class="row g-3">
              <div class="col-md-3">
                <label class="form-label" for="id_riwayat">ID Riwayat (Opsional)</label>
                <input
                  id="id_riwayat"
                  type="text"
                  name="id_riwayat"
                  class="form-control"
                  placeholder="Otomatis jika kosong (mis. RWT-010001)"
                >
              </div>
              <div class="col-md-3">
                <label class="form-label" for="id_anak">ID Anak</label>
                <input
                  id="id_anak"
                  type="text"
                  name="id_anak"
                  class="form-control"
                  required
                  placeholder="Contoh: ANAK-1001"
                >
              </div>
              <div class="col-md-3">
                <label class="form-label" for="id_vaksin">Jenis Vaksin</label>
                <select id="id_vaksin" name="id_vaksin" class="form-select" required>
                  <option value="">-- Pilih Vaksin --</option>
                  <?php foreach ($daftarVaksin as $vak): ?>
                    <option value="<?= htmlspecialchars($vak["id_vaksin"]) ?>">
                      <?= htmlspecialchars($vak["id_vaksin"] . " — " . $vak["nama_vaksin"]) ?>
                      <?= !empty($vak["usia_anjuran"]) ? " (" . htmlspecialchars($vak["usia_anjuran"]) . ")" : "" ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label" for="tanggal_pemberian">Tanggal Pemberian</label>
                <input
                  id="tanggal_pemberian"
                  type="date"
                  name="tanggal_pemberian"
                  class="form-control"
                  value="<?= htmlspecialchars(date("Y-m-d")) ?>"
                  required
                >
              </div>
              <div class="col-md-3">
                <label class="form-label" for="status_pemberian">Status Pemberian</label>
                <select id="status_pemberian" name="status_pemberian" class="form-select">
                  <?php foreach (["Diberikan", "Belum Diberikan", "Tertunda", "Belum Jatuh Tempo"] as $stP): ?>
                    <option value="<?= $stP ?>"><?= $stP ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label" for="lokasi_pemberian">Tempat Layanan</label>
                <select id="lokasi_pemberian" name="lokasi_pemberian" class="form-select">
                  <?php foreach (["Posyandu", "Puskesmas", "Klinik"] as $lk): ?>
                    <option value="<?= $lk ?>"><?= $lk ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="no_batch">No. Batch Vaksin (Opsional)</label>
                <input
                  id="no_batch"
                  type="text"
                  name="no_batch"
                  class="form-control"
                  maxlength="20"
                  placeholder="Contoh: BT-12345 (hanya disimpan jika status Diberikan)"
                >
              </div>
            </div>

            <div class="mt-3">
              <button type="submit" class="tombol tombol--utama">
                <i class="bi bi-check2-square" aria-hidden="true"></i> <span>Simpan Riwayat Imunisasi</span>
              </button>
            </div>
          </form>
        <?php endif; ?>

        <p class="label-bagian">2. Pencarian Data</p>

        <form method="GET" class="card p-3 mb-4">
          <div class="row g-2 align-items-center">
            <div class="col-md-7">
              <input
                type="text"
                name="cari"
                class="form-control"
                value="<?= htmlspecialchars($cari) ?>"
                placeholder="Cari ID, nama anak, atau wilayah..."
              >
            </div>
            <div class="col-md-5 d-flex gap-2">
              <button type="submit" class="tombol tombol--utama">
                <i class="bi bi-search" aria-hidden="true"></i> <span>Cari</span>
              </button>
              <a href="rekap_imunisasi.php" class="tombol tombol--garis text-decoration-none">Reset</a>
            </div>
          </div>
        </form>

        <p class="label-bagian">3. Tabel Rekap Imunisasi</p>

        <div class="card p-3 mb-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th>ID Anak</th>
                  <th>Nama Anak</th>
                  <th>Wilayah</th>
                  <th>Status Anak</th>
                  <th>Jumlah Riwayat</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($barisRekap)): ?>
                  <tr>
                    <td colspan="6" class="text-center teks-redup py-4">Tidak ada data rekap yang sesuai.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($barisRekap as $row): ?>
                    <tr>
                      <td><?= htmlspecialchars($row["id_anak"]) ?></td>
                      <td><strong><?= htmlspecialchars($row["nama_anak"]) ?></strong></td>
                      <td><?= htmlspecialchars($row["id_wilayah"] ?? "-") ?></td>
                      <td><?= htmlspecialchars($row["status_anak"]) ?></td>
                      <td><?= htmlspecialchars((string) $row["jumlah_riwayat"]) ?></td>
                      <td>
                        <?php if ($bisaAksesImunisasi): ?>
                          <a href="imunisasi_anak.php?id=<?= urlencode($row["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
                            Imunisasi
                          </a>
                        <?php endif; ?>
                        <?php if ($bisaEditAnak): ?>
                          <a href="edit_anak.php?id=<?= urlencode($row["id_anak"]) ?>" class="btn btn-sm btn-outline-secondary">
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

        <div class="card p-3">
          <p class="mb-0 teks-redup">
            Total Anak Ditampilkan: <strong><?= $totalAnakRekap ?></strong> ·
            Total Riwayat Imunisasi: <strong><?= $totalRiwayatRekap ?></strong>
          </p>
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
      <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
        <a href="pembagian_tugas_kader.php" class="menu-bawah__item">
          <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Bagi Tugas</span>
        </a>
      <?php endif; ?>
      <a href="jadwal_kunjungan.php" class="menu-bawah__item">
        <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal</span>
      </a>
      <a href="rekap_imunisasi.php" class="menu-bawah__item aktif">
        <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap</span>
      </a>
      <a href="logout.php" class="menu-bawah__item">
        <i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span>Keluar</span>
      </a>
    </nav>
  </div>
</body>
</html>