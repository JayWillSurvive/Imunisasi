<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_peran(["Puskesmas"]);

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";

$periodeDipilih = trim($_GET["periode"] ?? "semua");
if (!in_array($periodeDipilih, ["semua", "bulan_ini"], true)) {
    $periodeDipilih = "semua";
}

$wilayahDipilih = strtoupper(trim($_GET["wilayah"] ?? "ALL"));
$exportMode     = strtolower(trim($_GET["export"] ?? ""));

function ambil_kolom_rekap(mysqli $conn, string $namaTabel): array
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

function cek_tabel_rekap(mysqli $conn, string $namaTabel): bool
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

function normalisasi_nama_vaksin(string $nama): string
{
    $trimmed = trim($nama);
    $key = strtolower(preg_replace("/[^a-z0-9]+/", "", $trimmed));
    $peta = [
        "vac001" => "Hepatitis B (HB-0)",
        "hb0"    => "Hepatitis B (HB-0)",
        "vac002" => "BCG",
        "bcg"    => "BCG",
        "vac003" => "DPT-HB-Hib 1",
        "dpt1"   => "DPT-HB-Hib 1",
    ];
    return $peta[$key] ?? $trimmed;
}

$totalAnak      = 0;
$totalJadwal    = 0;
$totalImunisasi = 0;
$totalPetugas   = 0;

$stmtAnak = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM anak");
if ($stmtAnak) {
    mysqli_stmt_execute($stmtAnak);
    $res = mysqli_stmt_get_result($stmtAnak);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalAnak = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtAnak);
}

$stmtJadwal = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM jadwal_kunjungan");
if ($stmtJadwal) {
    mysqli_stmt_execute($stmtJadwal);
    $res = mysqli_stmt_get_result($stmtJadwal);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalJadwal = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtJadwal);
}

$stmtImun = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM riwayat_imunisasi");
if ($stmtImun) {
    mysqli_stmt_execute($stmtImun);
    $res = mysqli_stmt_get_result($stmtImun);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalImunisasi = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtImun);
}

$stmtAkun = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM akun_kader_bidan");
if ($stmtAkun) {
    mysqli_stmt_execute($stmtAkun);
    $res = mysqli_stmt_get_result($stmtAkun);
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $totalPetugas = (int) ($row["jml"] ?? 0);
    }
    mysqli_stmt_close($stmtAkun);
}

$daftarWilayah = [];
$stmtDaftarWil = mysqli_prepare(
    $conn,
    "SELECT DISTINCT COALESCE(NULLIF(TRIM(id_wilayah), ''), 'Tanpa Wilayah') AS wilayah
     FROM anak
     ORDER BY wilayah ASC"
);
if ($stmtDaftarWil) {
    mysqli_stmt_execute($stmtDaftarWil);
    $resDW = mysqli_stmt_get_result($stmtDaftarWil);
    while ($resDW && ($rowDW = mysqli_fetch_assoc($resDW))) {
        $daftarWilayah[] = (string) ($rowDW["wilayah"] ?? "");
    }
    mysqli_stmt_close($stmtDaftarWil);
}

$kolJadwal = ambil_kolom_rekap($conn, "jadwal_kunjungan");
$colTglJ   = in_array("tanggal_kunjungan", $kolJadwal, true)
    ? "tanggal_kunjungan"
    : (in_array("tanggal_jadwal", $kolJadwal, true)
        ? "tanggal_jadwal"
        : (in_array("tanggal", $kolJadwal, true) ? "tanggal" : ""));

$kolRiwayat = ambil_kolom_rekap($conn, "riwayat_imunisasi");
$colTglR    = in_array("tanggal_pemberian", $kolRiwayat, true)
    ? "tanggal_pemberian"
    : (in_array("tanggal_imunisasi", $kolRiwayat, true)
        ? "tanggal_imunisasi"
        : (in_array("tanggal", $kolRiwayat, true) ? "tanggal" : ""));
$colVaksin  = in_array("id_vaksin", $kolRiwayat, true)
    ? "id_vaksin"
    : (in_array("nama_vaksin", $kolRiwayat, true)
        ? "nama_vaksin"
        : (in_array("jenis_vaksin", $kolRiwayat, true)
            ? "jenis_vaksin"
            : (in_array("vaksin", $kolRiwayat, true) ? "vaksin" : "")));
$colStatusR = in_array("status_dosis", $kolRiwayat, true)
    ? "status_dosis"
    : (in_array("status_pemberian", $kolRiwayat, true)
        ? "status_pemberian"
        : (in_array("status_imunisasi", $kolRiwayat, true)
            ? "status_imunisasi"
            : (in_array("status", $kolRiwayat, true) ? "status" : "")));

$awalBulan  = date("Y-m-01");
$akhirBulan = date("Y-m-t");

$joinJadwalSql = "SELECT id_anak, COUNT(*) AS jml_jadwal FROM jadwal_kunjungan";
$paramsJ = [];
$typesJ  = "";
if ($periodeDipilih === "bulan_ini" && $colTglJ !== "") {
    $joinJadwalSql .= " WHERE `" . $colTglJ . "` BETWEEN ? AND ?";
    $paramsJ[] = $awalBulan;
    $paramsJ[] = $akhirBulan;
    $typesJ .= "ss";
}
$joinJadwalSql .= " GROUP BY id_anak";

$joinRiwayatSql = "SELECT id_anak, COUNT(*) AS jml_imunisasi FROM riwayat_imunisasi";
$paramsR = [];
$typesR  = "";
if ($periodeDipilih === "bulan_ini" && $colTglR !== "") {
    $joinRiwayatSql .= " WHERE `" . $colTglR . "` BETWEEN ? AND ?";
    $paramsR[] = $awalBulan;
    $paramsR[] = $akhirBulan;
    $typesR .= "ss";
}
$joinRiwayatSql .= " GROUP BY id_anak";

$rekapWilayah = [];
$sqlWil = "SELECT w.wilayah,
                  COUNT(DISTINCT w.id_anak) AS jml_anak,
                  SUM(CASE WHEN w.status_anak = 'Aktif' THEN 1 ELSE 0 END) AS jml_aktif,
                  COALESCE(SUM(j_agg.jml_jadwal), 0) AS jml_jadwal,
                  COALESCE(SUM(ri_agg.jml_imunisasi), 0) AS jml_imunisasi
           FROM (
               SELECT id_anak,
                      COALESCE(NULLIF(TRIM(id_wilayah), ''), 'Tanpa Wilayah') AS wilayah,
                      status_anak
               FROM anak
           ) w
           LEFT JOIN (" . $joinJadwalSql . ") j_agg ON w.id_anak = j_agg.id_anak
           LEFT JOIN (" . $joinRiwayatSql . ") ri_agg ON w.id_anak = ri_agg.id_anak
           WHERE 1=1";

$paramsWil = array_merge($paramsJ, $paramsR);
$typesWil  = $typesJ . $typesR;

if ($wilayahDipilih !== "" && $wilayahDipilih !== "ALL") {
    $sqlWil .= " AND UPPER(TRIM(w.wilayah)) = ?";
    $paramsWil[] = $wilayahDipilih;
    $typesWil .= "s";
}
$sqlWil .= " GROUP BY w.wilayah ORDER BY w.wilayah ASC";

$stmtWil = mysqli_prepare($conn, $sqlWil);
if ($stmtWil) {
    if ($typesWil !== "") {
        mysqli_stmt_bind_param($stmtWil, $typesWil, ...$paramsWil);
    }
    mysqli_stmt_execute($stmtWil);
    $res = mysqli_stmt_get_result($stmtWil);
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $rekapWilayah[] = $row;
    }
    mysqli_stmt_close($stmtWil);
}

$sumWilAnak      = 0;
$sumWilAktif     = 0;
$sumWilJadwal    = 0;
$sumWilImunisasi = 0;
foreach ($rekapWilayah as $rw) {
    $sumWilAnak      += (int) ($rw["jml_anak"] ?? 0);
    $sumWilAktif     += (int) ($rw["jml_aktif"] ?? 0);
    $sumWilJadwal    += (int) ($rw["jml_jadwal"] ?? 0);
    $sumWilImunisasi += (int) ($rw["jml_imunisasi"] ?? 0);
}

$tabelMasterVaksin = cek_tabel_rekap($conn, "jenis_vaksin")
    ? "jenis_vaksin"
    : (cek_tabel_rekap($conn, "vaksin")
        ? "vaksin"
        : (cek_tabel_rekap($conn, "master_vaksin") ? "master_vaksin" : ""));

$joinMasterSql  = "";
$selectLabelVak = "TRIM(ri.`" . $colVaksin . "`)";
if ($tabelMasterVaksin !== "" && $colVaksin === "id_vaksin") {
    $kolMaster = ambil_kolom_rekap($conn, $tabelMasterVaksin);
    $colIdM = in_array("id_vaksin", $kolMaster, true) ? "id_vaksin" : "";
    $colNmM = in_array("nama_vaksin", $kolMaster, true)
        ? "nama_vaksin"
        : (in_array("jenis_vaksin", $kolMaster, true)
            ? "jenis_vaksin"
            : (in_array("nama", $kolMaster, true) ? "nama" : ""));
    if ($colIdM !== "" && $colNmM !== "") {
        $joinMasterSql  = " LEFT JOIN `" . $tabelMasterVaksin . "` mv ON TRIM(ri.`id_vaksin`) = TRIM(mv.`" . $colIdM . "`)";
        $selectLabelVak = "COALESCE(NULLIF(TRIM(mv.`" . $colNmM . "`), ''), TRIM(ri.`id_vaksin`))";
    }
}

// Daftar vaksin diambil dari tabel master (jenis_vaksin); cadangan 3 vaksin jika tabel master tidak ada
$vaksinStandar = [];
if (isset($colIdM, $colNmM) && $colIdM !== "" && $colNmM !== "") {
    $resMV = mysqli_query(
        $conn,
        "SELECT TRIM(`" . $colNmM . "`) AS nama_v FROM `" . $tabelMasterVaksin . "` ORDER BY `" . $colIdM . "` ASC"
    );
    if ($resMV) {
        while ($rMV = mysqli_fetch_assoc($resMV)) {
            $nmV = normalisasi_nama_vaksin((string) ($rMV["nama_v"] ?? ""));
            if ($nmV !== "") {
                $vaksinStandar[] = $nmV;
            }
        }
        mysqli_free_result($resMV);
    }
}
if (empty($vaksinStandar)) {
    $vaksinStandar = ["Hepatitis B (HB-0)", "BCG", "DPT-HB-Hib 1"];
}

$sasaranVaksin = $sumWilAnak;
$petaVaksin    = [];
foreach ($vaksinStandar as $namaVs) {
    $petaVaksin[$namaVs] = [
        "vaksin"   => $namaVs,
        "sasaran"  => $sasaranVaksin,
        "divaksin" => 0,
        "terlewat" => 0,
        "ditunda"  => 0,
        "menolak"  => 0,
        "sisa"     => $sasaranVaksin,
    ];
}

if ($colVaksin !== "") {
    $exprDivaksin = $colStatusR !== ""
        ? "SUM(CASE WHEN LOWER(TRIM(ri.`" . $colStatusR . "`)) IN ('sudah diberikan', 'sudah', 'divaksin', 'tervaksin', 'selesai', 'diberikan', 'aktif') OR ri.`" . $colStatusR . "` IS NULL OR TRIM(ri.`" . $colStatusR . "`) = '' THEN 1 ELSE 0 END)"
        : "COUNT(*)";
    $exprDitunda = $colStatusR !== ""
        ? "SUM(CASE WHEN LOWER(TRIM(ri.`" . $colStatusR . "`)) LIKE '%tunda%' THEN 1 ELSE 0 END)"
        : "0";
    $exprMenolak = $colStatusR !== ""
        ? "SUM(CASE WHEN LOWER(TRIM(ri.`" . $colStatusR . "`)) LIKE '%tolak%' THEN 1 ELSE 0 END)"
        : "0";
    $exprTerlewat = $colStatusR !== ""
        ? "SUM(CASE WHEN LOWER(TRIM(ri.`" . $colStatusR . "`)) LIKE '%lewat%' OR LOWER(TRIM(ri.`" . $colStatusR . "`)) LIKE '%terlambat%' OR LOWER(TRIM(ri.`" . $colStatusR . "`)) = 'belum diberikan' THEN 1 ELSE 0 END)"
        : "0";

    $sqlVaksin = "SELECT " . $selectLabelVak . " AS label_vaksin,
                         TRIM(ri.`" . $colVaksin . "`) AS kode_vaksin,
                         " . $exprDivaksin . " AS telah_divaksin,
                         " . $exprDitunda . " AS ditunda,
                         " . $exprMenolak . " AS menolak,
                         " . $exprTerlewat . " AS terlewat
                  FROM riwayat_imunisasi ri
                  LEFT JOIN anak a ON ri.id_anak = a.id_anak
                  " . $joinMasterSql . "
                  WHERE ri.`" . $colVaksin . "` IS NOT NULL AND TRIM(ri.`" . $colVaksin . "`) <> ''";

    $paramsVak = [];
    $typesVak  = "";
    if ($periodeDipilih === "bulan_ini" && $colTglR !== "") {
        $sqlVaksin .= " AND ri.`" . $colTglR . "` BETWEEN ? AND ?";
        $paramsVak[] = $awalBulan;
        $paramsVak[] = $akhirBulan;
        $typesVak .= "ss";
    }
    if ($wilayahDipilih !== "" && $wilayahDipilih !== "ALL") {
        $sqlVaksin .= " AND UPPER(TRIM(COALESCE(NULLIF(TRIM(a.id_wilayah), ''), 'Tanpa Wilayah'))) = ?";
        $paramsVak[] = $wilayahDipilih;
        $typesVak .= "s";
    }
    $sqlVaksin .= " GROUP BY label_vaksin, kode_vaksin ORDER BY label_vaksin ASC";

    $stmtVak = mysqli_prepare($conn, $sqlVaksin);
    if ($stmtVak) {
        if ($typesVak !== "") {
            mysqli_stmt_bind_param($stmtVak, $typesVak, ...$paramsVak);
        }
        mysqli_stmt_execute($stmtVak);
        $resVak = mysqli_stmt_get_result($stmtVak);
        while ($resVak && ($rowVak = mysqli_fetch_assoc($resVak))) {
            $rawLabel = trim((string) ($rowVak["label_vaksin"] ?? ""));
            $rawKode  = trim((string) ($rowVak["kode_vaksin"] ?? ""));
            $namaVak  = normalisasi_nama_vaksin($rawLabel !== "" ? $rawLabel : $rawKode);
            if ($namaVak === "") {
                continue;
            }

            if (!isset($petaVaksin[$namaVak])) {
                $petaVaksin[$namaVak] = [
                    "vaksin"   => $namaVak,
                    "sasaran"  => $sasaranVaksin,
                    "divaksin" => 0,
                    "terlewat" => 0,
                    "ditunda"  => 0,
                    "menolak"  => 0,
                    "sisa"     => $sasaranVaksin,
                ];
            }

            $petaVaksin[$namaVak]["divaksin"] += (int) ($rowVak["telah_divaksin"] ?? 0);
            $petaVaksin[$namaVak]["terlewat"] += (int) ($rowVak["terlewat"] ?? 0);
            $petaVaksin[$namaVak]["ditunda"]  += (int) ($rowVak["ditunda"] ?? 0);
            $petaVaksin[$namaVak]["menolak"]  += (int) ($rowVak["menolak"] ?? 0);
        }
        mysqli_stmt_close($stmtVak);
    }
}

foreach ($petaVaksin as &$itemVak) {
    $terpakai = (int) $itemVak["divaksin"] + (int) $itemVak["terlewat"] + (int) $itemVak["ditunda"] + (int) $itemVak["menolak"];
    $itemVak["sisa"] = max(0, $sasaranVaksin - $terpakai);
}
unset($itemVak);

$rekapVaksin = array_values($petaVaksin);

$labelWilayah = ($wilayahDipilih === "" || $wilayahDipilih === "ALL")
    ? "Seluruh Wilayah"
    : "Wilayah " . $wilayahDipilih;

$labelPeriode = ($periodeDipilih === "bulan_ini")
    ? "Bulan berjalan (" . date("M Y") . ")"
    : "Semua periode (posisi hari ini)";

if ($exportMode === "excel") {
    $namaFile = "rekap_semua_kegiatan_" . date("Ymd_His") . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"" . $namaFile . "\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "\xEF\xBB\xBF";
    echo "<table border='1'>";
    echo "<tr><th colspan='5'>KANCIL — REKAP SEMUA KEGIATAN PER WILAYAH (" . htmlspecialchars($labelWilayah) . ")</th></tr>";
    echo "<tr><td colspan='5'>Periode: " . htmlspecialchars($labelPeriode) . " · Dicetak oleh: " . htmlspecialchars($namaPengguna) . " (" . htmlspecialchars($idAkunAktif) . ") · Tanggal: " . htmlspecialchars(date("Y-m-d H:i")) . "</td></tr>";
    echo "<tr>
            <th>Wilayah</th>
            <th>Total Anak</th>
            <th>Anak Aktif</th>
            <th>Jadwal Kunjungan</th>
            <th>Catatan Imunisasi</th>
          </tr>";
    foreach ($rekapWilayah as $rw) {
        echo "<tr>
                <td>" . htmlspecialchars((string) ($rw["wilayah"] ?? "-")) . "</td>
                <td>" . (int) ($rw["jml_anak"] ?? 0) . "</td>
                <td>" . (int) ($rw["jml_aktif"] ?? 0) . "</td>
                <td>" . (int) ($rw["jml_jadwal"] ?? 0) . "</td>
                <td>" . (int) ($rw["jml_imunisasi"] ?? 0) . "</td>
              </tr>";
    }
    echo "<tr>
            <th>Total</th>
            <th>" . $sumWilAnak . "</th>
            <th>" . $sumWilAktif . "</th>
            <th>" . $sumWilJadwal . "</th>
            <th>" . $sumWilImunisasi . "</th>
          </tr>";
    echo "</table><br>";

    echo "<table border='1'>";
    echo "<tr><th colspan='7'>KANCIL — REKAP IMUNISASI PER JENIS VAKSIN (" . htmlspecialchars($labelWilayah) . ")</th></tr>";
    echo "<tr>
            <th>Jenis Vaksin</th>
            <th>Sasaran</th>
            <th>Telah Divaksin</th>
            <th>Terlewat</th>
            <th>Ditunda</th>
            <th>Menolak</th>
            <th>Belum / Sisa Sasaran</th>
          </tr>";
    foreach ($rekapVaksin as $rv) {
        echo "<tr>
                <td>" . htmlspecialchars((string) $rv["vaksin"]) . "</td>
                <td>" . (int) $rv["sasaran"] . "</td>
                <td>" . (int) $rv["divaksin"] . "</td>
                <td>" . (int) $rv["terlewat"] . "</td>
                <td>" . (int) $rv["ditunda"] . "</td>
                <td>" . (int) $rv["menolak"] . "</td>
                <td>" . (int) $rv["sisa"] . "</td>
              </tr>";
    }
    echo "</table>";
    exit;
}

if ($exportMode === "csv") {
    $namaFile = "rekap_semua_kegiatan_" . date("Ymd_His") . ".csv";
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"" . $namaFile . "\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    $out = fopen("php://output", "w");
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ["REKAP PER WILAYAH (" . $labelPeriode . ")"]);
    fputcsv($out, ["Wilayah", "Total Anak", "Anak Aktif", "Jadwal Kunjungan", "Catatan Imunisasi"]);
    foreach ($rekapWilayah as $rw) {
        fputcsv($out, [
            $rw["wilayah"] ?? "-",
            (int) ($rw["jml_anak"] ?? 0),
            (int) ($rw["jml_aktif"] ?? 0),
            (int) ($rw["jml_jadwal"] ?? 0),
            (int) ($rw["jml_imunisasi"] ?? 0),
        ]);
    }
    fputcsv($out, ["Total", $sumWilAnak, $sumWilAktif, $sumWilJadwal, $sumWilImunisasi]);
    fputcsv($out, []);
    fputcsv($out, ["REKAP PER JENIS VAKSIN (" . $labelPeriode . ")"]);
    fputcsv($out, ["Jenis Vaksin", "Sasaran", "Telah Divaksin", "Terlewat", "Ditunda", "Menolak", "Belum / Sisa Sasaran"]);
    foreach ($rekapVaksin as $rv) {
        fputcsv($out, [
            $rv["vaksin"],
            $rv["sasaran"],
            $rv["divaksin"],
            $rv["terlewat"],
            $rv["ditunda"],
            $rv["menolak"],
            $rv["sisa"],
        ]);
    }
    fclose($out);
    exit;
}

$queryExport = http_build_query([
    "periode" => $periodeDipilih,
    "wilayah" => $wilayahDipilih,
]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — rekapitulasi seluruh kegiatan dan wilayah.">
  <meta name="theme-color" content="#0b3b44">
  <title>Rekap Semua Kegiatan — KANCIL</title>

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
        <a href="jadwal_kunjungan.php" class="menu-samping__item">
          <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
        </a>
        <a href="rekap_imunisasi.php" class="menu-samping__item">
          <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap Imunisasi</span>
        </a>
        <a href="rekap_semua_kegiatan.php" class="menu-samping__item aktif" aria-current="page">
          <i class="bi bi-bar-chart-line" aria-hidden="true"></i> <span>Rekap Semua Kegiatan</span>
        </a>
        <a href="kelola_akun.php" class="menu-samping__item">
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
            <h1 class="h4 mb-0">Rekap Semua Kegiatan</h1>
            <small class="teks-redup">Akun: <?= htmlspecialchars($idAkunAktif) ?> · Cakupan: <?= htmlspecialchars($labelWilayah) ?></small>
          </div>
        </div>

        <a href="index.php" class="tombol tombol--garis tanpa-cetak">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
        <div class="hanya-cetak kepala-cetak mb-3">
          <h1>Rekap Semua Kegiatan — KANCIL</h1>
          <p class="teks-redup mb-0">
            Cakupan: <?= htmlspecialchars($labelWilayah) ?> · Periode: <?= htmlspecialchars($labelPeriode) ?> · Dicetak oleh: <?= htmlspecialchars($namaPengguna) ?> (<?= htmlspecialchars($idAkunAktif) ?>) · <?= htmlspecialchars(date("d/m/Y H:i")) ?>
          </p>
        </div>

        <div class="kartu tanpa-cetak">
          <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
              <label class="form-label" for="periode">Periode</label>
              <select id="periode" name="periode" class="form-select" onchange="this.form.submit()">
                <option value="semua" <?= $periodeDipilih === "semua" ? "selected" : "" ?>>Semua periode (posisi hari ini)</option>
                <option value="bulan_ini" <?= $periodeDipilih === "bulan_ini" ? "selected" : "" ?>>Bulan berjalan</option>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label" for="wilayah">Wilayah</label>
              <select id="wilayah" name="wilayah" class="form-select" onchange="this.form.submit()">
                <option value="ALL" <?= ($wilayahDipilih === "" || $wilayahDipilih === "ALL") ? "selected" : "" ?>>Seluruh Wilayah</option>
                <?php foreach ($daftarWilayah as $wOpt): ?>
                  <?php $wUpper = strtoupper(trim($wOpt)); ?>
                  <option value="<?= htmlspecialchars($wUpper) ?>" <?= $wilayahDipilih === $wUpper ? "selected" : "" ?>>
                    <?= htmlspecialchars($wOpt) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label d-block">Ekspor &amp; Cetak Laporan</label>
              <div class="d-flex flex-wrap gap-2">
                <button type="button" onclick="window.print()" class="tombol tombol--bahaya tombol--kecil">
                  <i class="bi bi-printer" aria-hidden="true"></i> <span>Cetak / PDF</span>
                </button>
                <a href="?<?= htmlspecialchars($queryExport) ?>&amp;export=excel" class="tombol tombol--utama tombol--kecil">
                  <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> <span>Excel</span>
                </a>
                <a href="?<?= htmlspecialchars($queryExport) ?>&amp;export=csv" class="tombol tombol--garis tombol--kecil">
                  <i class="bi bi-filetype-csv" aria-hidden="true"></i> <span>CSV</span>
                </a>
              </div>
            </div>
          </form>
        </div>

        <p class="label-bagian">1. Ringkasan Lintas Wilayah</p>

        <div class="grid-ringkas mb-4">
          <div class="kartu-ringkas" data-warna="biru">
            <span class="kartu-ringkas__angka"><?= $totalAnak ?></span>
            <span class="kartu-ringkas__label">Total Anak</span>
          </div>
          <div class="kartu-ringkas" data-warna="kuning">
            <span class="kartu-ringkas__angka"><?= $totalJadwal ?></span>
            <span class="kartu-ringkas__label">Total Jadwal</span>
          </div>
          <div class="kartu-ringkas" data-warna="hijau">
            <span class="kartu-ringkas__angka"><?= $totalImunisasi ?></span>
            <span class="kartu-ringkas__label">Catatan Imunisasi</span>
          </div>
          <div class="kartu-ringkas">
            <span class="kartu-ringkas__angka"><?= $totalPetugas ?></span>
            <span class="kartu-ringkas__label">Akun Petugas</span>
          </div>
        </div>

        <p class="label-bagian">2. Rekapitulasi per Wilayah (<?= count($rekapWilayah) ?> Wilayah · <?= htmlspecialchars($labelPeriode) ?>)</p>

        <div class="kartu p-0 mb-4">
          <div class="tabel-wadah border-0">
            <table class="tabel-kancil tabel-angka">
              <thead>
                <tr>
                  <th>Wilayah</th>
                  <th>Total Anak</th>
                  <th>Anak Aktif</th>
                  <th>Jadwal Kunjungan</th>
                  <th>Catatan Imunisasi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($rekapWilayah)): ?>
                  <tr>
                    <td colspan="5" class="text-center teks-redup py-4">Belum ada data rekapitulasi wilayah.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($rekapWilayah as $rw): ?>
                    <tr>
                      <td><strong><?= htmlspecialchars($rw["wilayah"] ?? "-") ?></strong></td>
                      <td><?= (int) ($rw["jml_anak"] ?? 0) ?></td>
                      <td><?= (int) ($rw["jml_aktif"] ?? 0) ?></td>
                      <td><?= (int) ($rw["jml_jadwal"] ?? 0) ?></td>
                      <td><?= (int) ($rw["jml_imunisasi"] ?? 0) ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <tr class="fw-bold">
                    <td>Total</td>
                    <td><?= $sumWilAnak ?></td>
                    <td><?= $sumWilAktif ?></td>
                    <td><?= $sumWilJadwal ?></td>
                    <td><?= $sumWilImunisasi ?></td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <p class="label-bagian">3. Rekap Imunisasi per Jenis Vaksin (<?= count($rekapVaksin) ?> Jenis)</p>

        <div class="kartu p-0">
          <div class="tabel-wadah border-0">
            <table class="tabel-kancil tabel-angka">
              <thead>
                <tr>
                  <th>Jenis Vaksin</th>
                  <th>Sasaran</th>
                  <th>Telah Divaksin</th>
                  <th>Terlewat</th>
                  <th>Ditunda</th>
                  <th>Menolak</th>
                  <th>Belum / Sisa Sasaran</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rekapVaksin as $rv): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($rv["vaksin"]) ?></strong></td>
                    <td><?= (int) $rv["sasaran"] ?></td>
                    <td><?= (int) $rv["divaksin"] ?></td>
                    <td><?= (int) $rv["terlewat"] ?></td>
                    <td><?= (int) $rv["ditunda"] ?></td>
                    <td><?= (int) $rv["menolak"] ?></td>
                    <td><?= (int) $rv["sisa"] ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </main>
    </div>

    <nav id="menu-bawah" class="menu-bawah tanpa-cetak" aria-label="Navigasi bawah">
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <a href="jadwal_kunjungan.php" class="menu-bawah__item">
        <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal</span>
      </a>
      <a href="rekap_imunisasi.php" class="menu-bawah__item">
        <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap</span>
      </a>
      <a href="rekap_semua_kegiatan.php" class="menu-bawah__item aktif" aria-current="page">
        <i class="bi bi-bar-chart-line" aria-hidden="true"></i> <span>Kegiatan</span>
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