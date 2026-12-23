<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";
$wilayahAkun  = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");
$lintasWilayah = ($peranAktif === "Puskesmas");

$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan"], true);
$bisaBagiTugasKader = ($peranAktif === "Ketua Kader");
$bisaKelolaAkun = ($peranAktif === "Puskesmas");

$idAnakFilter = trim($_GET["id_anak"] ?? "");
$cari = trim($_GET["cari"] ?? "");

// 1. Ambil daftar anak untuk dropdown filter (sesuai wilayah)
$daftarAnak = [];
$sqlAnak = "SELECT id_anak, nama, id_wilayah FROM anak WHERE 1=1";
$paramsA = [];
$typesA  = "";
if (!$lintasWilayah && $wilayahAkun !== "") {
    $sqlAnak .= " AND id_wilayah IN (SELECT id_wilayah FROM wilayah WHERE CONCAT(kecamatan, ' / ', kelurahan) = ? OR id_wilayah = ?)";
    $paramsA[] = $wilayahAkun;
    $paramsA[] = $wilayahAkun;
    $typesA   .= "ss";
}
$sqlAnak .= " ORDER BY nama ASC LIMIT 100";
$stmtA = mysqli_prepare($conn, $sqlAnak);
if ($stmtA) {
    if ($typesA !== "") {
        mysqli_stmt_bind_param($stmtA, $typesA, ...$paramsA);
    }
    mysqli_stmt_execute($stmtA);
    $resA = mysqli_stmt_get_result($stmtA);
    while ($resA && ($row = mysqli_fetch_assoc($resA))) {
        $daftarAnak[] = $row;
    }
    mysqli_stmt_close($stmtA);
}

// 2. Ambil semua master vaksin dari jenis_vaksin + hitung pemakaian di riwayat_imunisasi
$sqlChecklist = "
    SELECT 
        v.id_vaksin,
        v.nama_vaksin,
        v.jadwal_usia,
        COUNT(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN 1 END) AS jml_terpakai,
        COUNT(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) LIKE '%tunda%' THEN 1 END) AS jml_tertunda,
        MAX(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN r.tanggal_pemberian END) AS tgl_terakhir,
        MAX(CASE WHEN LOWER(TRIM(COALESCE(r.status_dosis, ''))) IN ('diberikan', 'sudah diberikan', 'sudah', 'divaksin', 'selesai') THEN r.no_batch END) AS batch_terakhir
    FROM jenis_vaksin v
    LEFT JOIN riwayat_imunisasi r ON r.id_vaksin = v.id_vaksin
";

$joinCond = [];
$paramsC  = [];
$typesC   = "";

if ($idAnakFilter !== "") {
    $sqlChecklist .= " AND r.id_anak = ?";
    $paramsC[] = $idAnakFilter;
    $typesC   .= "s";
}

$sqlChecklist .= " WHERE 1=1";
if ($cari !== "") {
    $sqlChecklist .= " AND (v.id_vaksin LIKE ? OR v.nama_vaksin LIKE ? OR v.jadwal_usia LIKE ?)";
    $like = "%" . $cari . "%";
    $paramsC[] = $like;
    $paramsC[] = $like;
    $paramsC[] = $like;
    $typesC   .= "sss";
}

$sqlChecklist .= " GROUP BY v.id_vaksin, v.nama_vaksin, v.jadwal_usia ORDER BY v.id_vaksin ASC";

$daftarChecklist = [];
$totalJenisVaksin = 0;
$totalSudahDipakai = 0;

$stmtC = mysqli_prepare($conn, $sqlChecklist);
if ($stmtC) {
    if ($typesC !== "") {
        mysqli_stmt_bind_param($stmtC, $typesC, ...$paramsC);
    }
    mysqli_stmt_execute($stmtC);
    $resC = mysqli_stmt_get_result($stmtC);
    while ($resC && ($row = mysqli_fetch_assoc($resC))) {
        $daftarChecklist[] = $row;
        $totalJenisVaksin++;
        if ((int) $row["jml_terpakai"] > 0) {
            $totalSudahDipakai++;
        }
    }
    mysqli_stmt_close($stmtC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — checklist vaksin yang sudah digunakan.">
    <meta name="theme-color" content="#0b3b44">
    <title>Checklist Vaksin — KANCIL</title>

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

<<<<<<< HEAD
        <?php $menuAktif = ""; require __DIR__ . "/menu_samping.php"; ?>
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
            <?php if ($bisaBagiTugasKader): ?>
                <a href="pembagian_tugas_kader.php" class="menu-samping__item">
                    <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
                </a>
            <?php endif; ?>
            <a href="jadwal_kunjungan.php" class="menu-samping__item">
                <i class="bi bi-calendar-check" aria-hidden="true"></i> <span>Jadwal Kunjungan</span>
            </a>
            <a href="checklist_vaksin.php" class="menu-samping__item aktif" aria-current="page">
                <i class="bi bi-check2-square" aria-hidden="true"></i> <span>Checklist Vaksin</span>
            </a>
            <a href="rekap_imunisasi.php" class="menu-samping__item">
                <i class="bi bi-clipboard-data" aria-hidden="true"></i> <span>Rekap Imunisasi</span>
            </a>
            <?php if ($bisaKelolaAkun): ?>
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
                    <h1 class="h4 mb-0">Checklist Vaksin Digunakan</h1>
                    <small class="teks-redup">
                        Petugas: <?= htmlspecialchars($idAkunAktif) ?> · Pantau status pemakaian jenis vaksin
                    </small>
                </div>
            </div>
            <a href="index.php" class="tombol tombol--garis">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali</span>
            </a>
        </header>

        <main id="konten" class="shell__konten" tabindex="-1">
            <!-- Ringkasan -->
            <p class="label-bagian">1. Ringkasan Pemakaian Vaksin</p>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card p-3 h-100">
                        <span class="teks-redup small fw-semibold">Total Jenis Vaksin</span>
                        <div class="fs-3 fw-bold"><?= $totalJenisVaksin ?></div>
                        <small class="teks-redup">Terdaftar di master vaksin</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-3 h-100">
                        <span class="teks-redup small fw-semibold">Sudah Digunakan</span>
                        <div class="fs-3 fw-bold text-success"><?= $totalSudahDipakai ?></div>
                        <small class="teks-redup">Vaksin dengan status Diberikan</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-3 h-100">
                        <span class="teks-redup small fw-semibold">Belum Digunakan</span>
                        <div class="fs-3 fw-bold text-secondary"><?= max(0, $totalJenisVaksin - $totalSudahDipakai) ?></div>
                        <small class="teks-redup">Belum ada catatan pemberian</small>
                    </div>
                </div>
            </div>

            <!-- Filter -->
            <p class="label-bagian">2. Filter Checklist</p>
            <form method="GET" class="card p-3 mb-4">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="id_anak">Filter Berdasarkan Anak (Opsional)</label>
                        <select id="id_anak" name="id_anak" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Anak (Rekap Global) --</option>
                            <?php foreach ($daftarAnak as $ak): ?>
                                <option value="<?= htmlspecialchars($ak["id_anak"]) ?>" <?= $idAnakFilter === $ak["id_anak"] ? "selected" : "" ?>>
                                    <?= htmlspecialchars($ak["id_anak"] . " — " . $ak["nama"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="cari">Cari Vaksin</label>
                        <input id="cari" type="text" name="cari" class="form-control" value="<?= htmlspecialchars($cari) ?>" placeholder="Contoh: BCG, HB-0, DPT...">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="tombol tombol--utama">
                            <i class="bi bi-search" aria-hidden="true"></i> <span>Terapkan</span>
                        </button>
                        <a href="checklist_vaksin.php" class="tombol tombol--garis text-decoration-none">Reset</a>
                    </div>
                </div>
            </form>

            <!-- Tabel Checklist -->
            <p class="label-bagian">
                3. Daftar Checklist Vaksin
                <?= $idAnakFilter !== "" ? "(Anak: " . htmlspecialchars($idAnakFilter) . ")" : "(Semua Data)" ?>
            </p>
            <div class="card p-3">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 70px;">Status</th>
                                <th>ID Vaksin</th>
                                <th>Nama Vaksin</th>
                                <th>Jadwal Usia</th>
                                <th class="text-center">Jumlah Dipakai</th>
                                <th>Tgl. Terakhir</th>
                                <th>Batch Terakhir</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($daftarChecklist)): ?>
                            <tr>
                                <td colspan="7" class="text-center teks-redup py-4">Tidak ada data vaksin ditemukan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($daftarChecklist as $vak): ?>
                                <?php $sudahDipakai = ((int) $vak["jml_terpakai"] > 0); ?>
                                <tr>
                                    <td class="text-center">
                                        <?php if ($sudahDipakai): ?>
                                            <i class="bi bi-check-square-fill text-success fs-5" title="Sudah digunakan"></i>
                                        <?php else: ?>
                                            <i class="bi bi-square text-secondary fs-5" title="Belum digunakan"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap"><?= htmlspecialchars($vak["id_vaksin"]) ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($vak["nama_vaksin"]) ?></strong>
                                        <?php if ($sudahDipakai): ?>
                                            <span class="badge bg-success-subtle text-success ms-2">Sudah Dipakai</span>
                                        <?php elseif ((int) $vak["jml_tertunda"] > 0): ?>
                                            <span class="badge bg-warning-subtle text-warning ms-2">Tertunda</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary ms-2">Belum Dipakai</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($vak["jadwal_usia"] ?? "-") ?></td>
                                    <td class="text-center fw-bold"><?= (int) $vak["jml_terpakai"] ?></td>
                                    <td><?= htmlspecialchars($vak["tgl_terakhir"] ?? "-") ?></td>
                                    <td><?= htmlspecialchars($vak["batch_terakhir"] ?? "-") ?></td>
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
        <a href="checklist_vaksin.php" class="menu-bawah__item aktif" aria-current="page">
            <i class="bi bi-check2-square" aria-hidden="true"></i> <span>Vaksin</span>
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