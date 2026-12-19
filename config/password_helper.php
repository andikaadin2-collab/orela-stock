<?php

/**
 * Memvalidasi kekuatan kata sandi berdasarkan kebijakan keamanan ORELA-STOCK.
 *
 * Aturan validasi:
 * 1. Minimal 8 karakter.
 * 2. Minimal 1 huruf kapital (A-Z).
 * 3. Minimal 1 huruf kecil (a-z).
 * 4. Minimal 1 angka (0-9).
 * 5. Minimal 1 simbol khusus dari daftar: @ # $ % _ * \ /
 * 6. Tidak mengandung pola berurutan atau pola keyboard (minimal 4 karakter),
 *    seperti 1234, 9876, abcd, qwerty, asdf, atau zxcv.
 * 7. Tidak mengandung username maupun nomor HP pengguna.
 *
 * @param string $password Kata sandi yang akan diperiksa
 * @param string $username Username pengguna (opsional)
 * @param string $no_hp    Nomor HP pengguna (opsional)
 * @return array           Daftar pesan error (kosong jika kata sandi valid)
 */
function validate_strong_password(string $password, string $username = '', string $no_hp = ''): array
{
    $errors = [];

    // 1. Cek panjang minimal 8 karakter
    if (mb_strlen($password, 'UTF-8') < 8) {
        $errors[] = 'Kata sandi minimal harus terdiri dari 8 karakter.';
    }

    // 2. Cek huruf besar
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 huruf besar (A-Z).';
    }

    // 3. Cek huruf kecil
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 huruf kecil (a-z).';
    }

    // 4. Cek angka
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 angka (0-9).';
    }

    // 5. Cek simbol khusus (@ # $ % _ * \ /)
    if (!preg_match('~[@#$%_*\\\\/]~', $password)) {
        $errors[] = 'Kata sandi wajib mengandung minimal 1 simbol khusus (@, #, $, %, _, *, \\, /).';
    }

    // 6. Cek pola berurutan (angka/alfabet) dan pola baris keyboard QWERTY (4 karakter beruntun)
    $lowerPassword = strtolower($password);
    $sequences = [
        '01234567890',
        '09876543210',
        'abcdefghijklmnopqrstuvwxyz',
        'zyxwvutsrqponmlkjihgfedcba',
        'qwertyuiop',
        'poiuytrewq',
        'asdfghjkl',
        'lkjhgfdsa',
        'zxcvbnm',
        'mnbvcxz',
    ];

    $hasSequence = false;
    foreach ($sequences as $seq) {
        $maxStart = strlen($seq) - 4;
        for ($i = 0; $i <= $maxStart; $i++) {
            $chunk = substr($seq, $i, 4);
            if (str_contains($lowerPassword, $chunk)) {
                $hasSequence = true;
                break 2;
            }
        }
    }

    if ($hasSequence) {
        $errors[] = 'Kata sandi tidak boleh mengandung pola berurutan atau urutan keyboard (seperti 1234, abcd, atau qwerty).';
    }

    // 7. Cek apakah mengandung username pengguna
    $cleanUsername = trim($username);
    if (mb_strlen($cleanUsername, 'UTF-8') >= 3) {
        if (str_contains($lowerPassword, mb_strtolower($cleanUsername, 'UTF-8'))) {
            $errors[] = 'Kata sandi tidak boleh mengandung username pengguna.';
        }
    }

    // 8. Cek apakah mengandung nomor HP pengguna (termasuk variasi awalan 0 / 62)
    $cleanPhone = trim($no_hp);
    if ($cleanPhone !== '') {
        $digitsOnly = preg_replace('/\D+/', '', $cleanPhone);
        $phoneVariants = [];

        if (strlen($cleanPhone) >= 4) {
            $phoneVariants[] = strtolower($cleanPhone);
        }
        if ($digitsOnly !== null && strlen($digitsOnly) >= 4) {
            $phoneVariants[] = $digitsOnly;
            if (str_starts_with($digitsOnly, '0')) {
                $phoneVariants[] = '62' . substr($digitsOnly, 1);
            } elseif (str_starts_with($digitsOnly, '62')) {
                $phoneVariants[] = '0' . substr($digitsOnly, 2);
            }
        }

        foreach (array_unique($phoneVariants) as $variant) {
            if ($variant !== '' && str_contains($lowerPassword, $variant)) {
                $errors[] = 'Kata sandi tidak boleh mengandung nomor HP pengguna.';
                break;
            }
        }
    }

    return $errors;
}

/**
 * Menghasilkan rekomendasi kata sandi acak yang kuat (12 karakter)
 * dan dipastikan lolos seluruh aturan validate_strong_password().
 *
 * @return string Kata sandi acak yang valid
 */
function generate_strong_password(): string
{
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower   = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $symbols = '@#$%_*/';
    $all     = $upper . $lower . $digits . $symbols;

    $pick = static function (string $pool): string {
        return $pool[random_int(0, strlen($pool) - 1)];
    };

    do {
        $chars = [
            $pick($upper),
            $pick($upper),
            $pick($lower),
            $pick($lower),
            $pick($digits),
            $pick($digits),
            $pick($symbols),
            $pick($symbols),
        ];

        while (count($chars) < 12) {
            $chars[] = $pick($all);
        }

        // Acak posisi karakter dengan algoritma Fisher-Yates menggunakan random_int()
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        $candidate = implode('', $chars);
    } while (!empty(validate_strong_password($candidate)));

    return $candidate;
}