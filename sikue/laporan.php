<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();
$nama_merek = getNamaMerek();
$pu_id = getPelakuUsahaId();
$db = getDB();

$periode = $_GET['periode'] ?? 'bulan';
$tgl_dari = $_GET['dari'] ?? date('Y-m-01');
$tgl_sampai = $_GET['sampai'] ?? date('Y-m-d');

if ($periode === 'hari')   { $tgl_dari = date('Y-m-d'); $tgl_sampai = date('Y-m-d'); }
if ($periode === 'minggu') { $tgl_dari = date('Y-m-d', strtotime('monday this week')); $tgl_sampai = date('Y-m-d'); }
if ($periode === 'bulan')  { $tgl_dari = date('Y-m-01'); $tgl_sampai = date('Y-m-d'); }

// Ringkasan transaksi
$s=$db->prepare('SELECT COUNT(*),COALESCE(SUM(total),0) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal) BETWEEN ? AND ?');
$s->execute([$pu_id,$tgl_dari,$tgl_sampai]); [$jml_trx,$total_omzet]=$s->fetch(PDO::FETCH_NUM);

$s=$db->prepare('SELECT COUNT(*) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'batal\' AND DATE(tanggal) BETWEEN ? AND ?');
$s->execute([$pu_id,$tgl_dari,$tgl_sampai]); $jml_batal=(int)$s->fetchColumn();

$s=$db->prepare('SELECT AVG(total) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal) BETWEEN ? AND ?');
$s->execute([$pu_id,$tgl_dari,$tgl_sampai]); $avg_trx=(float)$s->fetchColumn();

// TAMBAHAN PERBAIKAN: Ambil riwayat detail transaksi untuk tabel cetak dokumen formal
$st_list=$db->prepare('SELECT DATE(tanggal) as tgl, id AS id_transaksi, metode_bayar, total FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal) BETWEEN ? AND ? ORDER BY tanggal ASC');
$st_list->execute([$pu_id,$tgl_dari,$tgl_sampai]); $daftar_transaksi=$st_list->fetchAll();

// Grafik penjualan harian
$sg=$db->prepare('SELECT DATE(tanggal) AS tgl, COUNT(*) AS jml, COALESCE(SUM(total),0) AS total FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal) BETWEEN ? AND ? GROUP BY DATE(tanggal) ORDER BY tgl ASC');
$sg->execute([$pu_id,$tgl_dari,$tgl_sampai]); $grafik_raw=$sg->fetchAll();
$grafik_label=[]; $grafik_omzet=[]; $grafik_jml=[];
$tmp=[]; foreach($grafik_raw as $g) $tmp[$g['tgl']]=$g;
$d=new DateTime($tgl_dari); $de=new DateTime($tgl_sampai);
while($d<=$de){
  $k=$d->format('Y-m-d'); $lb=$d->format('d/m');
  $grafik_label[]=$lb; $grafik_omzet[]=(float)($tmp[$k]['total']??0); $grafik_jml[]=(int)($tmp[$k]['jml']??0);
  $d->modify('+1 day');
}

// Produk terlaris
$sp=$db->prepare('SELECT dt.nama_produk, SUM(dt.jumlah) AS terjual, SUM(dt.subtotal) AS pendapatan FROM detail_transaksi dt JOIN transaksi t ON t.id=dt.transaksi_id WHERE t.pelaku_usaha_id=? AND t.status=\'selesai\' AND DATE(t.tanggal) BETWEEN ? AND ? GROUP BY dt.nama_produk ORDER BY terjual DESC LIMIT 10');
$sp->execute([$pu_id,$tgl_dari,$tgl_sampai]); $top_produk=$sp->fetchAll();

// Metode pembayaran
$sm=$db->prepare('SELECT metode_bayar, COUNT(*) AS jml, SUM(total) AS total FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal) BETWEEN ? AND ? GROUP BY metode_bayar ORDER BY jml DESC');
$sm->execute([$pu_id,$tgl_dari,$tgl_sampai]); $metode_data=$sm->fetchAll();

// Stok saat ini (Menghapus LIMIT agar kalkulasi total stok di kertas print akurat)
$ss=$db->prepare('SELECT nama_produk,stok_saat_ini,stok_minimum,satuan FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 ORDER BY stok_saat_ini ASC');
$ss->execute([$pu_id]); $stok_data=$ss->fetchAll();
// TAMBAHAN PERBAIKAN: Hitung akumulasi total kuantitas stok akhir barang
$total_stok_akhir = array_sum(array_column($stok_data, 'stok_saat_ini'));

$kata=explode(' ',$nama_merek); $inisial=strtoupper(count($kata)>=2?substr($kata[0],0,1).substr($kata[1],0,1):substr($kata[0],0,2));
function rp($n){return 'Rp '.number_format($n,0,',','.');}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>SiKue - Laporan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
    :root{
      --brown-dark:#C8A27A;    /* Navbar / Sidebar */
      --brown-mid:#B38E67;     
      --brown-faint:#FFF8F0;   /* Card / Container */
      --brown-pale:#E9D7C3;    
      --cream:#F3E9DC;         /* Background utama */
      --amber:#A67B5B;         /* Button utama */
      --amber-light:#F7EDDE;   
      --amber-dark:#704F37;    
      
      /* Font & Kontras Tinggi */
      --text-dark:#4B3A2F;     /* Teks gelap utama */
      --text-mid:#5C483A;      
      --text-muted:#806858;    
      --text-pale:#A18978;     
      
      --border:#DBC8B1;        
      --white:#FFFFFF;
      --sidebar-w:240px;
      
      /* Badge Status */
      --success:#11664E;
      --success-bg:#E2F3EE;
      --danger:#8F1D1D;
      --danger-bg:#FCEBEB;
      --warning:#8A540B;
      --warning-bg:#FDF3E5;
    }
    
    html,body{
      height:100%;
      font-family:'DM Sans',sans-serif;
      background:var(--cream);
      color:var(--text-dark);
      -webkit-font-smoothing:antialiased;
      -moz-osx-font-smoothing:grayscale;
    }
    
    .app{display:flex;min-height:100vh;}
    .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:90;pointer-events:none;}
    .sidebar-overlay.show{display:block;pointer-events:auto;}
    
    .sidebar{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;overflow:hidden;transition:transform .3s;box-shadow: 2px 0 12px rgba(75,58,47,0.15);}
    .sidebar::before{content:'';position:absolute;top:-80px;right:-80px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.15);pointer-events:none;}
    .sidebar-close{display:none;position:absolute;top:1rem;right:1rem;width:32px;height:32px;border-radius:50%;background:rgba(0,0,0,.1);border:none;color:var(--text-dark);font-size:18px;cursor:pointer;align-items:center;justify-content:center;z-index:1;pointer-events:none;}
    
    .sidebar-logo{padding:1.5rem 1.25rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;}
    .logo-icon{width:36px;height:36px;background:var(--amber-dark);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .logo-name{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);line-height:1.2;}
    .logo-sub{font-size:9px;color:var(--text-dark);letter-spacing:1.5px;text-transform:uppercase;font-weight:700;}
    
    .sidebar-user{padding:1rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;text-decoration:none;}
    .user-avatar{width:36px;height:36px;border-radius:50%;background:var(--white);border:1.5px solid var(--amber);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--text-dark);flex-shrink:0;}
    .user-name{font-size:13px;font-weight:700;color:var(--text-dark);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .user-badge{font-size:10px;color:var(--amber-dark);font-weight:600;}
    
    .sidebar-nav{flex:1;padding:1rem .75rem;display:flex;flex-direction:column;gap:3px;overflow-y:auto;}
    .nav-label{font-size:9px;color:var(--amber-dark);letter-spacing:1.5px;text-transform:uppercase;padding:.5rem .5rem .25rem;margin-top:.5rem;font-weight:700;}
    .nav-item{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;text-decoration:none;color:var(--text-dark);font-size:14px;font-weight:600;transition:background .15s,color .15s;}
    .nav-item:hover{background:rgba(255,255,255,0.25);color:var(--text-dark);}
    .nav-item.active{background:var(--amber-dark);color:var(--white);font-weight:700;box-shadow: 0 2px 6px rgba(0,0,0,0.15);}
    .nav-icon{font-size:16px;flex-shrink:0;width:20px;text-align:center;}
    
    .sidebar-footer{padding:.75rem;border-top:1px solid rgba(75,58,47,0.1);flex-shrink:0;}
    .logout-btn{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;width:100%;background:none;border:none;color:var(--danger);font-size:14px;font-family:'DM Sans',sans-serif;font-weight:700;cursor:pointer;transition:background .15s;}
    .logout-btn:hover{background:rgba(143,29,29,0.1);}
    
    .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;min-height:100vh;}
    .topbar{background:var(--white);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
    .topbar-left{display:flex;align-items:center;gap:12px;}
    .hamburger{display:none;width:40px;height:40px;border-radius:9px;border:1.5px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;color:var(--text-dark);flex-shrink:0;}
    .page-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
    .page-sub{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
    .topbar-right{display:flex;align-items:center;gap:10px;}
    .topbar-avatar{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);flex-shrink:0;}
    
    .content{padding:1.5rem;flex:1;}
    
    .btn{display:inline-flex;align-items:center;gap:7px;height:38px;padding:0 16px;border-radius:9px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:700;cursor:pointer;border:none;transition:background .15s,transform .1s;text-decoration:none;white-space:nowrap;}
    .btn:active{transform:scale(0.98);}
    .btn-primary{background:var(--amber-dark);color:var(--white);}
    .btn-primary:hover{background:var(--text-dark);}
    .btn-sm{height:32px;padding:0 12px;font-size:12px;border-radius:7px;}
    
    .periode-bar{margin-bottom:1rem;}
    .periode-tabs{display:flex;gap:.5rem;margin-bottom:.5rem;flex-wrap:wrap;}
    .periode-btn{height:36px;padding:0 16px;border-radius:8px;border:1.5px solid var(--border);background:var(--white);font-size:13px;font-family:'DM Sans',sans-serif;color:var(--text-dark);font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;transition:all .15s;}
    .periode-btn.active{background:var(--amber-dark);color:var(--white);border-color:var(--amber-dark);font-weight:700;}
    .periode-btn:hover:not(.active){border-color:var(--amber-dark);background:var(--brown-faint);color:var(--text-dark);}
    .periode-custom{display:flex;align-items:center;gap:.5rem;flex-wrap:nowrap;}
    .fi{height:36px;background:var(--white);border:1.5px solid var(--border);border-radius:8px;padding:0 10px;font-size:13px;font-family:'DM Sans',sans-serif;color:var(--text-dark);font-weight:600;outline:none;min-width:0;}
    .fi:focus{border-color:var(--amber-dark);box-shadow: 0 0 0 3px rgba(112,79,55,0.1);}
    
    .summary-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;margin-bottom:1.25rem;}
    .sum-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1.1rem 1rem;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(75,58,47,0.02);transition:transform .15s,border-color .15s;}
    .sum-card:hover{border-color:var(--amber);transform:translateY(-2px);}
    .sum-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .sum-val{font-size:17px;font-weight:700;color:var(--text-dark);line-height:1.1;}
    .sum-label{font-size:11px;color:var(--text-muted);margin-top:2px;font-weight:600;}
    
    .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;}
    
    .panel{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .panel-head{padding:1.1rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--white);}
    .panel-title{font-size:14px;font-weight:700;color:var(--text-dark);}
    .chart-wrap{padding:1.25rem;height:230px;background:var(--brown-faint);}
    
    .badge{display:inline-flex;align-items:center;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;}
    .badge-masuk,.badge-aktif{background:var(--success-bg);color:var(--success);}
    .badge-keluar,.badge-habis{background:var(--danger-bg);color:var(--danger);}
    .badge-menipis{background:var(--warning-bg);color:var(--warning);}
    
    table{width:100%;border-collapse:collapse;background:var(--white);}
    thead tr{background:var(--cream);border-bottom:1px solid var(--border);}
    th{padding:11px 14px;text-align:left;font-size:11px;font-weight:700;color:var(--text-mid);letter-spacing:.5px;text-transform:uppercase;}
    td{padding:12px 14px;font-size:13px;font-weight:600;color:var(--text-dark);border-bottom:1px solid var(--border);vertical-align:middle;}
    tr:last-child td{border-bottom:none;}
    tr:hover td{background:rgba(243,233,220,0.4);}
    
    .empty-state{padding:2.5rem;text-align:center;color:var(--text-muted);font-size:13px;font-weight:600;background:var(--white);}
    .rank-bar{display:flex;align-items:center;gap:8px;}
    .rb-fill{height:6px;border-radius:3px;background:var(--amber-dark);min-width:4px;transition:width .5s;}
    
    .metode-item{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;border-bottom:1px solid var(--border);font-size:13px;font-weight:600;color:var(--text-dark);background:var(--white);}
    .metode-item:last-child{border-bottom:none;}
    
    .print-btn{background:var(--success-bg);color:var(--success);border:1px solid var(--success);font-weight:700;}
    .print-btn:hover{background:var(--success);color:var(--white);}

    /* CONTAINER ELEMEN KHUSUS PRINT FORMAL (TERSEMBUNYI DI LAYAR MONITOR) */
    .print-only-container { display: none; }
    
    /* REVISI TOTAL: STYLING FORMAT CETAK WINDOW.PRINT() SESUAI DOKUMEN LAPORAN RESMI */
    @media print {
      /* Sembunyikan semua elemen layout web interaktif */
      .sidebar, .topbar, .periode-bar, .print-btn, .summary-row, .panel, .grid-2 { 
        display: none !important; 
      }
      
      /* Reset struktur dasar kertas dokumen */
      html, body {
        background: #FFFFFF !important;
        color: #000000 !important;
        font-family: 'Times New Roman', serif, 'DM Sans', sans-serif !important;
        height: auto !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
      }
      
      .main { margin-left: 0 !important; padding: 0 !important; }
      .content { padding: 0 !important; }
      
      /* Tampilkan container khusus cetak formal */
      .print-only-container { 
        display: block !important; 
      }
      
      .print-section {
        margin-bottom: 40px;
        page-break-inside: avoid; /* Menjaga satu modul laporan tidak terpotong ke kertas sebelah */
      }
      
      /* Kop Judul Dokumen Cetak */
      .print-header {
        text-align: center;
        margin-bottom: 25px;
        text-transform: uppercase;
        border-bottom: 2px solid #000000;
        padding-bottom: 10px;
      }
      .print-brand {
        font-size: 22px;
        font-weight: bold;
        letter-spacing: 1px;
      }
      .print-title {
        font-size: 15px;
        font-weight: bold;
        margin-top: 5px;
      }
      .print-meta {
        font-size: 12px;
        text-transform: none;
        margin-top: 5px;
        font-weight: normal;
      }
      
      /* Format Desain Tabel Laporan Formal Model Excel */
      table.print-table {
        width: 100% !important;
        border-collapse: collapse !important;
        margin-top: 10px;
        background: #FFFFFF !important;
      }
      table.print-table th {
        border: 1px solid #000000 !important;
        background: #F2F2F2 !important; /* Warna header abu-abu formal */
        color: #000000 !important;
        padding: 8px 10px !important;
        font-size: 12px !important;
        font-weight: bold !important;
        text-align: center !important;
        text-transform: uppercase;
      }
      table.print-table td {
        border: 1px solid #000000 !important;
        padding: 8px 10px !important;
        font-size: 12px !important;
        color: #000000 !important;
        background: transparent !important;
      }
      
      /* Zebra striping tipis untuk kemudahan pembacaan data di kertas */
      table.print-table tbody tr:nth-child(even) {
        background-color: #F9F9F9 !important;
      }
      
      /* Baris total akumulasi di bagian bawah */
      table.print-table tr.print-total-row td {
        font-weight: bold !important;
        background: #F2F2F2 !important;
        border-top: 2px solid #000000 !important;
      }
      
      /* Ukuran Kertas Cetak A4 Potrait dengan Batas Margin Aman */
      @page {
        size: A4 portrait;
        margin: 20mm 15mm 20mm 15mm;
      }
    }
    
    @media(max-width:900px){.summary-row{grid-template-columns:1fr 1fr;}.grid-2{grid-template-columns:1fr;}}
    @media(max-width:768px){
      .sidebar{transform:translateX(-100%);}
      .sidebar.open{transform:translateX(0);}
      .sidebar-close{display:flex;pointer-events:auto;}
      .main{margin-left:0;}
      .hamburger{display:flex;}
      .content{padding:1rem;}
      .topbar{padding:0 1rem;}
    }
    @media(max-width:480px){.summary-row{grid-template-columns:1fr;}.chart-wrap{padding:1rem .5rem;}}
  </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupSidebar()"></div>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="tutupSidebar()">&#x2715;</button>
    <div class="sidebar-logo"><div class="logo-icon" style="color:var(--white);">&#x1F36A;</div><div><div class="logo-name">SiKue</div><div class="logo-sub">Manajemen UMKM</div></div></div>
    <a href="profil.php" class="sidebar-user" title="Edit Profil">
      <div class="user-avatar"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;"><div class="user-name"><?= htmlspecialchars($nama_merek) ?></div><div class="user-badge">✏️ Edit Profil</div></div>
    </a>
    <nav class="sidebar-nav">
      <div class="nav-label">Menu Utama</div>
      <a class="nav-item" href="dashboard.php"><span class="nav-icon">&#x1F3E0;</span>Beranda</a>
      <a class="nav-item" href="produk.php"><span class="nav-icon">&#x1F36A;</span>Data Produk</a>
      <a class="nav-item" href="transaksi.php"><span class="nav-icon">&#x1F6D2;</span>Transaksi</a>
      <a class="nav-item" href="pelanggan.php"><span class="nav-icon">&#x1F465;</span>Buku Pelanggan</a>
      <a class="nav-item" href="stok.php"><span class="nav-icon">&#x1F4E6;</span>Stok</a>
      <div class="nav-label">Analisis</div>
      <a class="nav-item active" href="laporan.php"><span class="nav-icon">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sidebar-footer"><form action="api/logout.php" method="post"><button class="logout-btn" type="submit"><span class="nav-icon">&#x1F6AA;</span>Keluar</button></form></div>
  </aside>
  
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" onclick="bukaSidebar()">&#9776;</button>
        <div><div class="page-title">Laporan Analisis</div></div>
      </div>
      <div class="topbar-right">
        <button class="btn btn-sm print-btn" onclick="window.print()">&#x1F5A8; Cetak Laporan</button>
        <div class="topbar-avatar"><?= htmlspecialchars($inisial) ?></div>
      </div>
    </header>
    
    <div class="content">
      <form method="GET">
        <div class="periode-bar">
          <div class="periode-tabs">
            <a class="periode-btn <?= $periode==='hari'?'active':'' ?>" href="?periode=hari">Hari Ini</a>
            <a class="periode-btn <?= $periode==='minggu'?'active':'' ?>" href="?periode=minggu">Minggu Ini</a>
            <a class="periode-btn <?= $periode==='bulan'?'active':'' ?>" href="?periode=bulan">Bulan Ini</a>
          </div>
          <div class="periode-custom">
            <input type="hidden" name="periode" value="custom"/>
            <input class="fi" type="date" name="dari" value="<?= $tgl_dari ?>" style="flex:1;"/>
            <span style="font-size:13px;color:var(--text-dark);font-weight:700;flex-shrink:0;">s/d</span>
            <input class="fi" type="date" name="sampai" value="<?= $tgl_sampai ?>" style="flex:1;"/>
            <button class="btn btn-primary btn-sm" type="submit" style="flex-shrink:0;">Terapkan</button>
          </div>
        </div>
      </form>
      <div style="font-size:12px;color:var(--text-muted);font-weight:600;margin-top:-.25rem;margin-bottom:1rem;">
        <?= htmlspecialchars($nama_merek) ?> &nbsp;·&nbsp; <?= date('d M Y',strtotime($tgl_dari)) ?> &ndash; <?= date('d M Y',strtotime($tgl_sampai)) ?>
      </div>

      <div class="summary-row">
        <div class="sum-card"><div class="sum-icon" style="background:#FFF3E0; color:#E65100;">&#x1F6D2;</div><div><div class="sum-val"><?= $jml_trx ?></div><div class="sum-label">Total Transaksi</div></div></div>
        <div class="sum-card"><div class="sum-icon" style="background:var(--success-bg); color:var(--success);">&#x1F4B0;</div><div><div class="sum-val"><?= rp($total_omzet) ?></div><div class="sum-label">Total Omzet</div></div></div>
        <div class="sum-card"><div class="sum-icon" style="background:#E3F2FD; color:#0D47A1;">&#x1F4CA;</div><div><div class="sum-val"><?= $jml_trx>0?rp($avg_trx):'Rp 0' ?></div><div class="sum-label">Rerata Per Transaksi</div></div></div>
        <div class="sum-card"><div class="sum-icon" style="background:var(--danger-bg); color:var(--danger);">&#x274C;</div><div><div class="sum-val"><?= $jml_batal ?></div><div class="sum-label">Transaksi Batal</div></div></div>
      </div>

      <div class="panel" style="margin-bottom:1rem;">
        <div class="panel-head"><div class="panel-title">&#x1F4C8; Grafik Tren Penjualan Harian</div></div>
        <div class="chart-wrap"><canvas id="chartOmzet"></canvas></div>
      </div>

      <div class="grid-2">
        <div class="panel">
          <div class="panel-head"><div class="panel-title">&#x1F3C6; Peringkat Produk Terlaris (Top 10)</div></div>
          <?php if(empty($top_produk)): ?>
          <div class="empty-state">Tidak ada data penjualan pada periode ini.</div>
          <?php else: $max_terjual = max(array_column($top_produk,'terjual')); ?>
          <table>
            <thead><tr><th>#</th><th>Nama Produk</th><th style="text-align:right;">Terjual</th><th style="text-align:right;">Pendapatan</th></tr></thead>
            <tbody>
              <?php foreach($top_produk as $i=>$p): ?>
              <tr>
                <td style="color:var(--text-muted); text-align:center; font-weight:700;"><?= $i+1 ?></td>
                <td>
                  <div style="color:var(--text-dark); font-weight:700;"><?= htmlspecialchars($p['nama_produk']) ?></div>
                  <div class="rank-bar" style="margin-top:4px;"><div class="rb-fill" style="width:<?= $max_terjual>0?round($p['terjual']/$max_terjual*100):0 ?>%;"></div></div>
                </td>
                <td style="text-align:right; font-weight:700;"><?= $p['terjual'] ?></td>
                <td style="text-align:right; color:var(--text-mid); font-weight:700;"><?= rp($p['pendapatan']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <div class="panel">
          <div class="panel-head"><div class="panel-title">&#x1F4B3; Distribusi Metode Pembayaran</div></div>
          <?php if(empty($metode_data)): ?>
          <div class="empty-state">Tidak ada data pembayaran.</div>
          <?php else: ?>
          <div class="chart-wrap" style="height:190px;"><canvas id="chartMetode"></canvas></div>
          <?php foreach($metode_data as $m): ?>
          <div class="metode-item">
            <span style="font-weight:700; color:var(--text-dark);"><?= strtoupper(htmlspecialchars($m['metode_bayar'])) ?></span>
            <div style="text-align:right;">
              <div style="font-weight:700; color:var(--text-dark);"><?= rp($m['total']) ?></div>
              <div style="font-size:11px; color:var(--text-muted); font-weight:600;"><?= $m['jml'] ?> transaksi</div>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <div class="panel">
        <div class="panel-head"><div class="panel-title">&#x1F4E6; Evaluasi Batas Minimum Stok Produk</div></div>
        <?php if(empty($stok_data)): ?>
        <div class="empty-state">Tidak ada produk yang terdaftar.</div>
        <?php else: ?>
        <table>
          <thead><tr><th>Nama Produk</th><th>Jumlah Stok Saat Ini</th><th style="text-align:right;">Batas Minimum</th><th>Status Kondisi</th></tr></thead>
          <tbody>
            <?php foreach($stok_data as $s):
              $stok=$s['stok_saat_ini']; $min=$s['stok_minimum'];
              if($stok==0) $b=['habis','Stok Kosong'];
              elseif($stok<=$min) $b=['menipis','Stok Menipis'];
              else $b=['aktif','Stok Aman'];
            ?>
            <tr>
              <td style="font-weight:700; color:var(--text-dark);"><?= htmlspecialchars($s['nama_produk']) ?></td>
              <td><span style="font-weight:700; font-size:14px; color:var(--text-dark);"><?= $stok ?></span> <span style="color:var(--text-muted); font-size:11px; font-weight:600;"><?= htmlspecialchars($s['satuan']) ?></span></td>
              <td style="text-align:right; font-weight:700; color:var(--text-mid);"><?= $min ?></td>
              <td><span class="badge badge-<?= $b[0] ?>"><?= $b[1] ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>

      <div class="print-only-container">
        
        <div class="print-section">
          <div class="print-header">
            <div class="print-brand"><?= htmlspecialchars($nama_merek) ?></div>
            <div class="print-title">Laporan Penjualan</div>
            <div class="print-meta">Periode: <?= date('d-M-y', strtotime($tgl_dari)) ?> s/d <?= date('d-M-y', strtotime($tgl_sampai)) ?></div>
          </div>
          
          <table class="print-table">
            <thead>
              <tr>
                <th style="width: 8%;">NO</th>
                <th style="width: 22%;">TANGGAL</th>
                <th>ID TRANSAKSI</th>
                <th style="width: 25%;">METODE BAYAR</th>
                <th style="width: 25%;">TOTAL PENJUALAN</th>
              </tr>
            </thead>
            <tbody>
              <?php if(empty($daftar_transaksi)): ?>
              <tr><td colspan="5" style="text-align:center;">Tidak ada data transaksi pada periode ini.</td></tr>
              <?php else: foreach($daftar_transaksi as $idx => $trx): ?>
              <tr>
                <td style="text-align:center;"><?= $idx + 1 ?></td>
                <td style="text-align:center;"><?= date('d/m/Y', strtotime($trx['tgl'])) ?></td>
                <td><?= htmlspecialchars($trx['id_transaksi']) ?></td>
                <td style="text-align:center;"><?= ucfirst(htmlspecialchars($trx['metode_bayar'])) ?></td>
                <td style="text-align:right;"><?= rp($trx['total']) ?></td>
              </tr>
              <?php endforeach; ?>
              <tr class="print-total-row">
                <td colspan="4" style="text-align:right;">Total</td>
                <td style="text-align:right;"><?= rp($total_omzet) ?></td>
              </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div style="page-break-before: always;"></div>

        <div class="print-section">
          <div class="print-header">
            <div class="print-brand"><?= htmlspecialchars($nama_merek) ?></div>
            <div class="print-title">Laporan Stok Barang</div>
            <div class="print-meta">Tanggal Cetak: <?= date('d-M-y') ?></div>
          </div>
          
          <table class="print-table">
            <thead>
              <tr>
                <th style="width: 8%;">NO</th>
                <th>NAMA BARANG</th>
                <th style="width: 20%;">STOK MINIMUM</th>
                <th style="width: 20%;">STOK AKHIR</th>
                <th style="width: 20%;">SATUAN</th>
              </tr>
            </thead>
            <tbody>
              <?php if(empty($stok_data)): ?>
              <tr><td colspan="5" style="text-align:center;">Tidak ada data produk.</td></tr>
              <?php else: foreach($stok_data as $idx => $stk): ?>
              <tr>
                <td style="text-align:center;"><?= $idx + 1 ?></td>
                <td><?= htmlspecialchars($stk['nama_produk']) ?></td>
                <td style="text-align:center;"><?= $stk['stok_minimum'] ?></td>
                <td style="text-align:center; font-weight:<?= ($stk['stok_saat_ini'] <= $stk['stok_minimum']) ? 'bold' : 'normal' ?>;">
                  <?= $stk['stok_saat_ini'] ?>
                </td>
                <td style="text-align:center;"><?= htmlspecialchars($stk['satuan']) ?></td>
              </tr>
              <?php endforeach; ?>
              <tr class="print-total-row">
                <td colspan="3" style="text-align:right;">Total</td>
                <td style="text-align:center;"><?= $total_stok_akhir ?></td>
                <td></td>
              </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        
      </div>

    </div>
  </div>
</div>

<script>
  function bukaSidebar() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('sidebarOverlay').classList.add('show');
    document.body.style.overflow = 'hidden';
  }
  function tutupSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
    document.body.style.overflow = '';
  }

  var labelGrafik = <?= json_encode($grafik_label) ?>;
  var dataOmzet   = <?= json_encode($grafik_omzet) ?>;
  var dataJml     = <?= json_encode($grafik_jml) ?>;

  const ctxOmzet = document.getElementById('chartOmzet');
  if (ctxOmzet) {
    new Chart(ctxOmzet.getContext('2d'), {
      type: 'bar',
      data: {
        labels: labelGrafik,
        datasets: [
          {
            label: 'Omzet',
            data: dataOmzet,
            backgroundColor: 'rgba(166,123,91,0.3)', 
            borderColor: '#A67B5B',
            borderWidth: 1.5,
            borderRadius: 4,
            yAxisID: 'y'
          },
          {
            label: 'Transaksi',
            data: dataJml,
            type: 'line',
            borderColor: '#704F37',
            backgroundColor: 'rgba(112,79,55,0.1)',
            borderWidth: 2.5,
            pointRadius: 4,
            pointBackgroundColor: '#FFFFFF',
            pointBorderColor: '#704F37',
            pointBorderWidth: 2,
            tension: 0.2,
            yAxisID: 'y1'
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { display: true, labels: { font: { family: "'DM Sans'", size: 12, weight: '700' }, color: '#4B3A2F', boxWidth: 12 } },
          tooltip: {
            backgroundColor: 'rgba(75,58,47,0.95)',
            titleFont: { family: "'DM Sans'", size: 12, weight: '700' },
            bodyFont: { family: "'DM Sans'", size: 12, weight: '600' },
            padding: 10,
            cornerRadius: 8,
            callbacks: {
              label: function(context) {
                let label = context.dataset.label || '';
                if (label === 'Omzet') return label + ': Rp ' + context.parsed.y.toLocaleString('id-ID');
                return label + ': ' + context.parsed.y;
              }
            }
          }
        },
        scales: {
          x: { grid: { display: false }, ticks: { font: { family: "'DM Sans'", size: 11, weight: '600' }, color: '#5C483A' } },
          y: { 
            grid: { color: 'rgba(219,200,177,0.3)', lineWidth: 1 }, 
            ticks: { 
              font: { family: "'DM Sans'", size: 11, weight: '600' }, 
              color: '#5C483A',
              callback: function(value) { return value === 0 ? '0' : 'Rp ' + (value / 1000).toFixed(0) + 'k'; }
            } 
          },
          y1: { position: 'right', grid: { display: false }, ticks: { font: { family: "'DM Sans'", size: 11, weight: '600' }, color: '#5C483A' } }
        }
      }
    });
  }

  const ctxMetode = document.getElementById('chartMetode');
  if (ctxMetode) {
    new Chart(ctxMetode.getContext('2d'), {
      type: 'doughnut',
      data: {
        labels: <?= json_encode(array_map(function($m){return strtoupper($m['metode_bayar']);}, $metode_data ?? [])) ?>,
        datasets: [{
          data: <?= json_encode(array_column($metode_data ?? [], 'jml')) ?>,
          backgroundColor: ['#A67B5B', '#704F37', '#11664E', '#8A540B'],
          borderWidth: 2,
          borderColor: '#FFFFFF'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '65%',
        plugins: {
          legend: { position: 'right', labels: { font: { family: "'DM Sans'", size: 12, weight: '700' }, color: '#4B3A2F', boxWidth: 12, padding: 12 } }
        }
      }
    });
  }
</script>
</body>
</html>