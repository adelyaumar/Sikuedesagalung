<?php
// cetak_rekap_pelanggan.php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$pu_id = getPelakuUsahaId();
$nama_merek = getNamaMerek();
$nama_pelanggan = $_GET['nama'] ?? '';
$db = getDB();

if (empty($nama_pelanggan)) {
    die("Nama pelanggan tidak ditentukan.");
}

// 1. Ambil transaksi
$stmt = $db->prepare("SELECT * FROM transaksi WHERE pelaku_usaha_id = ? AND nama_pembeli = ? AND status = 'selesai' ORDER BY tanggal ASC");
$stmt->execute([$pu_id, $nama_pelanggan]);
$history = $stmt->fetchAll();

// 2. Ambil cicilan
$stmt_bayar = $db->prepare("
    SELECT r.* FROM riwayat_pembayaran r
    WHERE r.pelaku_usaha_id = ? AND r.nama_pelanggan = ? 
    ORDER BY r.tanggal_bayar ASC
");
$stmt_bayar->execute([$pu_id, $nama_pelanggan]);
$riwayat_cicilan = $stmt_bayar->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Piutang - <?= htmlspecialchars($nama_pelanggan) ?></title>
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
        body { font-family: 'DM Sans', sans-serif; background: var(--cream); color: var(--text-dark); padding: 30px; }
        
        .container { background: var(--brown-faint); border: 1px solid var(--border); border-radius: 20px; max-width: 900px; margin: 0 auto; padding: 30px; box-shadow: 0 4px 20px rgba(75,58,47,0.06); }
        
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid var(--border); padding-bottom: 20px; margin-bottom: 25px; }
        .title-main { font-family: 'Playfair Display', serif; font-size: 26px; color: var(--amber-dark); }
        .subtitle { font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 1px; margin-top: 3px; }
        
        .meta-info { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 25px; background: var(--white); padding: 15px 20px; border-radius: 12px; border: 1px solid var(--border); font-size: 14px; }
        
        .section-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: var(--amber-dark); margin-top: 25px; margin-bottom: 10px; border-left: 4px solid var(--brown-dark); padding-left: 10px; }
        
        table { width: 100%; border-collapse: collapse; background: var(--white); border-radius: 12px; overflow: hidden; border: 1px solid var(--border); margin-bottom: 20px; }
        th { background: var(--brown-dark); color: var(--white); padding: 12px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700; text-align: left; }
        td { padding: 12px; font-size: 13px; border-bottom: 1px solid rgba(219,200,177,0.5); font-weight: 500; }
        tr:last-child td { border-bottom: none; }
        .text-right { text-align: right; }
        
        .badge { padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-lunas { background: var(--success-bg); color: var(--success); }
        .badge-hutang { background: var(--danger-bg); color: var(--danger); }
        
        .summary-card { background: var(--white); border: 2px solid var(--border); padding: 20px; border-radius: 14px; margin-top: 25px; text-align: right; }
        .summary-row { font-size: 14px; margin-bottom: 6px; color: var(--text-muted); font-weight: 500; }
        .grand-debt { font-size: 18px; font-weight: 700; color: var(--danger); background: var(--danger-bg); display: inline-block; padding: 6px 16px; border-radius: 8px; margin-top: 8px; border: 1px solid rgba(143,29,29,0.15); }
        
        .ttd-container { display: flex; justify-content: space-between; margin-top: 50px; padding: 0 40px; }
        .ttd-box { text-align: center; font-size: 13px; font-weight: 600; color: var(--text-mid); }
        
        @media print {
            body { background: #fff; padding: 0; }
            .container { border: none; box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body onload="window.print()">

<div class="container">
    <div class="header">
        <div>
            <div class="title-main"><?= htmlspecialchars($nama_merek) ?></div>
            <div class="subtitle">Rekapitulasi Transaksi &amp; Dokumen Piutang</div>
        </div>
        <div style="text-align: right; font-size: 12px; color: var(--text-muted); font-weight: 700;">
            DIKELUARKAN OLEH SIKUE<br>Kab. Bone, Sulawesi Selatan
        </div>
    </div>

    <div class="meta-info">
        <div><strong>Nama Pelanggan :</strong> <?= htmlspecialchars($nama_pelanggan) ?></div>
        <div style="text-align: right;"><strong>Tanggal Cetak :</strong> <?= date('d M Y H:i') ?> WITA</div>
    </div>

    <div class="section-title">1. Riwayat Nota Belanja &amp; Pinjaman</div>
    <table>
        <thead>
            <tr>
                <th>No. Nota</th>
                <th>Tanggal Transaksi</th>
                <th class="text-right">Total Belanja</th>
                <th class="text-right">Telah Dibayar</th>
                <th class="text-right">Sisa Hutang</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $grand_total = 0; $grand_bayar = 0; $grand_hutang = 0;
            if (empty($history)):
            ?>
                <tr><td colspan="6" style="text-align:center; color: var(--text-muted);">Belum ada riwayat transaksi belanja.</td></tr>
            <?php 
            else:
                foreach ($history as $h): 
                    $grand_total  += $h['total'];
                    $grand_bayar  += $h['jumlah_bayar']; 
                    $grand_hutang += $h['sisa_bayar'];
                ?>
                <tr>
                    <td style="font-weight: 700; color: var(--amber-dark);">#<?= $h['no_nota'] ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($h['tanggal'])) ?></td>
                    <td class="text-right">Rp <?= number_format($h['total'], 0, ',', '.') ?></td>
                    <td class="text-right" style="color: var(--success);">Rp <?= number_format($h['jumlah_bayar'], 0, ',', '.') ?></td>
                    <td class="text-right" style="font-weight:700; color: <?= $h['sisa_bayar'] > 0 ? 'var(--danger)' : 'var(--text-dark)' ?>;">Rp <?= number_format($h['sisa_bayar'], 0, ',', '.') ?></td>
                    <td>
                        <span class="badge <?= $h['status_bayar'] == 'lunas' ? 'badge-lunas' : 'badge-hutang' ?>">
                            <?= $h['status_bayar'] == 'lunas' ? 'Lunas' : 'Utang' ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="section-title">2. Kronologi Pembayaran / Cicilan Masuk</div>
    <table>
        <thead>
            <tr>
                <th style="width: 60px;">No</th>
                <th>Tanggal &amp; Waktu Pembayaran</th>
                <th>ID Rujukan Nota</th>
                <th>Metode Transfer</th>
                <th class="text-right">Jumlah Pembayaran</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            if (empty($riwayat_cicilan)):
            ?>
                <tr><td colspan="5" style="text-align:center; color: var(--text-muted); font-style: italic;">Belum ada rekaman pembayaran cicilan yang dicatat.</td></tr>
            <?php 
            else:
                $no = 0;
                foreach ($riwayat_cicilan as $rc): 
                    $no++;
                ?>
                <tr>
                    <td><?= $no ?></td>
                    <td><?= date('d F Y - H:i', strtotime($rc['tanggal_bayar'])) ?> WITA</td>
                    <td style="font-weight:600;">Nota ID #<?= $rc['transaksi_id'] ?></td>
                    <td><span class="badge" style="background: var(--cream); color: var(--amber-dark);"><?= htmlspecialchars($rc['metode_bayar']) ?></span></td>
                    <td class="text-right" style="font-weight: 700; color: var(--success);">+ Rp <?= number_format($rc['jumlah_bayar'], 0, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="summary-card">
        <div class="summary-row">Total Akumulasi Belanja Belanja: <strong>Rp <?= number_format($grand_total, 0, ',', '.') ?></strong></div>
        <div class="summary-row">Total Dana Likuid Diterima: <strong style="color: var(--success);">Rp <?= number_format($grand_bayar, 0, ',', '.') ?></strong></div>
        <div class="grand-debt">
            TOTAL SISA PIUTANG AKTIF: Rp <?= number_format($grand_hutang, 0, ',', '.') ?>
        </div>
    </div>

    <div class="ttd-container">
        <div class="ttd-box">
            Pelanggan Bersangkutan,<br><br><br><br><br>
            ( _______________________ )
        </div>
        <div class="ttd-box">
            Manajemen Pemilik Usaha,<br><br><br><br><br>
            <strong>( <?= htmlspecialchars($nama_merek) ?> )</strong>
        </div>
    </div>
</div>

</body>
</html>