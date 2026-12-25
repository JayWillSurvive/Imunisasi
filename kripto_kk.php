<?php

/**
 * Enkripsi nomor KK dengan AES-256-GCM (menghasilkan authentication tag).
 * Kunci TIDAK disimpan di repo: set env KANCIL_KK_KEY = base64 dari 32 byte acak.
 */
const KK_CIPHER = "aes-256-gcm";

function kunci_kk(): string
{
    $kunci = base64_decode((string) getenv("KANCIL_KK_KEY"), true);
    if ($kunci === false || strlen($kunci) !== 32) {
        throw new RuntimeException("KANCIL_KK_KEY belum diatur atau bukan 32 byte.");
    }
    return $kunci;
}

// $idAnak dipakai sebagai AAD: data yang dipindah ke anak lain akan gagal diverifikasi
function enkripsi_kk(string $noKk, string $idAnak): array
{
    $iv  = random_bytes(12); // wajib baru setiap enkripsi
    $tag = "";
    $ct  = openssl_encrypt($noKk, KK_CIPHER, kunci_kk(), OPENSSL_RAW_DATA, $iv, $tag, $idAnak, 16);
    if ($ct === false) {
        throw new RuntimeException("Enkripsi KK gagal.");
    }
    return [base64_encode($ct), base64_encode($iv), base64_encode($tag)];
}

// null = tag tidak cocok (data diubah, dipindah, atau kunci salah)
function dekripsi_kk(string $ct, string $iv, string $tag, string $idAnak): ?string
{
    $ct  = base64_decode($ct, true);
    $iv  = base64_decode($iv, true);
    $tag = base64_decode($tag, true);
    if ($ct === false || $iv === false || $tag === false || strlen($iv) !== 12 || strlen($tag) !== 16) {
        return null;
    }
    $hasil = openssl_decrypt($ct, KK_CIPHER, kunci_kk(), OPENSSL_RAW_DATA, $iv, $tag, $idAnak);
    return $hasil === false ? null : $hasil;
}

// ---- NIK anak: AES-256-GCM + blind index untuk pengecekan duplikat ----

// AAD diberi prefiks "nik:" agar ciphertext NIK tidak bisa dipindah ke kolom/fungsi lain
function enkripsi_nik(string $nik, string $idAnak): array
{
    return enkripsi_kk($nik, "nik:" . $idAnak);
}

function dekripsi_nik(string $ct, string $iv, string $tag, string $idAnak): ?string
{
    return dekripsi_kk($ct, $iv, $tag, "nik:" . $idAnak);
}

// Blind index: HMAC-SHA256 dengan kunci turunan (HKDF) dari KANCIL_KK_KEY,
// jadi tidak perlu environment variable baru. Dipakai untuk UNIQUE dan pencarian NIK.
function hash_nik(string $nik): string
{
    $kunciHmac = hash_hkdf("sha256", kunci_kk(), 32, "kancil-nik-blind-index");
    return hash_hmac("sha256", $nik, $kunciHmac);
}

// Tampilan aman, contoh: 3374************49
function samarkan_nik(string $nik): string
{
    return substr($nik, 0, 4) . str_repeat("*", max(strlen($nik) - 6, 0)) . substr($nik, -2);
}
