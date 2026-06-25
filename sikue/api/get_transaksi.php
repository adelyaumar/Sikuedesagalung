<?php
// ============================================================
// LETAKKAN FILE INI DI: sikue/api/get_transaksi.php
// ============================================================

// Tangkap semua error agar tidak merusak JSON output
set_error_handler(function($errno, $errstr) {
    // abaikan warning, hanya log
    error_log("get_transaksi warning: $errstr");
    return true;
});

ob_start(); // buffer output supaya tidak ada karakter liar sebelum JSON

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

// Bersihkan buffer sebelum output JSON
ob_clean();

header('Content-Type: application/json; charset=UTF-8');

// Cek session (auth.php sudah panggil session_start)
if (empty($_SESSION['pelaku_usaha_id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesi habis, silakan login ulang.']);
    exit;
}

$pu_id = (int)$_SESSION['pelaku_usaha_id'];
$id    = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID transaksi tidak valid.']);
    exit;
}

try {
    $db = getDB();

    // Cek kolom apa saja yang ada di tabel transaksi
    $cols_stmt = $db->query("SHOW COLUMNS FROM transaksi");
    $cols      = array_column($cols_stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

    $ada_jumlah_bayar = in_array('jumlah_bayar', $cols);
    $ada_sisa_bayar   = in_array('sisa_bayar',   $cols);
    $ada_status_bayar = in_array('status_bayar',  $cols);

    // Ambil transaksi
    $stmt = $db->prepare('SELECT * FROM transaksi WHERE id=? AND pelaku_usaha_id=?');
    $stmt->execute([$id, $pu_id]);
    $trx = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$trx) {
        echo json_encode(['success' => false, 'message' => 'Transaksi tidak ditemukan atau bukan milik akun ini.']);
        exit;
    }

    // Normalisasi kolom hutang — fallback jika belum ada di DB
    $total = (float)($trx['total'] ?? 0);

    if ($ada_jumlah_bayar) {
        $trx['jumlah_bayar'] = (float)($trx['jumlah_bayar'] ?? $total);
    } else {
        $trx['jumlah_bayar'] = $total;
    }

    if ($ada_sisa_bayar) {
        $trx['sisa_bayar'] = (float)($trx['sisa_bayar'] ?? 0);
    } else {
        $trx['sisa_bayar'] = 0;
    }

    if ($ada_status_bayar) {
        $trx['status_bayar'] = $trx['status_bayar'] ?? 'lunas';
    } else {
        $trx['status_bayar'] = 'lunas';
    }

    // Normalisasi field lain
    $trx['total']        = $total;
    $trx['nama_pembeli'] = $trx['nama_pembeli'] ?? '';
    $trx['metode_bayar'] = $trx['metode_bayar'] ?? 'tunai';
    $trx['catatan']      = $trx['catatan']      ?? '';
    $trx['status']       = $trx['status']       ?? 'selesai';

    // Ambil detail produk
    $stmt2 = $db->prepare('SELECT * FROM detail_transaksi WHERE transaksi_id=? ORDER BY id ASC');
    $stmt2->execute([$id]);
    $items = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as &$it) {
        $it['harga_satuan'] = (float)($it['harga_satuan'] ?? 0);
        $it['jumlah']       = (int)($it['jumlah']         ?? 0);
        $it['subtotal']     = (float)($it['subtotal']      ?? 0);
        $it['nama_produk']  = $it['nama_produk']           ?? '-';
    }
    unset($it);

    echo json_encode([
        'success' => true,
        'data'    => $trx,
        'items'   => $items,
    ], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK);

} catch (PDOException $e) {
    error_log('get_transaksi PDO error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error database. Pastikan tabel transaksi dan detail_transaksi sudah ada.',
    ]);
} catch (Exception $e) {
    error_log('get_transaksi error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
    ]);
}
