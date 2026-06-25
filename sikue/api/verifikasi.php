<?php
// api/verifikasi.php
// Endpoint: GET /api/verifikasi.php?token=XXXXX
// User mengklik link ini dari email / WhatsApp

require_once __DIR__ . '/../config/database.php';

$token = trim($_GET['token'] ?? '');

if (empty($token) || strlen($token) !== 64) {
    header('Location: ../login.html?status=token_invalid');
    exit;
}

try {
    $db = getDB();

    // Cari akun dengan token ini yang belum terverifikasi
    $stmt = $db->prepare('
        SELECT id, nama_merek FROM pelaku_usaha
        WHERE token_verif = ? AND is_verified = 0
        LIMIT 1
    ');
    $stmt->execute([$token]);
    $akun = $stmt->fetch();

    if (!$akun) {
        // Token tidak ditemukan atau sudah digunakan
        header('Location: ../login.html?status=token_expired');
        exit;
    }

    // Tandai akun sebagai terverifikasi
    $stmt = $db->prepare('
        UPDATE pelaku_usaha
        SET is_verified = 1, token_verif = NULL
        WHERE id = ?
    ');
    $stmt->execute([$akun['id']]);

    // Redirect ke halaman login dengan pesan sukses
    header('Location: ../login.html?status=verified&merek=' . urlencode($akun['nama_merek']));
    exit;

} catch (PDOException $e) {
    error_log('[SiKue Verifikasi] ' . $e->getMessage());
    header('Location: ../login.html?status=error');
    exit;
}
