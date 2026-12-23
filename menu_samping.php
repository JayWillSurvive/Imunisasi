<?php
/**
 * Menu samping + kartu pengguna, dipakai bersama oleh semua halaman agar selalu sama.
 * Isi $menuAktif dengan nama file menu yang sedang dibuka sebelum memanggil file ini.
 */
if (empty($_SESSION["id_akun"])) {
    http_response_code(403);
    exit;
}

$peranMenu   = $_SESSION["peran"] ?? "";
$namaMenu    = $_SESSION["nama_lengkap"] ?? $_SESSION["id_akun"];
$wilayahMenu = $peranMenu === "Puskesmas" ? "Semua Wilayah" : wilayah_akun();

// file => [ikon, label, peran yang boleh melihat (null = semua)]
$daftarMenu = [
    "index.php"                 => ["bi-house-door", "Beranda", null],
    "tambah_anak.php"           => ["bi-person-plus", "Tambah Anak", null],
    "pembagian_tugas_kader.php" => ["bi-diagram-3", "Pembagi Tugas Kader", "Ketua Kader"],
    "jadwal_kunjungan.php"      => ["bi-calendar-check", "Jadwal Kunjungan", null],
    "daftar_anak.php"           => ["bi-people", "Daftar Anak", null],
    "rekap_imunisasi.php"       => ["bi-clipboard-data", "Rekap Imunisasi", null],
    "rekap_semua_kegiatan.php"  => ["bi-bar-chart-line", "Rekap Semua Kegiatan", "Puskesmas"],
    "kelola_akun.php"           => ["bi-people", "Kelola Akun Petugas", "Puskesmas"],
    "audit_log.php"             => ["bi-journal-text", "Audit Log", "Puskesmas"],
    "logout.php"                => ["bi-box-arrow-right", "Keluar", null],
];
?>
      <nav id="menu-samping" class="menu-samping">
        <?php foreach ($daftarMenu as $fileMenu => [$ikonMenu, $labelMenu, $khususPeran]): ?>
          <?php if ($khususPeran !== null && $khususPeran !== $peranMenu) continue; ?>
          <a href="<?= $fileMenu ?>" class="menu-samping__item<?= $fileMenu === ($menuAktif ?? "") ? ' aktif" aria-current="page' : "" ?>">
            <i class="bi <?= $ikonMenu ?>" aria-hidden="true"></i> <span><?= $labelMenu ?></span>
          </a>
        <?php endforeach; ?>
      </nav>

      <div id="info-pengguna" class="shell__pengguna">
        <strong><?= htmlspecialchars($namaMenu) ?></strong>
        <small><?= htmlspecialchars($peranMenu . ($wilayahMenu !== "" ? " · " . $wilayahMenu : "")) ?></small>
      </div>
