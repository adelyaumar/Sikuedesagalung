<?php
// cetak_nota.php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$pu_id = getPelakuUsahaId();
$nama_merek = getNamaMerek();
$trx_id = $_GET['id'] ?? 0;
$db = getDB();

// 1. Ambil data transaksi utama
$stmt = $db->prepare("SELECT * FROM transaksi WHERE id = ? AND pelaku_usaha_id = ?");
$stmt->execute([$trx_id, $pu_id]);
$trx = $stmt->fetch();

if (!$trx) {
    die("Data transaksi tidak ditemukan.");
}

// 2. Ambil riwayat angsuran khusus untuk nota ini
$stmt_bayar = $db->prepare("
    SELECT tanggal_bayar, jumlah_bayar, metode_bayar 
    FROM riwayat_pembayaran 
    WHERE transaksi_id = ? AND pelaku_usaha_id = ? 
    ORDER BY tanggal_bayar ASC
");
$stmt_bayar->execute([$trx_id, $pu_id]);
$riwayat_pembayaran = $stmt_bayar->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nota #<?= $trx['no_nota'] ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        :root {
            --brown-dark: #C8A27A; --brown-mid: #B38E67; --brown-faint: #FFF8F0;
            --cream: #F3E9DC; --amber-dark: #704F37; --text-dark: #4B3A2F;
            --text-muted: #806858; --border: #DBC8B1; --white: #FFFFFF;
            --success: #11664E; --success-bg: #E2F3EE; --danger: #8F1D1D; --danger-bg: #FCEBEB;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'DM Sans', sans-serif; background: var(--cream); color: var(--text-dark); padding: 20px; -webkit-font-smoothing: antialiased; }
        
        .nota-card { background: var(--brown-faint); border: 1px solid var(--border); border-radius: 16px; max-width: 400px; margin: 0 auto; overflow: hidden; box-shadow: 0 4px 12px rgba(75,58,47,0.08); }
        .nota-header { background: var(--brown-dark); padding: 24px; text-align: center; color: var(--white); position: relative; }
        .nota-header::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 4px; background: linear-gradient(-45deg, var(--brown-faint) 4px, transparent 0), linear-gradient(45deg, var(--brown-faint) 4px, transparent 0); background-size: 8px 8px; }
        
        .merek { font-family: 'Playfair Display', serif; font-size: 22px; font-weight: 700; color: var(--white); margin-bottom: 2px; }
        .alamat { font-size: 11px; font-weight: 500; opacity: 0.9; letter-spacing: 0.5px; }
        
        .nota-body { padding: 20px; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px; font-size: 12px; background: var(--white); padding: 12px; border-radius: 10px; border: 1px solid var(--border); }
        .meta-label { color: var(--text-muted); font-weight: 500; }
        .meta-val { font-weight: 700; text-align: right; }
        
        .section-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: var(--amber-dark); margin-bottom: 8px; margin-top: 15px; }
        
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tbl-calc td { padding: 6px 0; font-size: 13px; font-weight: 500; }
        .border-top { border-top: 1px dashed var(--border); padding-top: 8px !important; }
        
        .badge-status { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .bg-lunas { background: var(--success-bg); color: var(--success); }
        .bg-hutang { background: var(--danger-bg); color: var(--danger); }
        
        .log-row { display: flex; justify-content: space-between; font-size: 12px; padding: 6px 8px; background: var(--white); border-radius: 6px; margin-bottom: 4px; border: 1px solid rgba(219,200,177,0.4); }
        .log-date { color: var(--text-muted); font-weight: 500; }
        .log-amt { font-weight: 700; color: var(--success); }
        
        .nota-footer { text-align: center; padding: 20px; font-size: 11px; color: var(--text-muted); font-weight: 600; border-top: 1px dashed var(--border); }
        
        @media print {
            body { background: #fff; padding: 0; }
            .nota-card { border: none; box-shadow: none; max-width: 100%; }
        }
    </style>
</head>
<body onload="window.print()">

<div class="nota-card">
    <div class="nota-header">
        <div class="merek"><?= htmlspecialchars($nama_merek) ?></div>
        <div class="alamat">Desa Galung, Kab. Bone</div>
    </div>
    
    <div class="nota-body">
        <div class="meta-grid">
            <span class="meta-label">No. Nota</span><span class="meta-val">#<?= $trx['no_nota'] ?></span>
            <span class="meta-label">Tanggal</span><span class="meta-val"><?= date('d/m/Y H:i', strtotime($trx['tanggal'])) ?></span>
            <span class="meta-label">Pelanggan</span><span class="meta-val"><?= htmlspecialchars($trx['nama_pembeli'] ?: 'Umum') ?></span>
        </div>
        
        <div class="section-title">Rincian Pembayaran</div>
        <table class="tbl-calc">
            <tr>
                <td style="color: var(--text-muted);">Total Belanja</td>
                <td class="meta-val">Rp <?= number_format($trx['total'], 0, ',', '.') ?></td>
            </tr>
            <tr>
                <td style="color: var(--text-muted);">Total Dibayar</td>
                <td class="meta-val" style="color: var(--success);">Rp <?= number_format($trx['jumlah_bayar'], 0, ',', '.') ?></td>
            </tr>
            <tr class="border-top">
                <td style="font-weight: 700;">Sisa Hutang</td>
                <td class="meta-val" style="font-size: 14px; color: <?= $trx['sisa_bayar'] > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                    Rp <?= number_format($trx['sisa_bayar'], 0, ',', '.') ?>
                </td>
            </tr>
        </table>
        
        <div class="section-title">Riwayat Kronologi Pembayaran</div>
        <?php if (empty($riwayat_pembayaran)): ?>
            <div style="font-size: 12px; color: var(--text-muted); font-style: italic; background: var(--white); padding: 10px; border-radius: 8px; text-align: center; border: 1px dashed var(--border);">
                Belum ada rekaman pembayaran cicilan.
            </div>
        <?php else: ?>
            <?php foreach ($riwayat_pembayaran as $rb): ?>
                <div class="log-row">
                    <span class="log-date">
                        <?= date('d/m/y H:i', strtotime($rb['tanggal_bayar'])) ?> 
                        <span style="font-size: 9px; background: var(--cream); padding: 1px 4px; border-radius: 4px; text-transform: uppercase; font-weight: 700;">
                            <?= htmlspecialchars($rb['metode_bayar']) ?>
                        </span>
                    </span>
                    <span class="log-amt">+Rp <?= number_format($rb['jumlah_bayar'], 0, ',', '.') ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <div style="text-align: center; margin-top: 20px;">
            <span class="badge-status <?= $trx['status_bayar'] == 'lunas' ? 'bg-lunas' : 'bg-hutang' ?>">
                Status: <?= $trx['status_bayar'] == 'lunas' ? 'Lunas' : 'Belum Lunas' ?>
            </span>
        </div>
    </div>
    
    <div class="nota-footer">
        ~~ Terima Kasih Atas Kunjungan Anda ~~<br>
        SiKue - Manajemen Transaksi UMKM Mudah
    </div>
</div>

</body>
</html>