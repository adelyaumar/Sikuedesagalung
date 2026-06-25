<?php
// api/register.php
// Endpoint: POST /api/register.php

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/database.php';

// Hanya terima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

// Ambil dan decode body JSON
$body = json_decode(file_get_contents('php://input'), true);

$nama_merek  = trim($body['nama_merek']  ?? '');
$metode      = trim($body['metode']      ?? '');   // 'email' atau 'telepon'
$kontak      = trim($body['kontak']      ?? '');
$password    = $body['password']         ?? '';

// ── Validasi input ──────────────────────────────────────────
$errors = [];

if (empty($nama_merek)) {
    $errors[] = 'Nama merek tidak boleh kosong.';
}

if (!in_array($metode, ['email', 'telepon'])) {
    $errors[] = 'Metode pendaftaran tidak valid.';
}

if (empty($kontak)) {
    $errors[] = 'Email atau nomor telepon tidak boleh kosong.';
} elseif ($metode === 'email' && !filter_var($kontak, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Format email tidak valid.';
} elseif ($metode === 'telepon' && !preg_match('/^[0-9]{9,15}$/', preg_replace('/[\s\-]/', '', $kontak))) {
    $errors[] = 'Format nomor telepon tidak valid.';
}

if (strlen($password) < 8) {
    $errors[] = 'Kata sandi minimal 8 karakter.';
}

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// ── Cek duplikasi ───────────────────────────────────────────
try {
    $db = getDB();

    if ($metode === 'email') {
        $stmt = $db->prepare('SELECT id FROM pelaku_usaha WHERE email = ? LIMIT 1');
        $stmt->execute([$kontak]);
    } else {
        $stmt = $db->prepare('SELECT id FROM pelaku_usaha WHERE no_telepon = ? LIMIT 1');
        $stmt->execute([$kontak]);
    }

    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => $metode === 'email'
                ? 'Email ini sudah terdaftar. Silakan login atau gunakan email lain.'
                : 'Nomor telepon ini sudah terdaftar.',
        ]);
        exit;
    }

    // Cek duplikasi nama merek
    $stmt = $db->prepare('SELECT id FROM pelaku_usaha WHERE nama_merek = ? LIMIT 1');
    $stmt->execute([$nama_merek]);
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Nama merek sudah digunakan. Gunakan nama lain.']);
        exit;
    }

    // ── Hash password & generate token verifikasi ──────────
    $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $token_verif   = bin2hex(random_bytes(32)); // 64 karakter hex

    // ── Mode: DEV atau PRODUKSI ─────────────────────────────
    // Ubah ke false saat aplikasi sudah online dan sistem email/WA aktif
    $mode_dev = true;

    // ── Simpan ke database ──────────────────────────────────
    // Mode dev: is_verified langsung 1 (tanpa perlu klik link verifikasi)
    // Mode produksi: is_verified = 0, user harus verifikasi dulu
    $is_verified = $mode_dev ? 1 : 0;

    $stmt = $db->prepare('
        INSERT INTO pelaku_usaha
            (nama_merek, email, no_telepon, password_hash, token_verif, is_verified)
        VALUES
            (:nama_merek, :email, :telepon, :pw_hash, :token, :verified)
    ');

    $stmt->execute([
        ':nama_merek' => $nama_merek,
        ':email'      => $metode === 'email'   ? $kontak : null,
        ':telepon'    => $metode === 'telepon' ? $kontak : null,
        ':pw_hash'    => $password_hash,
        ':token'      => $mode_dev ? null : $token_verif,
        ':verified'   => $is_verified,
    ]);

    // ── Kirim verifikasi (hanya mode produksi) ──────────────
    if (!$mode_dev) {
        if ($metode === 'email') {
            /*
            // Kirim email verifikasi (gunakan PHPMailer / SMTP)
            $link = 'https://domainanda.com/api/verifikasi.php?token=' . $token_verif;
            kirimEmail($kontak, $nama_merek, $link);
            */
        } else {
            /*
            // Kirim WhatsApp via Fonnte / WA Gateway
            $pesan = 'Halo ' . $nama_merek . '! Klik link berikut untuk verifikasi: ...';
            kirimWhatsApp($kontak, $pesan);
            */
        }
    }

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => $mode_dev
            ? 'Akun "' . $nama_merek . '" berhasil dibuat. Silakan masuk sekarang.'
            : 'Akun berhasil dibuat. Silakan cek ' . ($metode === 'email' ? 'email' : 'WhatsApp') . ' Anda untuk verifikasi.',
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server. Coba lagi.']);
    // Log error ke file, jangan tampilkan ke user
    error_log('[SiKue Register] ' . $e->getMessage());
}
