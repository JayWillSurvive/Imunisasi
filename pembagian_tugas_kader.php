<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif         = $_SESSION["peran"] ?? "";
$namaPengguna       = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif        = $_SESSION["id_akun"] ?? "";
$wilayahAkun        = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah      = ($peranAktif === "Puskesmas");
$bisaBagiTugasKader = in_array($peranAktif, ["Ketua Kader", "Puskesmas"], true);

if (!$bisaBagiTugasKader) {
    header("Location: index.php");
    exit;
}

$pesan  = "";
$sukses = "";

function ambil_kolom_tabel(mysqli $conn, string $namaTabel): array
{
    $kolom = [];
    $tabelAman = preg_replace("/[^a-zA-Z0-9_]/", "", $namaTabel);
    if ($tabelAman === "") {
        return $kolom;
    }
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `" . $tabelAman . "`");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            if (!empty($row["Field"])) {
                $kolom[] = $row["Field"];
            }
        }
        mysqli_free_result($res);
    }
    return $kolom;
}

function cek_tabel_ada(mysqli $conn, string $namaTabel): bool
{
    $tabelAman = preg_replace("/[^a-zA-Z0-9_]/", "", $namaTabel);
    if ($tabelAman === "") {
        return false;
    }
    $esc = mysqli_real_escape_string($conn, $tabelAman);
    $res = mysqli_query($conn, "SHOW TABLES LIKE '" . $esc . "'");
    $ada = ($res && mysqli_num_rows($res) > 0);
    if ($res) {
        mysqli_free_result($res);
    }
    return $ada;
}

$tabelAkun = cek_tabel_ada($conn, "akun_kader_bidan")
    ? "akun_kader_bidan"
    : (cek_tabel_ada($conn, "akun_petugas") ? "akun_petugas" : "");

$daftarKader = [];
if ($tabelAkun !== "") {
    $kolAkun  = ambil_kolom_tabel($conn, $tabelAkun);
    $kolId    = in_array("id_akun", $kolAkun, true) ? "id_akun" : (in_array("username", $kolAkun, true) ? "username" : $kolAkun[0]);
    $kolNama  = in_array("nama_lengkap", $kolAkun, true) ? "nama_lengkap" : (in_array("nama", $kolAkun, true) ? "nama" : $kolId);
    $kolPeran = in_array("peran", $kolAkun, true) ? "peran" : (in_array("role", $kolAkun, true) ? "role" : "");
    $kolWil   = in_array("id_wilayah", $kolAkun, true) ? "id_wilayah" : (in_array("kode_wilayah", $kolAkun, true) ? "kode_wilayah" : "");

    $sqlKader = "SELECT `" . $kolId . "` AS id_kader, `" . $kolNama . "` AS nama_kader"
        . ($kolWil !== "" ? ", `" . $kolWil . "` AS id_wilayah" : ", '' AS id_wilayah")
        . ($kolPeran !== "" ? ", `" . $kolPeran . "` AS peran" : ", 'Kader' AS peran")
        . " FROM `" . $tabelAkun . "` WHERE 1=1";

    $paramsK = [];
    $typesK  = "";
    if ($kolPeran !== "") {
        $sqlKader .= " AND LOWER(TRIM(`" . $kolPeran . "`)) = 'kader'";
    }
    if (in_array("status_akun", $kolAkun, true)) {
        $sqlKader .= " AND status_akun = 'Aktif'";
    }
    if (!$lintasWilayah && $wilayahAkun !== "" && $kolWil !== "") {
        $sqlKader .= " AND UPPER(TRIM(`" . $kolWil . "`)) = ?";
        $paramsK[] = strtoupper(trim($wilayahAkun));
        $typesK .= "s";
    }
    $sqlKader .= " ORDER BY `" . $kolNama . "` ASC";

    $stmtK = mysqli_prepare($conn, $sqlKader);
    if ($stmtK) {
        if ($typesK !== "") {
            mysqli_stmt_bind_param($stmtK, $typesK, ...$paramsK);
        }
        mysqli_stmt_execute($stmtK);
        $resK = mysqli_stmt_get_result($stmtK);
        while ($resK && ($rK = mysqli_fetch_assoc($resK))) {
            $daftarKader[] = $rK;
        }
        mysqli_stmt_close($stmtK);
    }
}

$daftarWilayah = [];
if (cek_tabel_ada($conn, "wilayah")) {
    $resW = mysqli_query($conn, "SELECT * FROM `wilayah` ORDER BY 1 ASC");
    if ($resW) {
        while ($rW = mysqli_fetch_assoc($resW)) {
            $kodeW = trim((string) ($rW["id_wilayah"] ?? ($rW["kode_wilayah"] ?? reset($rW))));
            $namaW = isset($rW["kelurahan"])
                ? trim($rW["kelurahan"] . " RW " . ($rW["rw"] ?? "-") . " / RT " . ($rW["rt"] ?? "-") . " (" . ($rW["kecamatan"] ?? "-") . ")")
                : trim((string) ($rW["nama_wilayah"] ?? ($rW["nama_kelurahan"] ?? ($rW["nama"] ?? $kodeW))));
            if ($kodeW !== "") {
                $daftarWilayah[$kodeW] = $namaW;
            }
        }
        mysqli_free_result($resW);
    }
}
if (empty($daftarWilayah)) {
    $resWilAnak = mysqli_query($conn, "SELECT DISTINCT id_wilayah FROM `anak` WHERE id_wilayah IS NOT NULL AND TRIM(id_wilayah) <> '' ORDER BY id_wilayah ASC");
    if ($resWilAnak) {
        while ($rWA = mysqli_fetch_assoc($resWilAnak)) {
            $kw = strtoupper(trim((string) $rWA["id_wilayah"]));
            $daftarWilayah[$kw] = $kw;
        }
        mysqli_free_result($resWilAnak);
    }
    if ($wilayahAkun !== "" && !isset($daftarWilayah[strtoupper($wilayahAkun)])) {
        $kwAkun = strtoupper(trim($wilayahAkun));
        $daftarWilayah[$kwAkun] = $kwAkun;
    }
}
if (!$lintasWilayah && $wilayahAkun !== "") {
    $kwFilter = strtoupper(trim($wilayahAkun));
    $daftarWilayah = array_filter(
        $daftarWilayah,
        fn($k) => strtoupper((string) $k) === $kwFilter,
        ARRAY_FILTER_USE_KEY
    );
}

$tabelTugas = cek_tabel_ada($conn, "pembagian_tugas_kader")
    ? "pembagian_tugas_kader"
    : (cek_tabel_ada($conn, "tugas_kader") ? "tugas_kader" : (cek_tabel_ada($conn, "pembagian_tugas") ? "pembagian_tugas" : ""));

$wilayahDipilih = strtoupper(trim($_POST["id_wilayah"] ?? ($_GET["wilayah"] ?? ($wilayahAkun !== "" ? $wilayahAkun : ""))));
$kaderDipilih   = trim($_POST["id_kader"] ?? "");
$jenisTugas     = trim($_POST["jenis_tugas"] ?? "Sweeping Imunisasi");
$tglTarget      = trim($_POST["tanggal_target"] ?? date("Y-m-d"));
$catatanTugas   = trim($_POST["catatan_tugas"] ?? "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $aksi = trim($_POST["aksi_form"] ?? "simpan_tugas");

    if ($aksi === "simpan_tugas") {
        if ($wilayahDipilih === "" || $kaderDipilih === "" || $jenisTugas === "" || $tglTarget === "") {
            $pesan = "Lengkapi Wilayah, Kader, Jenis Tugas, dan Tanggal Target.";
        } elseif (!$lintasWilayah && $wilayahAkun !== "" && $wilayahDipilih !== strtoupper(trim($wilayahAkun))) {
            $pesan = "Anda hanya dapat membagi tugas untuk wilayah " . $wilayahAkun . ".";
        } elseif ($tabelTugas === "") {
            $pesan = "Tabel pembagian tugas kader belum ditemukan di database. Buat tabel `tugas_kader` terlebih dahulu.";
        } else {
            $kolTugas    = ambil_kolom_tabel($conn, $tabelTugas);
            $idTugasBaru = "TGS-" . date("ymdHis") . "-" . random_int(10, 99);

            $dataInsert = [];
            if (in_array("id_tugas", $kolTugas, true)) {
                $dataInsert["id_tugas"] = $idTugasBaru;
            } elseif (in_array("id_pembagian", $kolTugas, true)) {
                $dataInsert["id_pembagian"] = $idTugasBaru;
            }

            foreach (["id_kader", "id_petugas", "id_akun"] as $colK) {
                if (in_array($colK, $kolTugas, true)) {
                    $dataInsert[$colK] = $kaderDipilih;
                    break;
                }
            }
            foreach (["id_wilayah", "kode_wilayah"] as $colW) {
                if (in_array($colW, $kolTugas, true)) {
                    $dataInsert[$colW] = $wilayahDipilih;
                    break;
                }
            }
            foreach (["jenis_tugas", "nama_tugas", "kegiatan", "judul_tugas"] as $colJ) {
                if (in_array($colJ, $kolTugas, true)) {
                    $dataInsert[$colJ] = $jenisTugas;
                    break;
                }
            }
            foreach (["tanggal_target", "tanggal_tugas", "tanggal_kunjungan", "tanggal"] as $colT) {
                if (in_array($colT, $kolTugas, true)) {
                    $dataInsert[$colT] = $tglTarget;
                    break;
                }
            }
            foreach (["status_tugas", "status"] as $colS) {
                if (in_array($colS, $kolTugas, true)) {
                    $dataInsert[$colS] = "Ditugaskan";
                    break;
                }
            }
            foreach (["catatan", "catatan_tugas", "keterangan"] as $colC) {
                if (in_array($colC, $kolTugas, true)) {
                    $dataInsert[$colC] = $catatanTugas !== "" ? $catatanTugas : null;
                    break;
                }
            }
            foreach (["dibuat_oleh", "id_ketua_kader", "id_penugas"] as $colP) {
                if (in_array($colP, $kolTugas, true)) {
                    $dataInsert[$colP] = $idAkunAktif;
                    break;
                }
            }

            if (empty($dataInsert)) {
                $pesan = "Struktur kolom tabel `" . $tabelTugas . "` belum sesuai.";
            } else {
                $kolList      = array_keys($dataInsert);
                $placeholders = implode(", ", array_fill(0, count($kolList), "?"));
                $kolSql       = "`" . implode("`, `", $kolList) . "`";
                $sqlIns       = "INSERT INTO `" . $tabelTugas . "` (" . $kolSql . ") VALUES (" . $placeholders . ")";

                $stmtIns = mysqli_prepare($conn, $sqlIns);
                if (!$stmtIns) {
                    $pesan = "Gagal menyiapkan query pembagian tugas: " . mysqli_error($conn);
                } else {
                    $typesIns = str_repeat("s", count($kolList));
                    $valsIns  = array_values($dataInsert);
                    mysqli_stmt_bind_param($stmtIns, $typesIns, ...$valsIns);

                    try {
                        mysqli_stmt_execute($stmtIns);

                        if (cek_tabel_ada($conn, "audit_log")) {
                            $aksiLog  = "INSERT";
                            $tabelLog = $tabelTugas;
                            $ketLog   = "Bagi tugas '" . $jenisTugas . "' kepada kader " . $kaderDipilih . " di wilayah " . $wilayahDipilih;
                            $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";
                            $stmtLog  = mysqli_prepare(
                                $conn,
                                "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                                 VALUES (?, ?, ?, ?, ?, ?)"
                            );
                            if ($stmtLog) {
                                mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idTugasBaru, $ketLog, $ipLog);
                                mysqli_stmt_execute($stmtLog);
                                mysqli_stmt_close($stmtLog);
                            }
                        }

                        $sukses = "Tugas berhasil dibagikan ke kader (" . $kaderDipilih . ") untuk wilayah " . $wilayahDipilih . ".";
                        $catatanTugas = "";
                    } catch (mysqli_sql_exception $e) {
                        $pesan = "Gagal menyimpan pembagian tugas: " . $e->getMessage();
                    }
                    mysqli_stmt_close($stmtIns);
                }
            }
        }
    } elseif ($aksi === "update_status") {
        $idTugasUpdate  = trim($_POST["id_tugas"] ?? "");
        $statusBaru     = trim($_POST["status_tugas"] ?? "");
        $statusValid    = ["Ditugaskan", "Berjalan", "Selesai", "Dibatalkan"];
        $kolTugasUpdate = $tabelTugas !== "" ? ambil_kolom_tabel($conn, $tabelTugas) : [];

        $colIdT = in_array("id_tugas", $kolTugasUpdate, true)
            ? "id_tugas"
            : (in_array("id_pembagian", $kolTugasUpdate, true) ? "id_pembagian" : "");
        $colStT = in_array("status_tugas", $kolTugasUpdate, true)
            ? "status_tugas"
            : (in_array("status", $kolTugasUpdate, true) ? "status" : "");

        if ($tabelTugas === "" || $colIdT === "" || $colStT === "") {
            $pesan = "Kolom status pada tabel tugas belum tersedia.";
        } elseif ($idTugasUpdate === "" || !in_array($statusBaru, $statusValid, true)) {
            $pesan = "Data atau status tugas tidak valid.";
        } else {
            $sqlUpd = "UPDATE `" . $tabelTugas . "` SET `" . $colStT . "` = ? WHERE `" . $colIdT . "` = ?";
            $stmtUpd = mysqli_prepare($conn, $sqlUpd);
            if ($stmtUpd) {
                mysqli_stmt_bind_param($stmtUpd, "ss", $statusBaru, $idTugasUpdate);
                try {
                    mysqli_stmt_execute($stmtUpd);

                    if (cek_tabel_ada($conn, "audit_log")) {
                        $aksiLog  = "UPDATE";
                        $tabelLog = $tabelTugas;
                        $ketLog   = "Ubah status tugas " . $idTugasUpdate . " menjadi '" . $statusBaru . "'";
                        $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";
                        $stmtLog  = mysqli_prepare(
                            $conn,
                            "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        if ($stmtLog) {
                            mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idTugasUpdate, $ketLog, $ipLog);
                            mysqli_stmt_execute($stmtLog);
                            mysqli_stmt_close($stmtLog);
                        }
                    }

                    $sukses = "Status tugas " . $idTugasUpdate . " diperbarui menjadi " . $statusBaru . ".";
                } catch (mysqli_sql_exception $e) {
                    $pesan = "Gagal memperbarui status tugas: " . $e->getMessage();
                }
                mysqli_stmt_close($stmtUpd);
            }
        }
    }
}

$daftarTugas = [];
$colIdT = "";
$colStT = "";
if ($tabelTugas !== "") {
    $kolTugas = ambil_kolom_tabel($conn, $tabelTugas);
    $colIdT   = in_array("id_tugas", $kolTugas, true)
        ? "id_tugas"
        : (in_array("id_pembagian", $kolTugas, true) ? "id_pembagian" : "");
    $colStT   = in_array("status_tugas", $kolTugas, true)
        ? "status_tugas"
        : (in_array("status", $kolTugas, true) ? "status" : "");
    $colWilT  = in_array("id_wilayah", $kolTugas, true) ? "id_wilayah" : (in_array("kode_wilayah", $kolTugas, true) ? "kode_wilayah" : "");

    $sqlT = "SELECT * FROM `" . $tabelTugas . "` WHERE 1=1";
    $paramsT = [];
    $typesT  = "";

    if (!$lintasWilayah && $wilayahAkun !== "" && $colWilT !== "") {
        $sqlT .= " AND UPPER(TRIM(`" . $colWilT . "`)) = ?";
        $paramsT[] = strtoupper(trim($wilayahAkun));
        $typesT .= "s";
    } elseif ($wilayahDipilih !== "" && $colWilT !== "") {
        $sqlT .= " AND UPPER(TRIM(`" . $colWilT . "`)) = ?";
        $paramsT[] = $wilayahDipilih;
        $typesT .= "s";
    }

    $sqlT .= " ORDER BY 1 DESC LIMIT 50";
    $stmtT = mysqli_prepare($conn, $sqlT);
    if ($stmtT) {
        if ($typesT !== "") {
            mysqli_stmt_bind_param($stmtT, $typesT, ...$paramsT);
        }
        mysqli_stmt_execute($stmtT);
        $resT = mysqli_stmt_get_result($stmtT);
        while ($resT && ($rT = mysqli_fetch_assoc($resT))) {
            $daftarTugas[] = $rT;
        }
        mysqli_stmt_close($stmtT);
    }
}

$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — pembagian tugas kader per wilayah.">
  <meta name="theme-color" content="#0b3b44">
  <title>Pembagi Tugas Kader — KANCIL</title>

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
        <a href="index.php" class="menu-samping__item">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <?php if ($bisaTambahAnak): ?>
          <a href="tambah_anak.php" class="menu-samping__item">
            <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
          </a>
        <?php endif; ?>
        <a href="pembagian_tugas_kader.php" class="menu-samping__item aktif">
          <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
        </a>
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
            <h1 class="h4 mb-0">Pembagi Tugas Kader per Wilayah</h1>
            <small class="teks-redup">
              Koordinator: <?= htmlspecialchars($idAkunAktif) ?> · Cakupan: <?= htmlspecialchars($lintasWilayah ? "Semua Wilayah" : ($wilayahAkun ?: "Sesuai wilayah")) ?>
            </small>
          </div>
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

        <p class="label-bagian">1. Form Pembagian Tugas Kader</p>

        <form method="POST" class="card p-4 mb-4">
          <input type="hidden" name="aksi_form" value="simpan_tugas">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label" for="id_wilayah">Wilayah</label>
              <select id="id_wilayah" name="id_wilayah" class="form-select" required>
                <option value="">-- Pilih Wilayah --</option>
                <?php foreach ($daftarWilayah as $kodeW => $namaW): ?>
                  <option value="<?= htmlspecialchars($kodeW) ?>" <?= $wilayahDipilih === (string) $kodeW ? "selected" : "" ?>>
                    <?= htmlspecialchars($kodeW . ($namaW !== $kodeW ? " — " . $namaW : "")) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="id_kader">Kader</label>
              <select id="id_kader" name="id_kader" class="form-select" required>
                <option value="">-- Pilih Kader --</option>
                <?php foreach ($daftarKader as $kdr): ?>
                  <option value="<?= htmlspecialchars($kdr["id_kader"]) ?>" <?= $kaderDipilih === (string) $kdr["id_kader"] ? "selected" : "" ?>>
                    <?= htmlspecialchars($kdr["nama_kader"] . " (" . $kdr["id_kader"] . ")") ?>
                    <?= !empty($kdr["id_wilayah"]) ? " · " . htmlspecialchars($kdr["id_wilayah"]) : "" ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="tanggal_target">Tanggal Target</label>
              <input id="tanggal_target" type="date" name="tanggal_target" class="form-control" value="<?= htmlspecialchars($tglTarget) ?>" required>
            </div>

            <div class="col-md-5">
              <label class="form-label" for="jenis_tugas">Jenis Tugas / Sweeping</label>
              <select id="jenis_tugas" name="jenis_tugas" class="form-select" required>
                <?php foreach (["Sweeping Imunisasi", "Pendataan Sasaran Baru", "Kunjungan Anak Terlewat", "Pendampingan Posyandu"] as $jt): ?>
                  <option value="<?= $jt ?>" <?= $jenisTugas === $jt ? "selected" : "" ?>><?= $jt ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-7">
              <label class="form-label" for="catatan_tugas">Catatan / Target RT/RW (Opsional)</label>
              <input id="catatan_tugas" type="text" name="catatan_tugas" class="form-control" value="<?= htmlspecialchars($catatanTugas) ?>" placeholder="Contoh: Fokus RT 01-03, balita belum lengkap DPT-HB-Hib">
            </div>
          </div>

          <div class="mt-3">
            <button type="submit" class="tombol tombol--utama">
              <i class="bi bi-check2-circle" aria-hidden="true"></i> <span>Simpan Pembagian Tugas</span>
            </button>
          </div>
        </form>

        <p class="label-bagian">2. Daftar Tugas Kader (<?= count($daftarTugas) ?>)</p>

        <div class="card p-3">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th>Wilayah</th>
                  <th>Kader</th>
                  <th>Tugas</th>
                  <th>Tanggal</th>
                  <th>Status</th>
                  <th>Catatan</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftarTugas)): ?>
                  <tr>
                    <td colspan="7" class="text-center teks-redup py-4">Belum ada data pembagian tugas yang tercatat.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarTugas as $tg): ?>
                    <?php
                    $idRow = $colIdT !== "" ? ($tg[$colIdT] ?? "") : "";
                    $wRow  = $tg["id_wilayah"] ?? ($tg["kode_wilayah"] ?? "-");
                    $kRow  = $tg["id_kader"] ?? ($tg["id_petugas"] ?? ($tg["id_akun"] ?? "-"));
                    $jRow  = $tg["jenis_tugas"] ?? ($tg["nama_tugas"] ?? ($tg["kegiatan"] ?? "-"));
                    $tRow  = $tg["tanggal_target"] ?? ($tg["tanggal_tugas"] ?? ($tg["tanggal_kunjungan"] ?? ($tg["tanggal"] ?? "-")));
                    $sRow  = $colStT !== "" ? ($tg[$colStT] ?? "Ditugaskan") : "Ditugaskan";
                    $cRow  = $tg["catatan"] ?? ($tg["catatan_tugas"] ?? ($tg["keterangan"] ?? "-"));
                    ?>
                    <tr>
                      <td><?= htmlspecialchars((string) $wRow) ?></td>
                      <td><strong><?= htmlspecialchars((string) $kRow) ?></strong></td>
                      <td><?= htmlspecialchars((string) $jRow) ?></td>
                      <td><?= htmlspecialchars((string) $tRow) ?></td>
                      <td><?= htmlspecialchars((string) $sRow) ?></td>
                      <td><?= htmlspecialchars((string) ($cRow ?: "-")) ?></td>
                      <td>
                        <?php if ($idRow !== "" && $colStT !== ""): ?>
                          <form method="POST" class="d-flex gap-1 align-items-center">
                            <input type="hidden" name="aksi_form" value="update_status">
                            <input type="hidden" name="id_tugas" value="<?= htmlspecialchars((string) $idRow) ?>">
                            <select name="status_tugas" class="form-select form-select-sm" style="min-width: 120px;">
                              <?php foreach (["Ditugaskan", "Berjalan", "Selesai", "Dibatalkan"] as $stOpt): ?>
                                <option value="<?= $stOpt ?>" <?= (string) $sRow === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                              <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Simpan</button>
                          </form>
                        <?php else: ?>
                          <span class="teks-redup">-</span>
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
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <?php if ($bisaTambahAnak): ?>
        <a href="tambah_anak.php" class="menu-bawah__item">
          <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah</span>
        </a>
      <?php endif; ?>
      <a href="pembagian_tugas_kader.php" class="menu-bawah__item aktif">
        <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Bagi Tugas</span>
      </a>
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