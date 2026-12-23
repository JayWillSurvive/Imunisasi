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
