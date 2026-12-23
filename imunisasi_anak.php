<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif    = $_SESSION["peran"] ?? "";
$namaPengguna  = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif   = $_SESSION["id_akun"] ?? "";
$wilayahAkun   = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah = ($peranAktif === "Puskesmas");
$bisaInputImun = !in_array($peranAktif, ["Kader", "Ketua Kader"], true);

$idAnak = trim($_GET["id"] ?? ($_POST["id_anak"] ?? ""));
if ($idAnak === "") {
    header("Location: rekap_imunisasi.php");
    exit;
}

$pesan  = "";
$sukses = "";

$dataAnak = null;
$stmtAnak = mysqli_prepare(
    $conn,
    "SELECT id_anak, nama, jenis_kelamin, tanggal_lahir, id_wilayah, status_anak
     FROM anak WHERE id_anak = ? LIMIT 1"
);
if ($stmtAnak) {
    mysqli_stmt_bind_param($stmtAnak, "s", $idAnak);
    mysqli_stmt_execute($stmtAnak);
    $res = mysqli_stmt_get_result($stmtAnak);
    if ($res && ($row = mysqli_fetch_assoc($res))) $dataAnak = $row;
    mysqli_stmt_close($stmtAnak);
}

if (!$dataAnak) {
    $pesan = "Data anak dengan ID " . $idAnak . " tidak ditemukan.";
} elseif (!$lintasWilayah && $wilayahAkun !== "" && ($dataAnak["id_wilayah"] ?? "") !== $wilayahAkun) {
    $pesan = "Anda tidak memiliki akses ke riwayat imunisasi anak di luar wilayah " . $wilayahAkun . ".";
    $dataAnak = null;
}

$daftarVaksin = [];
$resVaksin = mysqli_query($conn, "SELECT id_vaksin, nama_vaksin, jadwal_usia FROM jenis_vaksin ORDER BY id_vaksin ASC");
if ($resVaksin) {
    while ($rowV = mysqli_fetch_assoc($resVaksin)) $daftarVaksin[] = $rowV;
    mysqli_free_result($resVaksin);
}
$idVaksinValid = array_column($daftarVaksin, "id_vaksin");

$tempatValid = ["Posyandu", "Puskesmas", "Klinik"];
$statusValid = ["Diberikan", "Belum Diberikan", "Tertunda", "Belum Jatuh Tempo"];

if ($_SERVER["REQUEST_METHOD"] === "POST" && $dataAnak && $bisaInputImun) {
    $aksiForm = trim($_POST["aksi_form"] ?? "");
    if ($aksiForm === "tambah_imunisasi") {
        $idVaksin    = trim($_POST["id_vaksin"] ?? "");
        $tglInput    = trim($_POST["tanggal"] ?? "");
        $tempatLay   = trim($_POST["lokasi_pemberian"] ?? "Posyandu");
        $statusDosis = trim($_POST["status_dosis"] ?? "Diberikan");
        $noBatch     = trim($_POST["no_batch"] ?? "");

        if ($idVaksin === "" || $tglInput === "") {
            $pesan = "Lengkapi Jenis Vaksin dan Tanggal.";
        } elseif (!in_array($idVaksin, $idVaksinValid, true)) {
            $pesan = "Jenis vaksin tidak terdaftar.";
        } elseif (!in_array($tempatLay, $tempatValid, true)) {
            $pesan = "Tempat layanan tidak valid.";
        } elseif (!in_array($statusDosis, $statusValid, true)) {
            $pesan = "Status imunisasi tidak valid.";
        } else {
            $idRiwayat    = id_berikutnya($conn, "riwayat_imunisasi", "id_riwayat", "RWT-", 6);
            $tglPemberian = ($statusDosis === "Diberikan") ? $tglInput : null;
            $batchSimpan  = ($statusDosis === "Diberikan" && $noBatch !== "") ? $noBatch : null;

            $stmtIns = mysqli_prepare(
                $conn,
                "INSERT INTO riwayat_imunisasi
                    (id_riwayat, id_anak, id_vaksin, tanggal_jadwal, status_dosis, tanggal_pemberian, no_batch, petugas_id, lokasi_pemberian)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmtIns) {
                mysqli_stmt_bind_param(
                    $stmtIns, "sssssssss",
                    $idRiwayat, $idAnak, $idVaksin, $tglInput,
                    $statusDosis, $tglPemberian, $batchSimpan, $idAkunAktif, $tempatLay
                );
                try {
                    mysqli_stmt_execute($stmtIns);
                    $stmtLog = mysqli_prepare(
                        $conn,
                        "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address) VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    if ($stmtLog) {
                        $aksiLog = "INSERT"; $tabelLog = "riwayat_imunisasi";
                        $ketLog = "Catat imunisasi " . $idVaksin . " (" . $statusDosis . ") untuk anak " . $idAnak;
                        $ipLog = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";
                        mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idRiwayat, $ketLog, $ipLog);
                        mysqli_stmt_execute($stmtLog);
                        mysqli_stmt_close($stmtLog);
                    }
                    $sukses = "Catatan imunisasi (" . $idRiwayat . ") berhasil disimpan.";
                } catch (mysqli_sql_exception $e) {
                    $pesan = "Gagal menyimpan catatan imunisasi: " . $e->getMessage();
                }
                mysqli_stmt_close($stmtIns);
            }
        }
    }
}

$checklistSudah = [];
$checklistBelum = [];
if ($dataAnak) {
    $sqlChecklistAnak = "
        SELECT
            v.id_vaksin, v.nama_vaksin, v.jadwal_usia,
            MAX(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN 1 ELSE 0 END) AS sudah_diberikan,
            MAX(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN r.tanggal_pemberian END) AS tgl_pemberian,
            MAX(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN r.no_batch END) AS no_batch
        FROM jenis_vaksin v
        LEFT JOIN riwayat_imunisasi r ON r.id_vaksin = v.id_vaksin AND r.id_anak = ?
        GROUP BY v.id_vaksin, v.nama_vaksin, v.jadwal_usia
        ORDER BY v.id_vaksin ASC
    ";
    $stmtChk = mysqli_prepare($conn, $sqlChecklistAnak);
    if ($stmtChk) {
        mysqli_stmt_bind_param($stmtChk, "s", $idAnak);
        mysqli_stmt_execute($stmtChk);
        $resChk = mysqli_stmt_get_result($stmtChk);
        while ($resChk && ($rowChk = mysqli_fetch_assoc($resChk))) {
            if ((int) $rowChk["sudah_diberikan"] === 1) $checklistSudah[] = $rowChk;
            else $checklistBelum[] = $rowChk;
        }
        mysqli_stmt_close($stmtChk);
    }
}

$riwayatList = [];
if ($dataAnak) {
    $stmtRiwayat = mysqli_prepare(
        $conn,
        "SELECT r.id_riwayat, v.nama_vaksin, r.tanggal_jadwal, r.tanggal_pemberian,
                r.lokasi_pemberian, r.status_dosis, r.no_batch
         FROM riwayat_imunisasi r
         LEFT JOIN jenis_vaksin v ON v.id_vaksin = r.id_vaksin
         WHERE r.id_anak = ? ORDER BY r.tanggal_jadwal DESC, r.id_riwayat DESC"
    );
    if ($stmtRiwayat) {
        mysqli_stmt_bind_param($stmtRiwayat, "s", $idAnak);
        mysqli_stmt_execute($stmtRiwayat);
        $res = mysqli_stmt_get_result($stmtRiwayat);
        while ($res && ($row = mysqli_fetch_assoc($res))) $riwayatList[] = $row;
        mysqli_stmt_close($stmtRiwayat);
    }
}

$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0b3b44">
  <title>Imunisasi Anak — KANCIL</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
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
      <?php $menuAktif = "rekap_imunisasi.php"; require __DIR__ . "/menu_samping.php"; ?>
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
        <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
          <a href="pembagian_tugas_kader.php" class="menu-samping__item">
            <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
          </a>
        <?php endif; ?>
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="daftar_anak.php" class="menu-samping__item">
          <i class="bi bi-people" aria-hidden="true"></i> <span>Daftar Anak</span>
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
          <?= $lintasWilayah ? " · Semua Wilayah" : ($wilayahAkun !== "" ? " · " . htmlspecialchars($wilayahAkun) : "") ?>
        </small>
      </div>
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Imunisasi Anak</h1>
          <small class="teks-redup">ID Anak: <?= htmlspecialchars($idAnak) ?> · Petugas: <?= htmlspecialchars($idAkunAktif) ?></small>
        </div>
        <a href="rekap_imunisasi.php" class="tombol tombol--garis">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali ke Rekap</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <?php if ($pesan !== ""): ?>
          <div class="pesan-galat mb-3" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> <span><?= htmlspecialchars($pesan) ?></span></div>
        <?php endif; ?>
        <?php if ($sukses !== ""): ?>
          <div class="alert alert-success mb-3" role="alert"><i class="bi bi-check-circle" aria-hidden="true"></i> <?= htmlspecialchars($sukses) ?></div>
        <?php endif; ?>

        <?php if ($dataAnak): ?>
          <p class="label-bagian">1. Profil Singkat Anak</p>
          <div class="card p-3 mb-4">
            <div class="row g-3">
              <div class="col-md-4">
                <small class="teks-redup d-block">Nama Lengkap</small>
                <strong><?= htmlspecialchars($dataAnak["nama"] ?? "-") ?></strong>
                <small class="d-block teks-redup"><?= htmlspecialchars($dataAnak["id_anak"]) ?></small>
              </div>
              <div class="col-md-2"><small class="teks-redup d-block">Jenis Kelamin</small><strong><?= htmlspecialchars($dataAnak["jenis_kelamin"] ?? "-") ?></strong></div>
              <div class="col-md-2"><small class="teks-redup d-block">Tanggal Lahir</small><strong><?= htmlspecialchars($dataAnak["tanggal_lahir"] ?? "-") ?></strong></div>
              <div class="col-md-2"><small class="teks-redup d-block">Wilayah</small><strong><?= htmlspecialchars($dataAnak["id_wilayah"] ?? "-") ?></strong></div>
              <div class="col-md-2"><small class="teks-redup d-block">Status</small><strong><?= htmlspecialchars($dataAnak["status_anak"] ?? "-") ?></strong></div>
            </div>
          </div>

          <?php if ($bisaInputImun): ?>
            <p class="label-bagian">2. Catat Pemberian Imunisasi</p>
            <form method="POST" class="card p-4 mb-4">
              <input type="hidden" name="aksi_form" value="tambah_imunisasi">
              <input type="hidden" name="id_anak" value="<?= htmlspecialchars($idAnak) ?>">
              <div class="row g-3">
                <div class="col-md-5">
                  <label class="form-label" for="id_vaksin">Jenis Vaksin</label>
                  <select id="id_vaksin" name="id_vaksin" class="form-select" required>
                    <option value="">-- Pilih Vaksin --</option>
                    <?php foreach ($daftarVaksin as $vak): ?>
                      <option value="<?= htmlspecialchars($vak["id_vaksin"]) ?>">
                        <?= htmlspecialchars($vak["id_vaksin"] . " — " . $vak["nama_vaksin"] . " (" . $vak["jadwal_usia"] . ")") ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label" for="tanggal">Tanggal</label>
                  <input id="tanggal" type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars(date("Y-m-d")) ?>" required>
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="status_dosis">Status</label>
                  <select id="status_dosis" name="status_dosis" class="form-select">
                    <?php foreach ($statusValid as $st): ?><option value="<?= $st ?>"><?= $st ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="lokasi_pemberian">Tempat Layanan</label>
                  <select id="lokasi_pemberian" name="lokasi_pemberian" class="form-select">
                    <?php foreach ($tempatValid as $tp): ?><option value="<?= $tp ?>"><?= $tp ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-8">
                  <label class="form-label" for="no_batch">No. Batch Vaksin (Opsional, jika sudah diberikan)</label>
                  <input id="no_batch" type="text" name="no_batch" class="form-control" maxlength="20" placeholder="Contoh: BT-12345">
                </div>
              </div>
              <div class="mt-3">
                <button type="submit" class="tombol tombol--utama">
                  <i class="bi bi-check-lg" aria-hidden="true"></i> <span>Simpan Imunisasi</span>
                </button>
              </div>
            </form>
          <?php endif; ?>

          <p class="label-bagian"><?= $bisaInputImun ? "3." : "2." ?> Checklist Vaksin Anak</p>
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <strong class="text-success"><i class="bi bi-check-square-fill" aria-hidden="true"></i> Sudah Diberikan</strong>
                  <span class="badge bg-success-subtle text-success"><?= count($checklistSudah) ?></span>
                </div>
                <?php if (empty($checklistSudah)): ?>
                  <small class="teks-redup">Belum ada vaksin yang tercatat diberikan.</small>
                <?php else: ?>
                  <ul class="list-group list-group-flush">
                    <?php foreach ($checklistSudah as $item): ?>
                      <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                        <div>
                          <i class="bi bi-check2 text-success me-1" aria-hidden="true"></i>
                          <strong><?= htmlspecialchars($item["nama_vaksin"]) ?></strong>
                          <div class="small teks-redup">
                            <?= htmlspecialchars($item["id_vaksin"]) ?>
                            <?= !empty($item["tgl_pemberian"]) ? " · " . htmlspecialchars($item["tgl_pemberian"]) : "" ?>
                            <?= !empty($item["no_batch"]) ? " · Batch: " . htmlspecialchars($item["no_batch"]) : "" ?>
                          </div>
                        </div>
                        <span class="badge bg-success-subtle text-success">Sudah</span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
            <div class="col-md-6">
              <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <strong class="text-secondary"><i class="bi bi-square" aria-hidden="true"></i> Belum Diberikan</strong>
                  <span class="badge bg-secondary-subtle text-secondary"><?= count($checklistBelum) ?></span>
                </div>
                <?php if (empty($checklistBelum)): ?>
                  <small class="text-success fw-semibold">Semua vaksin di daftar master sudah diberikan.</small>
                <?php else: ?>
                  <ul class="list-group list-group-flush">
                    <?php foreach ($checklistBelum as $item): ?>
                      <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                        <div>
                          <i class="bi bi-dash-square text-secondary me-1" aria-hidden="true"></i>
                          <strong><?= htmlspecialchars($item["nama_vaksin"]) ?></strong>
                          <div class="small teks-redup">
                            <?= htmlspecialchars($item["id_vaksin"]) ?>
                            <?= !empty($item["jadwal_usia"]) ? " · Jadwal: " . htmlspecialchars($item["jadwal_usia"]) : "" ?>
                          </div>
                        </div>
                        <span class="badge bg-secondary-subtle text-secondary">Belum</span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <p class="label-bagian"><?= $bisaInputImun ? "4." : "3." ?> Riwayat Imunisasi (<?= count($riwayatList) ?>)</p>
          <div class="card p-3">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead>
                  <tr>
                    <th>ID</th><th>Tgl. Jadwal</th><th>Tgl. Pemberian</th><th>Vaksin</th><th>Tempat</th><th>Status</th><th>No. Batch</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($riwayatList)): ?>
                    <tr><td colspan="7" class="text-center teks-redup py-4">Belum ada riwayat imunisasi tercatat untuk anak ini.</td></tr>
                  <?php else: ?>
                    <?php foreach ($riwayatList as $rw): ?>
                      <tr>
                        <td><?= htmlspecialchars($rw["id_riwayat"] ?? "-") ?></td>
                        <td><?= htmlspecialchars($rw["tanggal_jadwal"] ?? "-") ?></td>
                        <td><?= htmlspecialchars($rw["tanggal_pemberian"] ?? "-") ?></td>
                        <td><strong><?= htmlspecialchars($rw["nama_vaksin"] ?? "-") ?></strong></td>
                        <td><?= htmlspecialchars($rw["lokasi_pemberian"] ?? "-") ?></td>
                        <td><?= htmlspecialchars($rw["status_dosis"] ?? "-") ?></td>
                        <td><?= htmlspecialchars($rw["no_batch"] ?? "-") ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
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
      <a href="daftar_anak.php" class="menu-bawah__item">
        <i class="bi bi-people" aria-hidden="true"></i> <span>Anak</span>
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