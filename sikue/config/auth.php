<?php
// config/auth.php
// Sertakan file ini di SETIAP halaman yang membutuhkan login
// Contoh penggunaan: require_once 'config/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Cek apakah user sudah login.
 * Jika belum, redirect ke halaman login.
 */
function requireLogin(): void {
    if (empty($_SESSION['pelaku_usaha_id'])) {
        header('Location: /login.html');
        exit;
    }

    // Timeout sesi: 8 jam tidak aktif
    $timeout = 8 * 60 * 60;
    if (isset($_SESSION['login_at']) && (time() - $_SESSION['login_at']) > $timeout) {
        session_unset();
        session_destroy();
        header('Location: /login.html?status=timeout');
        exit;
    }

    // Perbarui waktu aktivitas terakhir
    $_SESSION['login_at'] = time();
}

/**
 * Ambil ID pelaku usaha dari session.
 * Gunakan ini untuk filter query database.
 */
function getPelakuUsahaId(): int {
    return (int) ($_SESSION['pelaku_usaha_id'] ?? 0);
}

/**
 * Ambil nama merek dari session.
 */
function getNamaMerek(): string {
    return $_SESSION['nama_merek'] ?? '';
}
