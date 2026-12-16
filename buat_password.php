<?php
// Jalankan dari terminal: php buat_password.php USERNAME PASSWORD
if (PHP_SAPI !== "cli" || $argc !== 3) exit("Pakai: php buat_password.php USERNAME PASSWORD\n");
require "koneksi.php";
$h = password_hash($argv[2], PASSWORD_DEFAULT);
$s = mysqli_prepare($conn, "UPDATE akun_kader_bidan SET password_hash = ? WHERE username = ?");
mysqli_stmt_bind_param($s, "ss", $h, $argv[1]);
mysqli_stmt_execute($s);
echo mysqli_stmt_affected_rows($s) ? "OK\n" : "Username tidak ditemukan\n";
