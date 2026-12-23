<?php
require_once "koneksi.php";
require_once "auth_guard.php";
wajib_login();
$peranAktif = $_SESSION["peran"];
$namaPengguna = $_SESSION["nama_lengkap"];
$idAkunAktif = $_SESSION["id_akun"];
$wilayahAkun = wilayah_akun();
$lintasWilayah = $peranAktif === "Puskesmas";
$bisaTambahAnak = in_array($peranAktif, ["Kader", "Ketua Kader", "Bidan", "Puskesmas"], true);
$pesan = $sukses = "";
// "%" = semua wilayah (admin)
$filter = $lintasWilayah ? "%" : $wilayahAkun;

function q(mysqli $c, string $sql, array $p = []) {
    $s = mysqli_prepare($c, $sql);
    if ($p) mysqli_stmt_bind_param($s, str_repeat("s", count($p)), ...$p);
    mysqli_stmt_execute($s);
    return mysqli_stmt_get_result($s);
}
function id_baru(mysqli $c, string $tabel, string $kolom, string $awalan): string {
    $n = mysqli_fetch_row(q($c, "SELECT COALESCE(MAX(CAST(SUBSTRING($kolom,5) AS UNSIGNED)),0)+1 FROM $tabel"))[0];
    return sprintf("%s-%05d", $awalan, $n);
}
function h($v): string { return htmlspecialchars((string) $v); }
function pilih(string $nama, array $opsi, string $label): void {
    echo "<div class='col-md-4'><label class='form-label'>$label</label><select name='$nama' class='form-select' required>";
    foreach ($opsi as $v => $t) echo "<option value='" . h($v) . "'>" . h($t) . "</option>";
    echo "</select></div>";
}
function isian(string $nama, string $label, string $tipe = "text", bool $wajib = true): void {
    echo "<div class='col-md-4'><label class='form-label'>$label</label><input type='$tipe' name='$nama' class='form-control'" . ($wajib ? " required" : "") . "></div>";
}
function tabel($hasil): void {
    echo "<div class='card p-3 mb-4'><div class='table-responsive'><table class='table table-hover align-middle mb-0'><thead><tr>";
    foreach (mysqli_fetch_fields($hasil) as $f) echo "<th>" . h($f->name) . "</th>";
    echo "</tr></thead><tbody>";
    foreach ($hasil as $r) echo "<tr><td>" . implode("</td><td>", array_map("h", $r)) . "</td></tr>";
    echo "</tbody></table></div></div>";
}
function sama(array $a): array { return array_combine($a, $a); }
$bisaJadwal = in_array($peranAktif, ["Bidan", "Puskesmas"], true);
$milik = $peranAktif === "Kader" ? $idAkunAktif : "%";
$dari = "FROM tugas_sweeping t JOIN anak a USING(id_anak) JOIN wilayah w USING(id_wilayah) WHERE CONCAT(w.kecamatan,' / ',w.kelurahan) LIKE ? AND t.id_kader LIKE ?";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        if (($_POST["aksi"] ?? "") === "posyandu" && $bisaJadwal) {
            $u = mysqli_fetch_assoc(q($conn, "SELECT kecamatan, kelurahan FROM akun_kader_bidan WHERE id_akun = ?", [$idAkunAktif]));
            $id = id_baru($conn, "jadwal_posyandu", "id_kegiatan", "POS");
            $id = sprintf("POS-%04d", (int) substr($id, 4));
            q($conn, "INSERT INTO jadwal_posyandu VALUES (?,?,?,?,?,?,?,?,?,?,'Terjadwal')",
              [$id, $_POST["nama"], $_POST["tanggal"], $_POST["mulai"], $_POST["selesai"], $u["kecamatan"], $u["kelurahan"], $_POST["lokasi"], $idAkunAktif, (int) $_POST["target"]]);
            catat_audit($conn, "TAMBAH", "jadwal_posyandu", $id, "Jadwal posyandu baru");
            $sukses = "Jadwal $id tersimpan.";
        } else {
            $t = mysqli_fetch_assoc(q($conn, "SELECT t.id_anak, t.id_kader $dari AND t.id_tugas = ?", [$filter, $milik, $_POST["id_tugas"] ?? ""]));
            if (!$t) throw new Exception("Tugas tidak ditemukan.");
            $hasil = $_POST["hasil"] ?? "";
            $temu = $hasil === "Berhasil ditemui" ? "Ya" : "Tidak";
            $id = id_baru($conn, "kunjungan_kader", "id_kunjungan", "KJG");
            q($conn, "INSERT INTO kunjungan_kader VALUES (?,?,?,?,?,?,?,?,?,?)",
              [$id, $_POST["id_tugas"], $t["id_anak"], $t["id_kader"], $_POST["tanggal"], $hasil, $temu, $_POST["status_imun"], $_POST["tindak"], trim($_POST["catatan"] ?? "")]);
            $baru = $temu === "Ya" ? "Selesai" : ($hasil === "Tidak ditemui" ? "Dalam Proses" : "Tidak Berhasil");
            q($conn, "UPDATE tugas_sweeping SET status_tugas = ? WHERE id_tugas = ?", [$baru, $_POST["id_tugas"]]);
            catat_audit($conn, "TAMBAH", "kunjungan_kader", $id, "Hasil: " . $hasil);
            $sukses = "Kunjungan $id tersimpan, status tugas: $baru.";
        }
    } catch (Exception $e) { $pesan = "Gagal menyimpan: " . $e->getMessage(); }
}
$tugas = [];
foreach (q($conn, "SELECT t.id_tugas, a.nama $dari AND t.status_tugas IN ('Ditugaskan','Dalam Proses') ORDER BY t.batas_waktu DESC LIMIT 100", [$filter, $milik]) as $r) $tugas[$r["id_tugas"]] = $r["id_tugas"] . " · " . $r["nama"];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — jadwal kunjungan Posyandu dan sweeping imunisasi.">
  <meta name="theme-color" content="#0b3b44">
  <title>Jadwal Kunjungan — KANCIL</title>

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
      <?php $menuAktif = "jadwal_kunjungan.php"; require __DIR__ . "/menu_samping.php"; ?>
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
        <a href="jadwal_kunjungan.php" class="menu-samping__item aktif">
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
          <?= $lintasWilayah ? " · Semua Wilayah" : ($wilayahAkun !== "" ? " · " . htmlspecialchars($wilayahAkun) : "") ?>
        </small>
      </div>
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Jadwal Kunjungan</h1>
          <small class="teks-redup">
            Petugas: <?= htmlspecialchars($idAkunAktif) ?> · Cakupan: <?= htmlspecialchars($lintasWilayah ? "Semua Wilayah" : ($wilayahAkun ?: "-")) ?>
          </small>
        </div>
        <a href="index.php" class="tombol tombol--garis">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Kembali</span>
        </a>
      </header>

      <main id="konten" class="shell__konten" tabindex="-1">
<?php if ($pesan): ?><div class="pesan-galat mb-3" role="alert"><?= h($pesan) ?></div><?php endif; ?>
<?php if ($sukses): ?><div class="alert alert-success mb-3" role="alert"><?= h($sukses) ?></div><?php endif; ?>
<p class="label-bagian">1. Catat Hasil Kunjungan</p>
<form method="POST" class="card p-4 mb-4"><div class="row g-3">
<?php pilih("id_tugas", $tugas, "Tugas"); isian("tanggal", "Tanggal", "date"); pilih("hasil", sama(["Berhasil ditemui", "Tidak ditemui", "Pindah alamat", "Menolak kunjungan"]), "Hasil");
pilih("status_imun", sama(["Lengkap", "Belum Lengkap", "Tertunda"]), "Status Imunisasi"); pilih("tindak", sama(["Tidak ada", "Jadwalkan imunisasi", "Rujuk ke puskesmas", "Kunjungan ulang"]), "Tindak Lanjut"); isian("catatan", "Catatan", "text", false); ?>
</div><button class="tombol tombol--utama mt-3">Simpan Kunjungan</button></form>
<?php if ($bisaJadwal): ?><p class="label-bagian">2. Tambah Jadwal Posyandu</p>
<form method="POST" class="card p-4 mb-4"><input type="hidden" name="aksi" value="posyandu"><div class="row g-3">
<?php isian("nama", "Nama Kegiatan"); isian("tanggal", "Tanggal", "date"); isian("mulai", "Jam Mulai", "time"); isian("selesai", "Jam Selesai", "time"); isian("lokasi", "Lokasi"); isian("target", "Target Peserta", "number"); ?>
</div><button class="tombol tombol--utama mt-3">Simpan Jadwal</button></form><?php endif; ?>
<p class="label-bagian">Jadwal Posyandu</p>
<?php tabel(q($conn, "SELECT tanggal AS Tanggal, jam_mulai AS Jam, nama_kegiatan AS Kegiatan, lokasi AS Lokasi, kelurahan AS Kelurahan, status_kegiatan AS Status FROM jadwal_posyandu j WHERE CONCAT(j.kecamatan,' / ',j.kelurahan) LIKE ? ORDER BY tanggal DESC LIMIT 30", [$filter])); ?>
<p class="label-bagian">Riwayat Kunjungan</p>
<?php tabel(q($conn, "SELECT k.tanggal_kunjungan AS Tanggal, a.nama AS Anak, k.id_kader AS Kader, k.hasil_kunjungan AS Hasil, k.tindak_lanjut AS Lanjutan FROM kunjungan_kader k JOIN anak a USING(id_anak) JOIN wilayah w USING(id_wilayah) WHERE CONCAT(w.kecamatan,' / ',w.kelurahan) LIKE ? AND k.id_kader LIKE ? ORDER BY k.tanggal_kunjungan DESC LIMIT 50", [$filter, $milik])); ?>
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
      <a href="jadwal_kunjungan.php" class="menu-bawah__item aktif">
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