<?php

/**
 * Pembungkus hashing kata sandi KANCIL.
 * Algoritma utama: Argon2id (memory 64 MB, time cost 3), sesuai G1 (REQ-N03, Keamanan #1).
 * Jika PHP tidak dikompilasi dengan Argon2, otomatis memakai PASSWORD_DEFAULT (bcrypt).
 */
if (!function_exists("opsi_argon2id")) {
    function opsi_argon2id(): array
    {
        return ["memory_cost" => 65536, "time_cost" => 3, "threads" => 1];
    }
}

if (!function_exists("hash_sandi")) {
    function hash_sandi(string $sandi): string
    {
        if (defined("PASSWORD_ARGON2ID")) {
            return password_hash($sandi, PASSWORD_ARGON2ID, opsi_argon2id());
        }
        return password_hash($sandi, PASSWORD_DEFAULT);
    }
}

if (!function_exists("sandi_berformat_hash")) {
    // true jika nilai tersimpan dikenali sebagai hash (bcrypt/argon2), bukan teks biasa
    function sandi_berformat_hash(string $tersimpan): bool
    {
        $info = password_get_info($tersimpan);
        return !empty($info["algo"]);
    }
}

if (!function_exists("verifikasi_sandi")) {
    function verifikasi_sandi(string $input, string $tersimpan): bool
    {
        if ($tersimpan === "") {
            return false;
        }
        if (sandi_berformat_hash($tersimpan)) {
            return password_verify($input, $tersimpan);
        }
        // Data lama berupa teks biasa: dibandingkan aman, lalu di-hash ulang saat login berhasil.
        return hash_equals($tersimpan, $input);
    }
}

if (!function_exists("sandi_perlu_rehash")) {
    function sandi_perlu_rehash(string $tersimpan): bool
    {
        if (!sandi_berformat_hash($tersimpan)) {
            return true;
        }
        if (defined("PASSWORD_ARGON2ID")) {
            return password_needs_rehash($tersimpan, PASSWORD_ARGON2ID, opsi_argon2id());
        }
        return false;
    }
}
