<?php
require_once "koneksi.php";
require_once "auth_guard.php";
require_once "foto_kk.php";
wajib_peran(["Kader", "Ketua Kader", "Bidan", "Puskesmas"]);

$peranAktif   = $_SESSION["peran"] ?? "";
$namaPengguna = $_SESSION["nama_lengkap"] ?? ($_SESSION["id_akun"] ?? "Petugas");
$idAkunAktif  = $_SESSION["id_akun"] ?? "";
$wilayahAkun  = function_exists("wilayah_akun") ? wilayah_akun() : trim($_SESSION["id_wilayah"] ?? "");

$pesan  = "";
$sukses = "";
$idAnakBaru = "";

$idAnakInput     = "";
$namaAnakInput   = "";
$jkInput         = "Laki-laki";
$tglLahirInput   = "";
$nikAnakInput    = "";
$wilayahInput    = $wilayahAkun;
$statusAnakInput = "Aktif";
$namaAyahInput   = "";
$namaIbuInput    = "";
$noWaAyahInput   = "";
$noWaIbuInput    = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $idAnakInput     = trim($_POST["id_anak"] ?? "");
    $namaAnakInput   = trim($_POST["nama"] ?? "");
    $jkInput         = trim($_POST["jenis_kelamin"] ?? "Laki-laki");
    $tglLahirInput   = trim($_POST["tanggal_lahir"] ?? "");
    $nikAnakInput    = trim($_POST["nik"] ?? "");
    $wilayahInput    = $wilayahAkun !== "" ? $wilayahAkun : trim($_POST["id_wilayah"] ?? "");
    $statusAnakInput = trim($_POST["status_anak"] ?? "Aktif");
    $namaAyahInput   = trim($_POST["nama_ayah"] ?? "");
    $namaIbuInput    = trim($_POST["nama_ibu"] ?? "");
    $noWaAyahInput   = trim($_POST["no_wa_ayah"] ?? "");
    $noWaIbuInput    = trim($_POST["no_wa_ibu"] ?? "");

    $noKk = preg_replace('/\s+/', "", (string) ($_POST["no_kk"] ?? ""));

    $cekFoto = cek_foto_kk($_FILES["foto_kk"] ?? null);
    $pathFoto = null;

    // mb_strlen jika ekstensi mbstring aktif, jika tidak pakai strlen
    $panjangTeks = function_exists("mb_strlen") ? "mb_strlen" : "strlen";

    $jkValid     = ["Laki-laki", "Perempuan"];
    $statusValid = ["Aktif", "Nonaktif", "Pindah"];
    $adaDataOrtu = ($namaAyahInput !== "" || $namaIbuInput !== "" || $noWaAyahInput !== "" || $noWaIbuInput !== "");

    // Wilayah harus ada di tabel wilayah (foreign key)
    $wilayahAda = false;
    if ($wilayahInput !== "") {
        $stmtW = mysqli_prepare($conn, "SELECT 1 FROM wilayah WHERE id_wilayah = ? LIMIT 1");
        if ($stmtW) {
            mysqli_stmt_bind_param($stmtW, "s", $wilayahInput);
            mysqli_stmt_execute($stmtW);
            $resW = mysqli_stmt_get_result($stmtW);
            $wilayahAda = (bool) ($resW && mysqli_fetch_assoc($resW));
            mysqli_stmt_close($stmtW);
        }
    }

    if ($idAnakInput === "" || $namaAnakInput === "" || $tglLahirInput === "" || $wilayahInput === "" || $nikAnakInput === "") {
        $pesan = "Lengkapi ID Anak, Nama Anak, NIK Anak, Tanggal Lahir, dan Wilayah.";
    } elseif (strlen($idAnakInput) > 10) {
        $pesan = "ID Anak maksimal 10 karakter (contoh: ANAK-1001).";
    } elseif (!ctype_digit($nikAnakInput) || strlen($nikAnakInput) < 16 || strlen($nikAnakInput) > 18) {
        $pesan = "NIK Anak harus berupa 16-18 digit angka.";
    } elseif ($noKk !== "" && !preg_match('/^\d{16}$/', $noKk)) {
        $pesan = "Nomor KK harus 16 digit angka.";
    } elseif ($cekFoto !== null && $cekFoto !== "") {
        $pesan = $cekFoto;
    } elseif (!in_array($jkInput, $jkValid, true)) {
        $pesan = "Jenis kelamin tidak valid.";
    } elseif (!in_array($statusAnakInput, $statusValid, true)) {
        $pesan = "Status anak tidak valid.";
    } elseif ($wilayahAkun !== "" && $wilayahInput !== $wilayahAkun) {
        $pesan = "Anda hanya dapat menambahkan data anak untuk wilayah " . $wilayahAkun . ".";
    } elseif (!$wilayahAda) {
        $pesan = "ID Wilayah " . $wilayahInput . " tidak ditemukan di tabel wilayah.";
    } elseif ($panjangTeks($namaAyahInput) > 50 || $panjangTeks($namaIbuInput) > 50 || strlen($noWaAyahInput) > 15 || strlen($noWaIbuInput) > 15) {
        $pesan = "Nama orang tua maksimal 50 karakter dan nomor WhatsApp maksimal 15 karakter.";
    } else {
        mysqli_begin_transaction($conn);
        try {
            // Anak disimpan lebih dulu karena orang_tua.id_anak adalah foreign key ke anak
            $stmtAnak = mysqli_prepare(
                $conn,
                "INSERT INTO anak (id_anak, nama, jenis_kelamin, tanggal_lahir, nik, id_wilayah, status_anak)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmtAnak) {
                throw new Exception("Gagal menyiapkan query data anak: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param(
                $stmtAnak,
                "sssssss",
                $idAnakInput,
                $namaAnakInput,
                $jkInput,
                $tglLahirInput,
                $nikAnakInput,
                $wilayahInput,
                $statusAnakInput
            );
            mysqli_stmt_execute($stmtAnak);
            mysqli_stmt_close($stmtAnak);

            // Nomor KK dienkripsi AES-256-GCM sebelum disimpan
            if ($noKk !== "") {
                [$ct, $iv, $tag] = enkripsi_kk($noKk, $idAnakInput);
                $stmtKk = mysqli_prepare($conn, "INSERT INTO kk_anak (id_anak, kk_cipher, kk_iv, kk_tag) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmtKk, "ssss", $idAnakInput, $ct, $iv, $tag);
                mysqli_stmt_execute($stmtKk);
                mysqli_stmt_close($stmtKk);
            }

            if ($cekFoto === "") {
                $pathFoto = simpan_foto_kk($conn, $idAnakInput, $_FILES["foto_kk"]);
            }

            if ($adaDataOrtu) {
                // Kolom alamat & kontak_utama wajib di tabel orang_tua: alamat diisi "-", kontak utama ditentukan otomatis
                if ($noWaIbuInput !== "") {
                    $kontakUtama = "Ibu";
                } elseif ($noWaAyahInput !== "") {
                    $kontakUtama = "Ayah";
                } else {
                    $kontakUtama = ($namaIbuInput !== "") ? "Ibu" : "Ayah";
                }
                $alamatOrtu = "-";
                $idOrtu     = id_berikutnya($conn, "orang_tua", "id_orang_tua", "ORTU-", 4);

                $stmtOrtu = mysqli_prepare(
                    $conn,
                    "INSERT INTO orang_tua (id_orang_tua, id_anak, nama_ayah, nama_ibu, no_wa_ayah, no_wa_ibu, alamat, kontak_utama)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if (!$stmtOrtu) {
                    throw new Exception("Gagal menyiapkan query data orang tua: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param(
                    $stmtOrtu,
                    "ssssssss",
                    $idOrtu,
                    $idAnakInput,
                    $namaAyahInput,
                    $namaIbuInput,
                    $noWaAyahInput,
                    $noWaIbuInput,
                    $alamatOrtu,
                    $kontakUtama
                );
                mysqli_stmt_execute($stmtOrtu);
                mysqli_stmt_close($stmtOrtu);
            }

            $aksiLog  = "INSERT";
            $tabelLog = "anak";
            $ketLog   = "Tambah data anak: " . $namaAnakInput . " (" . $wilayahInput . ")";
            $ipLog    = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

            $stmtLog = mysqli_prepare(
                $conn,
                "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            if ($stmtLog) {
                mysqli_stmt_bind_param($stmtLog, "ssssss", $idAkunAktif, $aksiLog, $tabelLog, $idAnakInput, $ketLog, $ipLog);
                mysqli_stmt_execute($stmtLog);
                mysqli_stmt_close($stmtLog);
            }

            mysqli_commit($conn);
            $sukses = "Data anak " . $idAnakInput . " berhasil disimpan."
                . " Nomor KK: " . ($noKk !== "" ? "tersimpan" : "belum diisi") . "."
                . " Foto KK: " . ($pathFoto ? "tersimpan" : "belum diunggah") . ".";
            $idAnakBaru = $idAnakInput;
            $idAnakInput   = "";
            $namaAnakInput = "";
            $tglLahirInput = "";
            $nikAnakInput  = "";
            $namaAyahInput = "";
            $namaIbuInput  = "";
            $noWaAyahInput = "";
            $noWaIbuInput  = "";
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if ($pathFoto) {
                unlink($pathFoto);
            }
            if ($e instanceof mysqli_sql_exception && (int) $e->getCode() === 1062) {
                $pesan = "ID Anak atau NIK sudah terdaftar di sistem.";
            } else {
                $pesan = "Gagal menyimpan data anak: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — tambah data bayi-balita dan orang tua.">
  <meta name="theme-color" content="#0b3b44">
  <title>Tambah Anak — KANCIL</title>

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
      <?php $menuAktif = "tambah_anak.php"; require __DIR__ . "/menu_samping.php"; ?>
=======
      <nav id="menu-samping" class="menu-samping">
        <a href="index.php" class="menu-samping__item">
          <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
        </a>
        <a href="tambah_anak.php" class="menu-samping__item aktif">
          <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah Anak</span>
        </a>
        <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
          <a href="pembagian_tugas_kader.php" class="menu-samping__item">
            <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Pembagi Tugas Kader</span>
          </a>
        <?php endif; ?>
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
          <?= $wilayahAkun !== "" ? " · " . htmlspecialchars($wilayahAkun) : "" ?>
        </small>
      </div>
>>>>>>> 5ca8a802cff4f4b418c651e7f957802b40886e9c
    </aside>

    <div class="shell__utama">
      <header id="kepala-halaman" class="kepala d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <h1 class="h4 mb-0">Tambah Anak &amp; Orang Tua</h1>
          <small class="teks-redup">
            Petugas: <?= htmlspecialchars($idAkunAktif) ?> · Wilayah: <?= htmlspecialchars($wilayahAkun ?: "Sesuai input") ?>
          </small>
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
            <div class="mt-2">
              <a href="daftar_anak.php?cari=<?= urlencode($idAnakBaru) ?>" class="alert-link">Lihat di Daftar Anak</a>
              <?php if ($peranAktif === "Puskesmas" || $wilayahAkun !== ""): ?>
                · <a href="verifikasi_kk.php?id=<?= urlencode($idAnakBaru) ?>" class="alert-link">Verifikasi KK</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="card p-4">
          <p class="label-bagian">1. Data Anak</p>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label" for="id_anak">ID Anak</label>
              <input id="id_anak" type="text" name="id_anak" class="form-control" value="<?= htmlspecialchars($idAnakInput) ?>" maxlength="10" required placeholder="Contoh: ANAK-1001">
            </div>
            <div class="col-md-5">
              <label class="form-label" for="nama">Nama Lengkap Anak</label>
              <input id="nama" type="text" name="nama" class="form-control" value="<?= htmlspecialchars($namaAnakInput) ?>" required placeholder="Nama anak">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="jenis_kelamin">Jenis Kelamin</label>
              <select id="jenis_kelamin" name="jenis_kelamin" class="form-select" required>
                <option value="Laki-laki" <?= $jkInput === "Laki-laki" ? "selected" : "" ?>>Laki-laki</option>
                <option value="Perempuan" <?= $jkInput === "Perempuan" ? "selected" : "" ?>>Perempuan</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="tanggal_lahir">Tanggal Lahir</label>
              <input id="tanggal_lahir" type="date" name="tanggal_lahir" class="form-control" value="<?= htmlspecialchars($tglLahirInput) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="id_wilayah">ID Wilayah</label>
              <input id="id_wilayah" type="text" name="id_wilayah" class="form-control" value="<?= htmlspecialchars($wilayahInput) ?>" <?= $wilayahAkun !== "" ? "readonly" : "" ?> required placeholder="Contoh: WIL-0001">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="nik">NIK Anak</label>
              <input id="nik" type="text" name="nik" class="form-control" value="<?= htmlspecialchars($nikAnakInput) ?>" inputmode="numeric" minlength="16" maxlength="18" required placeholder="16-18 digit NIK">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_kk">Nomor KK (opsional)</label>
              <input id="no_kk" type="text" name="no_kk" class="form-control" inputmode="numeric" pattern="\d{16}" maxlength="16" autocomplete="off" placeholder="16 digit nomor KK">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="foto_kk">Foto KK (opsional, JPG/PNG, maks. 2 MB)</label>
              <input id="foto_kk" type="file" name="foto_kk" class="form-control" accept="image/jpeg,image/png">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="status_anak">Status Pemantauan</label>
              <select id="status_anak" name="status_anak" class="form-select">
                <?php foreach (["Aktif", "Nonaktif", "Pindah"] as $st): ?>
                  <option value="<?= $st ?>" <?= $statusAnakInput === $st ? "selected" : "" ?>><?= $st ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <p class="label-bagian">2. Data Orang Tua / Wali (Opsional)</p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="nama_ayah">Nama Ayah</label>
              <input id="nama_ayah" type="text" name="nama_ayah" class="form-control" value="<?= htmlspecialchars($namaAyahInput) ?>" maxlength="50" placeholder="Nama lengkap ayah">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="nama_ibu">Nama Ibu</label>
              <input id="nama_ibu" type="text" name="nama_ibu" class="form-control" value="<?= htmlspecialchars($namaIbuInput) ?>" maxlength="50" placeholder="Nama lengkap ibu">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_wa_ayah">No. WhatsApp Ayah</label>
              <input id="no_wa_ayah" type="text" name="no_wa_ayah" class="form-control" value="<?= htmlspecialchars($noWaAyahInput) ?>" maxlength="15" placeholder="Contoh: 081234567890">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_wa_ibu">No. WhatsApp Ibu</label>
              <input id="no_wa_ibu" type="text" name="no_wa_ibu" class="form-control" value="<?= htmlspecialchars($noWaIbuInput) ?>" maxlength="15" placeholder="Contoh: 081234567890">
            </div>
          </div>

          <div class="mt-4 d-flex gap-2">
            <button type="submit" class="tombol tombol--utama">
              <i class="bi bi-check-lg" aria-hidden="true"></i> <span>Simpan Data Anak</span>
            </button>
            <a href="index.php" class="tombol tombol--garis text-decoration-none">Batal</a>
          </div>
        </form>
      </main>
    </div>

    <nav id="menu-bawah" class="menu-bawah" aria-label="Navigasi bawah">
      <a href="index.php" class="menu-bawah__item">
        <i class="bi bi-house-door" aria-hidden="true"></i> <span>Beranda</span>
      </a>
      <a href="tambah_anak.php" class="menu-bawah__item aktif">
        <i class="bi bi-person-plus" aria-hidden="true"></i> <span>Tambah</span>
      </a>
      <?php if (($_SESSION["peran"] ?? "") === "Ketua Kader"): ?>
        <a href="pembagian_tugas_kader.php" class="menu-bawah__item">
          <i class="bi bi-diagram-3" aria-hidden="true"></i> <span>Bagi Tugas</span>
        </a>
      <?php endif; ?>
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
</body>
</html>