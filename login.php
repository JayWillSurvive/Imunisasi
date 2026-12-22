<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "koneksi.php";
if (file_exists(__DIR__ . "/auth_guard.php")) {
    require_once "auth_guard.php";
}
require_once "kripto_sandi.php";

if (!empty($_SESSION["id_akun"]) || !empty($_SESSION["peran"])) {
    header("Location: index.php");
    exit;
}

$daftarPeran = [
    "KADER" => [
        "label"    => "Kader",
        "sub"      => "Posyandu RT",
        "db_peran" => "Kader",
        "tombol"   => "Masuk ke Ruang Kerja Kader",
        "ikon"     => "bi-person-badge",
    ],
    "KETUA_KADER" => [
        "label"    => "Ketua Kader",
        "sub"      => "Koordinator",
        "db_peran" => "Ketua Kader",
        "tombol"   => "Masuk ke Ruang Kerja Ketua Kader",
        "ikon"     => "bi-people",
    ],
    "BIDAN" => [
        "label"    => "Bidan Desa",
        "sub"      => "Nakes vaksin",
        "db_peran" => "Bidan",
        "tombol"   => "Masuk ke Ruang Kerja Bidan",
        "ikon"     => "bi-heart-pulse",
    ],
    "PUSKESMAS" => [
        "label"    => "Puskesmas",
        "sub"      => "Koord. Imunisasi",
        "db_peran" => "Puskesmas",
        "tombol"   => "Masuk ke Ruang Kerja Puskesmas",
        "ikon"     => "bi-hospital",
    ],
];

$peranDipilih = strtoupper(trim($_POST["peran_key"] ?? "KADER"));
if (!array_key_exists($peranDipilih, $daftarPeran)) {
    $peranDipilih = "KADER";
}

$idPetugasInput = trim($_POST["id_petugas"] ?? "");
$pinInput       = (string) ($_POST["pin"] ?? "");
$pesanGalat     = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $infoPeran = $daftarPeran[$peranDipilih];

    if ($idPetugasInput === "" || $pinInput === "") {
        $pesanGalat = "ID petugas / username dan PIN wajib diisi.";
    } else {
        $dataAkun = null;
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_akun, username, nama, role, id_wilayah, password_hash, status_akun
             FROM akun_kader_bidan
             WHERE id_akun = ? OR username = ?
             LIMIT 1"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $idPetugasInput, $idPetugasInput);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res && ($row = mysqli_fetch_assoc($res))) {
                $dataAkun = $row;
            }
            mysqli_stmt_close($stmt);
        }

        $hashTersimpan = (string) ($dataAkun["password_hash"] ?? "");
        $cocokPin = ($dataAkun !== null && $hashTersimpan !== ""
            && verifikasi_sandi($pinInput, $hashTersimpan));
        $cocokPeran = ($dataAkun !== null
            && strtolower(trim((string) $dataAkun["role"])) === strtolower($infoPeran["db_peran"]));

        if (!$cocokPin) {
            $pesanGalat = "ID petugas atau PIN tidak sesuai.";
        } elseif (!$cocokPeran) {
            $pesanGalat = "Akun ini terdaftar sebagai " . $dataAkun["role"] . ". Pilih ruang kerja yang sesuai.";
        } elseif (($dataAkun["status_akun"] ?? "Aktif") !== "Aktif") {
            $pesanGalat = "Akun ini berstatus nonaktif. Hubungi admin Puskesmas.";
        } else {
            // Migrasi otomatis: hash lama (bcrypt/teks biasa) diganti Argon2id saat login berhasil
            if (sandi_perlu_rehash($hashTersimpan)) {
                $hashArgon = hash_sandi($pinInput);
                $stmtRh = mysqli_prepare($conn, "UPDATE akun_kader_bidan SET password_hash = ? WHERE id_akun = ?");
                if ($stmtRh) {
                    mysqli_stmt_bind_param($stmtRh, "ss", $hashArgon, $dataAkun["id_akun"]);
                    mysqli_stmt_execute($stmtRh);
                    mysqli_stmt_close($stmtRh);
                }
            }
            session_regenerate_id(true);
            $_SESSION["id_akun"]      = (string) $dataAkun["id_akun"];
            $_SESSION["username"]     = (string) $dataAkun["username"];
            $_SESSION["nama_lengkap"] = (string) ($dataAkun["nama"] ?: $dataAkun["username"]);
            $_SESSION["peran"]        = $infoPeran["db_peran"];
            $_SESSION["id_wilayah"]   = trim((string) ($dataAkun["id_wilayah"] ?? ""));

            if (function_exists("catat_audit")) {
                catat_audit($conn, "LOGIN", "akun_kader_bidan", (string) $_SESSION["id_akun"],
                    "Login berhasil ke sistem KANCIL (" . $_SESSION["peran"] . ")");
            }
            header("Location: index.php");
            exit;
        }
    }
}

$labelTombolAktif = $daftarPeran[$peranDipilih]["tombol"];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description" content="KANCIL (Kader Digital Pencari Imunisasi) — pencatatan imunisasi bayi-balita dan tugas sweeping Posyandu.">
  <meta name="theme-color" content="#0b3b44">
  <title>Masuk — KANCIL</title>

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= file_exists('assets/css/style.css') ? filemtime('assets/css/style.css') : '1' ?>">
  <style>
    .login-kancil {
      min-height: 100vh;
      display: grid;
      grid-template-columns: 1fr;
      background: #eef2f6;
    }
    .login-kancil__kiri {
      background: linear-gradient(155deg, #0b3b44 0%, #0f766e 55%, #0d9488 100%);
      color: #ffffff;
      padding: 2.25rem 1.75rem;
      display: flex;
      flex-direction: column;
      justify-content: center;
      transition: background 0.25s ease;
    }
    .login-kancil[data-peran-aktif="KETUA_KADER"] .login-kancil__kiri {
      background: linear-gradient(155deg, #064e3b 0%, #047857 55%, #10b981 100%);
    }
    .login-kancil[data-peran-aktif="BIDAN"] .login-kancil__kiri {
      background: linear-gradient(155deg, #172554 0%, #1d4ed8 55%, #0284c7 100%);
    }
    .login-kancil[data-peran-aktif="PUSKESMAS"] .login-kancil__kiri {
      background: linear-gradient(155deg, #1e1b4b 0%, #3730a3 55%, #6366f1 100%);
    }

    .login-kancil__brand-box {
      max-width: 420px;
      width: 100%;
      margin: 0 auto;
    }
    .login-kancil__logo {
      width: 48px;
      height: 48px;
      border-radius: 14px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.22);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.35rem;
      margin-bottom: 1rem;
    }
    .login-kancil__judul {
      font-size: 2rem;
      font-weight: 800;
      letter-spacing: 0.02em;
      margin: 0 0 0.2rem;
    }
    .login-kancil__subjudul {
      font-size: 0.92rem;
      font-weight: 700;
      margin: 0 0 0.55rem;
      opacity: 0.95;
    }
    .login-kancil__deskripsi {
      font-size: 0.88rem;
      line-height: 1.5;
      opacity: 0.86;
      margin: 0 0 1.5rem;
    }
    .login-kancil__fitur {
      list-style: none;
      padding: 0;
      margin: 0;
      display: flex;
      flex-direction: column;
      gap: 0.7rem;
      font-size: 0.86rem;
    }
    .login-kancil__fitur li {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      opacity: 0.92;
    }
    .login-kancil__fitur i {
      width: 24px;
      height: 24px;
      border-radius: 8px;
      background: rgba(255, 255, 255, 0.14);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.85rem;
      flex-shrink: 0;
    }

    .login-kancil__kanan {
      padding: 1.5rem 1rem 2rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }
    .login-kancil__kartu {
      width: 100%;
      max-width: 430px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      padding: 1.35rem;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
    }
    .login-kancil__seksi {
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #64748b;
      margin-bottom: 0.55rem;
    }
    .peran-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 0.55rem;
      margin-bottom: 1.15rem;
    }
    .peran-radio {
      position: absolute;
      opacity: 0;
      pointer-events: none;
    }
    .peran-kartu {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      padding: 0.6rem 0.65rem;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      background: #ffffff;
      cursor: pointer;
      transition: border-color 0.15s, background-color 0.15s;
      margin: 0;
    }
    .peran-kartu__ikon {
      width: 30px;
      height: 30px;
      border-radius: 8px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
      flex-shrink: 0;
      background: #f1f5f9;
      color: #0f766e;
    }
    .peran-kartu__teks {
      display: flex;
      flex-direction: column;
      line-height: 1.15;
      min-width: 0;
    }
    .peran-kartu__teks strong {
      font-size: 0.78rem;
      font-weight: 700;
      color: #0f172a;
    }
    .peran-kartu__teks small {
      font-size: 0.66rem;
      color: #64748b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    #peran-KADER:checked + .peran-kartu {
      border-color: #0f766e;
      background: #f0fdfa;
    }
    #peran-KADER:checked + .peran-kartu .peran-kartu__ikon {
      background: #ccfbf1;
      color: #0f766e;
    }

    #peran-KETUA_KADER:checked + .peran-kartu {
      border-color: #047857;
      background: #ecfdf5;
    }
    #peran-KETUA_KADER:checked + .peran-kartu .peran-kartu__ikon {
      background: #d1fae5;
      color: #047857;
    }

    #peran-BIDAN:checked + .peran-kartu {
      border-color: #1d4ed8;
      background: #eff6ff;
    }
    #peran-BIDAN:checked + .peran-kartu .peran-kartu__ikon {
      background: #dbeafe;
      color: #1d4ed8;
    }

    #peran-PUSKESMAS:checked + .peran-kartu {
      border-color: #4338ca;
      background: #eef2ff;
    }
    #peran-PUSKESMAS:checked + .peran-kartu .peran-kartu__ikon {
      background: #e0e7ff;
      color: #4338ca;
    }

    .login-kancil .form-label {
      font-size: 0.74rem;
      font-weight: 700;
      color: #334155;
      margin-bottom: 0.25rem;
    }
    .login-kancil .form-control,
    .login-kancil .form-select {
      min-height: 38px;
      padding: 0.4rem 0.65rem;
      font-size: 0.82rem;
      border-radius: 9px;
      border-color: #cbd5e1;
    }

    .btn-masuk-peran {
      width: 100%;
      border: 0;
      border-radius: 9px;
      padding: 0.6rem 0.9rem;
      font-size: 0.82rem;
      font-weight: 700;
      color: #ffffff;
      background: #0f766e;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.4rem;
      cursor: pointer;
      transition: background-color 0.2s ease;
    }
    .login-kancil[data-peran-aktif="KETUA_KADER"] .btn-masuk-peran { background: #047857; }
    .login-kancil[data-peran-aktif="BIDAN"] .btn-masuk-peran { background: #1d4ed8; }
    .login-kancil[data-peran-aktif="PUSKESMAS"] .btn-masuk-peran { background: #4338ca; }

    .catatan-privasi {
      margin-top: 0.85rem;
      padding: 0.6rem 0.7rem;
      border-radius: 9px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      font-size: 0.68rem;
      color: #475569;
      display: flex;
      align-items: flex-start;
      gap: 0.45rem;
      line-height: 1.35;
    }
    .login-kancil__catatan-bawah {
      max-width: 430px;
      margin-top: 0.65rem;
      text-align: center;
      font-size: 0.66rem;
      color: #64748b;
      line-height: 1.35;
    }

    @media (min-width: 992px) {
      .login-kancil {
        grid-template-columns: 44% 56%;
      }
      .login-kancil__kiri {
        padding: 3rem 3.5rem;
      }
    }
  </style>
</head>
<body>
  <div class="login-kancil" id="loginKancil" data-peran-aktif="<?= htmlspecialchars($peranDipilih, ENT_QUOTES, 'UTF-8') ?>">
    <section class="login-kancil__kiri" aria-label="Informasi Aplikasi KANCIL">
      <div class="login-kancil__brand-box">
        <div class="login-kancil__logo" aria-hidden="true">
          <i class="bi bi-shield-check"></i>
        </div>
        <h1 class="login-kancil__judul">KANCIL</h1>
        <p class="login-kancil__subjudul">Kader Digital Pencari Imunisasi</p>
        <p class="login-kancil__deskripsi">
          Pencatatan &amp; pemantauan imunisasi bayi-balita serta tugas sweeping kader Posyandu.
        </p>

        <ul class="login-kancil__fitur">
          <li>
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            <span>Tugas kunjungan rumah dibagi per RT</span>
          </li>
          <li>
            <i class="bi bi-patch-check" aria-hidden="true"></i>
            <span>Status vaksin hanya disahkan oleh bidan</span>
          </li>
          <li>
            <i class="bi bi-wifi-off" aria-hidden="true"></i>
            <span>Data tersimpan di perangkat, tetap jalan saat sinyal lemah</span>
          </li>
        </ul>
      </div>
    </section>

    <section class="login-kancil__kanan" aria-label="Formulir Masuk Petugas">
      <div class="login-kancil__kartu">
        <?php if ($pesanGalat !== ""): ?>
          <div class="alert alert-danger py-2 px-3 small mb-3" role="alert">
            <?= htmlspecialchars($pesanGalat, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <form method="post" action="login.php" id="formLoginKancil" novalidate>
          <div class="login-kancil__seksi">1. PILIH RUANG KERJA</div>
          <div class="peran-grid">
            <?php foreach ($daftarPeran as $keyPeran => $cfgPeran): ?>
              <div>
                <input
                  type="radio"
                  name="peran_key"
                  id="peran-<?= htmlspecialchars($keyPeran, ENT_QUOTES, 'UTF-8') ?>"
                  value="<?= htmlspecialchars($keyPeran, ENT_QUOTES, 'UTF-8') ?>"
                  class="peran-radio"
                  data-label-tombol="<?= htmlspecialchars($cfgPeran['tombol'], ENT_QUOTES, 'UTF-8') ?>"
                  <?= $peranDipilih === $keyPeran ? "checked" : "" ?>
                >
                <label for="peran-<?= htmlspecialchars($keyPeran, ENT_QUOTES, 'UTF-8') ?>" class="peran-kartu">
                  <span class="peran-kartu__ikon" aria-hidden="true">
                    <i class="bi <?= htmlspecialchars($cfgPeran['ikon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                  </span>
                  <span class="peran-kartu__teks">
                    <strong><?= htmlspecialchars($cfgPeran['label'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <small><?= htmlspecialchars($cfgPeran['sub'], ENT_QUOTES, 'UTF-8') ?></small>
                  </span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="login-kancil__seksi">2. IDENTITAS PETUGAS</div>

          <div class="mb-2">
            <label for="idPetugas" class="form-label">ID petugas / username</label>
            <input
              type="text"
              name="id_petugas"
              id="idPetugas"
              class="form-control"
              placeholder="Contoh: KDR-0001 atau kdr0001"
              value="<?= htmlspecialchars($idPetugasInput, ENT_QUOTES, 'UTF-8') ?>"
              autocomplete="username"
              required
            >
          </div>

          <div class="mb-3">
            <label for="pinInput" class="form-label">PIN / Password</label>
            <input
              type="password"
              name="pin"
              id="pinInput"
              class="form-control"
              placeholder="Masukkan PIN / password"
              maxlength="64"
              autocomplete="current-password"
              required
            >
          </div>

          <button type="submit" class="btn-masuk-peran" id="tombolMasukPeran">
            <span id="teksTombolMasuk"><?= htmlspecialchars($labelTombolAktif, ENT_QUOTES, 'UTF-8') ?></span>
            <span aria-hidden="true">-&gt;</span>
          </button>

          <div class="catatan-privasi">
            <i class="bi bi-shield-lock mt-1" aria-hidden="true"></i>
            <span>Akses dibatasi per peran &amp; wilayah sesuai UU PDP No. 27/2022. Orang tua tidak membuat akun di aplikasi ini.</span>
          </div>
        </form>
      </div>

      <p class="login-kancil__catatan-bawah">
        Sistem informasi pencatatan &amp; pemantauan imunisasi bayi-balita KANCIL.
      </p>
    </section>
  </div>

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      const containerLogin = document.getElementById("loginKancil");
      const radioPeran = document.querySelectorAll(".peran-radio");
      const teksTombol = document.getElementById("teksTombolMasuk");

      function sinkronPeran() {
        const terpilih = document.querySelector(".peran-radio:checked");
        if (!terpilih || !containerLogin) return;
        containerLogin.setAttribute("data-peran-aktif", terpilih.value);
        if (teksTombol && terpilih.dataset.labelTombol) {
          teksTombol.textContent = terpilih.dataset.labelTombol;
        }
      }

      radioPeran.forEach(function (radio) {
        radio.addEventListener("change", sinkronPeran);
      });

      sinkronPeran();
    });
  </script>
</body>
</html>