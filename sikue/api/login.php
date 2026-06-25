<?php
// api/login.php
// Endpoint: POST /api/login.php

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

$body      = json_decode(file_get_contents('php://input'), true);
$merek     = trim($body['merek']    ?? '');
$password  = $body['password']      ?? '';

// ── Validasi dasar ──────────────────────────────────────────
if (empty($merek) || empty($password)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Merek dan kata sandi wajib diisi.']);
    exit;
}

// ── Cari akun berdasarkan nama merek ───────────────────────
try {
    $db = getDB();

    $stmt = $db->prepare('
        SELECT id, nama_merek, password_hash, is_verified
        FROM pelaku_usaha
        WHERE nama_merek = ?
        LIMIT 1
    ');
    $stmt->execute([$merek]);
    $akun = $stmt->fetch();

    // Gunakan pesan yang sama untuk merek tidak ditemukan & password salah
    // agar tidak membocorkan informasi akun mana yang ada
    $pesanGagal = 'Merek atau kata sandi tidak sesuai.';

    if (!$akun) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => $pesanGagal]);
        exit;
    }

    // Cek verifikasi
    if ($akun['is_verified'] == 0) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Akun belum diverifikasi. Silakan cek email / WhatsApp Anda.',
        ]);
        exit;
    }

    // Verifikasi password
    if (!password_verify($password, $akun['password_hash'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => $pesanGagal]);
        exit;
    }

    // ── Buat session ────────────────────────────────────────
    session_start();
    session_regenerate_id(true); // cegah session fixation

    $_SESSION['pelaku_usaha_id']   = $akun['id'];
    $_SESSION['nama_merek']        = $akun['nama_merek'];
    $_SESSION['login_at']          = time();

    // ── Opsional: rehash jika cost factor berubah ───────────
    if (password_needs_rehash($akun['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $db->prepare('UPDATE pelaku_usaha SET password_hash = ? WHERE id = ?')
           ->execute([$newHash, $akun['id']]);
    }

    http_response_code(200);
    echo json_encode([
        'success'    => true,
        'nama_merek' => $akun['nama_merek'],
        'redirect'   => 'dashboard.php',
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server.']);
    error_log('[SiKue Login] ' . $e->getMessage());
}
