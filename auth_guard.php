<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists("wajib_login")) {
    function wajib_login(): void
    {
        if (empty($_SESSION["id_akun"])) {
            header("Location: login.php");
            exit;
        }
    }
}

if (!function_exists("punya_peran")) {
    function punya_peran(array $peranDiizinkan): bool
    {
        $peranSaatIni = $_SESSION["peran"] ?? "";
        return in_array($peranSaatIni, $peranDiizinkan, true);
    }
}

if (!function_exists("wajib_peran")) {
    function wajib_peran(array $peranDiizinkan): void
    {
        wajib_login();
        if (!punya_peran($peranDiizinkan)) {
            http_response_code(403);
            die("Akses ditolak. Fitur ini khusus untuk peran: " . htmlspecialchars(implode(", ", $peranDiizinkan)) . ".");
        }
    }
}

if (!function_exists("wilayah_akun")) {
    function wilayah_akun(): string
    {
        return trim((string)($_SESSION["id_wilayah"] ?? ""));
    }
}

if (!function_exists("cek_anak_di_luar_wilayah")) {
    function cek_anak_di_luar_wilayah(?string $idWilayahAnak, bool $rollback = false, ?mysqli $conn = null): void
    {
        $peranAktif  = $_SESSION["peran"] ?? "";
        $wilayahAkun = wilayah_akun();

        $anakDiLuarWilayah = (
            $peranAktif === "Kader"
            && $wilayahAkun !== ""
            && (string)($idWilayahAnak ?? "") !== $wilayahAkun
        );

        if ($anakDiLuarWilayah) {
            if ($rollback && $conn instanceof mysqli) {
                mysqli_rollback($conn);
            }
            http_response_code(403);
            die("Akses ditolak: data anak berada di luar wilayah kerja Anda.");
        }
    }
}

if (!function_exists("catat_audit")) {
    function catat_audit(
        mysqli $conn,
        string $aksi,
        string $namaTabel,
        string $idRecord,
        string $keterangan,
        ?string $idAkunOverride = null
    ): void {
        $idAkun = $idAkunOverride ?? ($_SESSION["id_akun"] ?? "SYSTEM");
        if ($idAkun === "") {
            $idAkun = "SYSTEM";
        }
        $ip = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssss", $idAkun, $aksi, $namaTabel, $idRecord, $keterangan, $ip);
            try {
                mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                // Jika id_log pada tabel audit_log belum AUTO_INCREMENT, coba sertakan id_log unik
                mysqli_stmt_close($stmt);
                $idLogBaru = "LOG-" . date("YmdHis") . "-" . strtoupper(bin2hex(random_bytes(2)));
                $stmtFallback = mysqli_prepare(
                    $conn,
                    "INSERT INTO audit_log (id_log, id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                if ($stmtFallback) {
                    mysqli_stmt_bind_param(
                        $stmtFallback,
                        "sssssss",
                        $idLogBaru,
                        $idAkun,
                        $aksi,
                        $namaTabel,
                        $idRecord,
                        $keterangan,
                        $ip
                    );
                    try {
                        mysqli_stmt_execute($stmtFallback);
                    } catch (Throwable $ignored) {
                        // Hindari memutus alur utama aplikasi jika pencatatan log gagal
                    }
                    mysqli_stmt_close($stmtFallback);
                }
                return;
            }
            mysqli_stmt_close($stmt);
        }
    }
}

if (!function_exists("id_berikutnya")) {
    /**
     * Membuat ID berurutan sesuai format tabel, contoh:
     *   id_berikutnya($conn, "riwayat_imunisasi", "id_riwayat", "RWT-", 6)  => RWT-000123
     * Nama tabel/kolom hanya boleh berasal dari kode (bukan input pengguna).
     */
    function id_berikutnya(mysqli $conn, string $tabel, string $kolom, string $prefix, int $digit): string
    {
        $awal  = strlen($prefix) + 1;
        $sql   = "SELECT COALESCE(MAX(CAST(SUBSTRING(`$kolom`, $awal) AS UNSIGNED)), 0) + 1 AS nomor
                  FROM `$tabel` WHERE `$kolom` LIKE ?";
        $like  = $prefix . "%";
        $nomor = 1;
        $stmt  = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $like);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res && ($row = mysqli_fetch_assoc($res))) {
                $nomor = (int) $row["nomor"];
            }
            mysqli_stmt_close($stmt);
        }
        return $prefix . str_pad((string) $nomor, $digit, "0", STR_PAD_LEFT);
    }
}
