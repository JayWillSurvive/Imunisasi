<?php
require_once "koneksi.php";
require_once "auth_guard.php";

if (!empty($_SESSION["id_akun"])) {
    try {
        $id_akun = $_SESSION["id_akun"];
        $nama    = $_SESSION["nama_lengkap"] ?? $id_akun;
        $aksi    = "LOGOUT";
        $tabel   = "akun_kader_bidan";
        $ket     = "Keluar dari sistem: " . $nama;
        $ip      = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";

        $stmtLog = mysqli_prepare(
            $conn,
            "INSERT INTO audit_log (id_akun, aksi, nama_tabel, id_record, keterangan, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        if ($stmtLog) {
            mysqli_stmt_bind_param($stmtLog, "ssssss", $id_akun, $aksi, $tabel, $id_akun, $ket, $ip);
            mysqli_stmt_execute($stmtLog);
        }
    } catch (Throwable $e) {
        // Abaikan error log saat logout agar pengguna tetap bisa keluar dari sesi
    }
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();
header("Location: login.php");
exit;
