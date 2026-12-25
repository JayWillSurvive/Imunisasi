<?php
/** Puskesmas: semua anak. Bidan: anak di kelurahan akunnya. Peran lain: ditolak. */
function boleh_lihat_data_sensitif(mysqli $conn, ?string $idWilayahAnak): bool
{
    static $wilayah = null;
    $peran = $_SESSION["peran"] ?? "";
    if ($peran === "Puskesmas" || $peran === "Bidan") {
        return true;
    }
    if ($peran !== "Bidan") {
        return false;
    }
    if ($wilayah === null) {
        $s = mysqli_prepare($conn, "SELECT w.id_wilayah FROM wilayah w
            JOIN akun_kader_bidan a ON a.kecamatan = w.kecamatan AND a.kelurahan = w.kelurahan
            WHERE a.id_akun = ?");
        mysqli_stmt_bind_param($s, "s", $_SESSION["id_akun"]);
        mysqli_stmt_execute($s);
        $wilayah = [];
        $q = mysqli_stmt_get_result($s);
        while ($r = mysqli_fetch_assoc($q)) {
            $wilayah[$r["id_wilayah"]] = true;
        }
    }
    return isset($wilayah[(string) $idWilayahAnak]);
}
