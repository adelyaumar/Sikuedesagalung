<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$nama_merek = getNamaMerek();
$pu_id      = getPelakuUsahaId();

try {
    $db = getDB();

    $stmt = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id = ? AND is_aktif = 1');
    $stmt->execute([$pu_id]);
    $total_produk = (int)$stmt->fetchColumn();

    $stmt = $db->prepare('SELECT COUNT(*), COALESCE(SUM(total),0) FROM transaksi WHERE pelaku_usaha_id = ? AND status = "selesai" AND DATE(tanggal) = CURDATE()');
    $stmt->execute([$pu_id]);
    [$trx_hari_ini, $omzet_hari_ini] = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id = ? AND is_aktif = 1 AND stok_saat_ini <= stok_minimum');
    $stmt->execute([$pu_id]);
    $stok_hampir_habis = (int)$stmt->fetchColumn();

    $stmt = $db->prepare('SELECT nama_produk, stok_saat_ini, stok_minimum, satuan FROM produk WHERE pelaku_usaha_id = ? AND is_aktif = 1 AND stok_saat_ini <= stok_minimum ORDER BY stok_saat_ini ASC LIMIT 5');
    $stmt->execute([$pu_id]);
    $produk_menipis = $stmt->fetchAll();

    $stmt = $db->prepare('SELECT no_nota, nama_pembeli, total, metode_bayar, tanggal FROM transaksi WHERE pelaku_usaha_id = ? ORDER BY tanggal DESC LIMIT 5');
    $stmt->execute([$pu_id]);
    $transaksi_terakhir = $stmt->fetchAll();

    $stmt = $db->prepare('SELECT DATE(tanggal) AS hari, COALESCE(SUM(total),0) AS total FROM transaksi WHERE pelaku_usaha_id = ? AND status = "selesai" AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(tanggal) ORDER BY hari ASC');
    $stmt->execute([$pu_id]);
    $grafik_raw = $stmt->fetchAll();

    $grafik_data = []; $grafik_label = [];
    for ($i = 6; $i >= 0; $i--) {
        $tgl = date('Y-m-d', strtotime("-$i days"));
        $grafik_label[] = date('d/m', strtotime($tgl));
        $found = false;
        foreach ($grafik_raw as $r) { if ($r['hari'] === $tgl) { $grafik_data[] = (float)$r['total']; $found = true; break; } }
        if (!$found) $grafik_data[] = 0;
    }
} catch (PDOException $e) {
    $total_produk = $trx_hari_ini = $omzet_hari_ini = $stok_hampir_habis = 0;
    $produk_menipis = $transaksi_terakhir = [];
    $grafik_data = array_fill(0, 7, 0);
    $grafik_label = [];
    for ($i = 6; $i >= 0; $i--) $grafik_label[] = date('d/m', strtotime("-$i days"));
}

function rp($n) { return 'Rp ' . number_format($n, 0, ',', '.'); }
$kata = explode(' ', $nama_merek);
$inisial = strtoupper(count($kata) >= 2 ? substr($kata[0],0,1).substr($kata[1],0,1) : substr($kata[0],0,2));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>SiKue - Beranda</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
    :root{
      --brown-dark:#C8A27A;    
      --brown-mid:#B38E67;     
      --brown-faint:#FFF8F0;   
      --brown-pale:#E9D7C3;    
      --cream:#F3E9DC;         
      --amber:#A67B5B;         
      --amber-light:#F7EDDE;   
      --amber-dark:#704F37;    
      
      --text-dark:#4B3A2F;     
      --text-mid:#5C483A;      
      --text-muted:#806858;    
      --text-pale:#A18978;     
      
      --border:#DBC8B1;        
      --white:#FFFFFF;
      --sidebar-w:240px;
      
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
    .hamburger{display:none;width:40px;height:40px;border-radius:9px;border:1px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;color:var(--text-dark);}
    
    .page-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
    .page-sub{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
    .topbar-right{display:flex;align-items:center;gap:10px;}
    
    .notif-btn { width:38px; height:38px; border-radius:9px; border:1px solid var(--border); background:var(--white); display:flex; align-items:center; justify-content:center; font-size:16px; cursor:pointer; position:relative; }
    .notif-badge { position:absolute; top:-4px; right:-4px; width:16px; height:16px; border-radius:50%; background:var(--danger); color:var(--white); font-size:9px; font-weight:700; display:flex; align-items:center; justify-content:center; border:2px solid var(--white); }
    .topbar-avatar{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);}
    
    .content{padding:1.5rem;flex:1;}

    /* Banner Selamat Datang */
    .welcome-banner{
      background:linear-gradient(135deg, var(--brown-dark), var(--brown-mid));
      border-radius:14px;
      padding:1.6rem;
      margin-bottom:1.25rem;
      display:flex;
      align-items:center;
      justify-content:space-between;
      position:relative;
      overflow:hidden;
      box-shadow:0 6px 18px rgba(75,58,47,.08);
    }
    .welcome-banner::before { content:''; position:absolute; right:-40px; top:-40px; width:160px; height:160px; border-radius:50%; background:rgba(255,255,255,.12); }
    .welcome-banner::after  { content:''; position:absolute; right:60px; bottom:-50px; width:120px; height:120px; border-radius:50%; background:rgba(255,255,255,.07); }
    .welcome-text { z-index:1; min-width:0; }
    .welcome-greeting { font-size:13px; font-weight:600; color:var(--brown-faint); margin-bottom:3px; }
    .welcome-name{ font-family:'Playfair Display',serif; font-size:22px; font-weight:700; color:var(--white); margin-bottom:4px; }
    .welcome-sub  { font-size:12px; font-weight:500; color:var(--cream); }
    .welcome-logo { z-index:1; width:72px; height:52px; background:rgba(255,255,255,.1); border:1px solid rgba(255,255,255,.2); border-radius:11px; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:3px; flex-shrink:0; margin-left:1rem; }
    .welcome-logo-init { font-family:'Playfair Display',serif; font-size:18px; font-weight:700; color:var(--white); line-height:1; }
    .welcome-logo-sub  { font-size:8px; color:var(--brown-faint); font-weight:700; letter-spacing:1px; }

    /* Akses Cepat */
    .quick-grid { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:0.75rem; margin-bottom:1.25rem; }
    .quick-btn{
      background:var(--brown-faint);
      border:1px solid var(--border);
      border-radius:12px;
      padding:1rem .5rem;
      display:flex;
      flex-direction:column;
      align-items:center;
      gap:8px;
      text-decoration:none;
      transition:all .2s ease;
      box-shadow:0 2px 4px rgba(75,58,47,0.02);
    }
    .quick-btn:hover{ transform:translateY(-2px); border-color:var(--amber-dark); background:var(--white); }
    .quick-icon { width:38px; height:38px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:18px; }
    .quick-label { font-size:12px; font-weight:700; color:var(--text-dark); text-align:center; line-height:1.2; }

    /* Metrik Data (Selaras dgn Laporan) */
    .summary-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;margin-bottom:1.25rem;}
    .sum-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1.1rem 1rem;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(75,58,47,0.02); transition:transform .15s, border-color .15s;}
    .sum-card:hover{border-color:var(--amber); transform:translateY(-2px);}
    .sum-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .sum-val{font-size:18px;font-weight:700;color:var(--text-dark);line-height:1.1;}
    .sum-label{font-size:11px;color:var(--text-muted);margin-top:2px;font-weight:600;}
    
    /* Layout Panel Bawah */
    .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;}
    .panel{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .panel-head{padding:1.1rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--white);}
    .panel-title{font-size:14px;font-weight:700;color:var(--text-dark);}
    .panel-link{font-size:12px; font-weight:700; color:var(--amber-dark); text-decoration:none; white-space:nowrap;}
    .panel-link:hover{text-decoration:underline;}
    .chart-wrap{padding:1.25rem;height:230px;background:var(--white);}

    /* Daftar Item Panel */
    .list-item{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;border-bottom:1px solid var(--border);background:var(--white); transition:background .15s;}
    .list-item:last-child{border-bottom:none;}
    .list-item:hover{background:rgba(243,233,220,0.4);}
    .list-left { display:flex; align-items:center; gap:10px; min-width:0; }
    .list-icon { width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:14px; flex-shrink:0; }
    .list-title { font-size:13px; font-weight:700; color:var(--text-dark); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .list-sub  { font-size:11px; color:var(--text-muted); font-weight:600; margin-top:2px; }
    .list-right { text-align:right; flex-shrink:0; }

    .badge{display:inline-flex;align-items:center;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;}
    .badge-masuk,.badge-aktif{background:var(--success-bg);color:var(--success);}
    .badge-keluar,.badge-habis{background:var(--danger-bg);color:var(--danger);}
    .badge-menipis{background:var(--warning-bg);color:var(--warning);}

    .empty-state{padding:2.5rem;text-align:center;color:var(--text-muted);font-size:13px;font-weight:600;background:var(--white);}

    /* Animasi */
    .fade-up { animation:fadeUp 0.4s ease both; }
    @keyframes fadeUp{from{opacity:0;transform:translateY(10px);}to{opacity:1;transform:translateY(0);}}
    .fade-up:nth-child(1){animation-delay:.05s;}
    .fade-up:nth-child(2){animation-delay:.1s;}
    .fade-up:nth-child(3){animation-delay:.15s;}

    @media(max-width:900px){.summary-row{grid-template-columns:1fr 1fr;}.grid-2{grid-template-columns:1fr;}.quick-grid{grid-template-columns:repeat(3,1fr);}}
    @media(max-width:768px){
      .sidebar{transform:translateX(-100%);}
      .sidebar.open{transform:translateX(0);}
      .sidebar-close{display:flex;pointer-events:auto;}
      .main{margin-left:0;}
      .hamburger{display:flex;position:relative;z-index:110;pointer-events:auto!important;}
      .content{padding:1rem;}
      .topbar{padding:0 1rem;z-index:100;}
      .welcome-name{font-size:19px;}
      .summary-row{grid-template-columns:1fr;}
    }
    @media(max-width:480px){.quick-grid{grid-template-columns:repeat(2,1fr); gap:.5rem;}.welcome-logo{display:none;}}
  </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupSidebar()"></div>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="tutupSidebar()">&#x2715;</button>
    <div class="sidebar-logo">
      <div class="logo-icon" style="color:var(--white);">&#x1F36A;</div>
      <div><div class="logo-name">SiKue</div><div class="logo-sub">Manajemen UMKM</div></div>
    </div>
    <a href="profil.php" class="sidebar-user" title="Edit Profil">
      <div class="user-avatar"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;"><div class="user-name"><?= htmlspecialchars($nama_merek) ?></div><div class="user-badge">✏️ Edit Profil</div></div>
    </a>
    <nav class="sidebar-nav">
      <div class="nav-label">Menu Utama</div>
      <a class="nav-item active" href="dashboard.php"><span class="nav-icon">&#x1F3E0;</span>Beranda</a>
      <a class="nav-item" href="produk.php"><span class="nav-icon">&#x1F36A;</span>Data Produk</a>
      <a class="nav-item" href="transaksi.php"><span class="nav-icon">&#x1F6D2;</span>Transaksi</a>
      <a class="nav-item" href="pelanggan.php"><span class="nav-icon">&#x1F465;</span>Buku Pelanggan</a>
      <a class="nav-item" href="stok.php"><span class="nav-icon">&#x1F4E6;</span>Stok</a>
      <div class="nav-label">Analisis</div>
      <a class="nav-item" href="laporan.php"><span class="nav-icon">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sidebar-footer">
      <form action="api/logout.php" method="post"><button class="logout-btn" type="submit"><span class="nav-icon">&#x1F6AA;</span>Keluar</button></form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" onclick="bukaSidebar()">&#9776;</button>
        <div>
          <div class="page-title">Beranda</div>
          <div class="page-sub" id="hariIni"></div>
        </div>
      </div>
      <div class="topbar-right">
        <?php if ($stok_hampir_habis > 0): ?>
        <div class="notif-btn" title="<?= $stok_hampir_habis ?> produk stok menipis">
          &#x1F514;<div class="notif-badge"><?= $stok_hampir_habis ?></div>
        </div>
        <?php endif; ?>
        <div class="topbar-avatar"><?= htmlspecialchars($inisial) ?></div>
      </div>
    </header>

    <div class="content">

      <div class="welcome-banner fade-up">
        <div class="welcome-text">
          <div class="welcome-greeting">Selamat datang kembali &#x1F44B;</div>
          <div class="welcome-name"><?= htmlspecialchars($nama_merek) ?></div>
          <div class="welcome-sub">Sistem Informasi Usaha Kue Kering &mdash; Desa Galung</div>
        </div>
        <div class="welcome-logo">
          <div class="welcome-logo-init"><?= htmlspecialchars($inisial) ?></div>
          <div class="welcome-logo-sub">LOGO</div>
        </div>
      </div>

      <div class="quick-grid">
        <a class="quick-btn fade-up" href="transaksi.php">
          <div class="quick-icon" style="background:#FFF3E0; color:#E65100;">&#x1F6D2;</div>
          <div class="quick-label">Catat Transaksi</div>
        </a>
        <a class="quick-btn fade-up" href="produk.php">
          <div class="quick-icon" style="background:var(--success-bg); color:var(--success);">&#x1F36A;</div>
          <div class="quick-label">Tambah Produk</div>
        </a>
        <a class="quick-btn fade-up" href="stok.php">
          <div class="quick-icon" style="background:#E3F2FD; color:#0D47A1;">&#x1F4E6;</div>
          <div class="quick-label">Stok Masuk</div>
        </a>
        <a class="quick-btn fade-up" href="laporan.php">
          <div class="quick-icon" style="background:#F3E5F5; color:#4A148C;">&#x1F4CA;</div>
          <div class="quick-label">Lihat Laporan</div>
        </a>
        <a class="quick-btn fade-up" href="pelanggan.php">
          <div class="quick-icon" style="background:#E0F2F1; color:#004D40;">&#x1F465;</div>
          <div class="quick-label">Buku Pelanggan</div>
        </a>
      </div>

      <div class="summary-row">
        <div class="sum-card fade-up">
          <div class="sum-icon" style="background:var(--success-bg); color:var(--success);">&#x1F36A;</div>
          <div>
            <div class="sum-val"><?= $total_produk ?></div>
            <div class="sum-label">Total Jenis Produk Aktif</div>
          </div>
        </div>
        <div class="sum-card fade-up">
          <div class="sum-icon" style="background:#FFF3E0; color:#E65100;">&#x1F6D2;</div>
          <div>
            <div class="sum-val"><?= $trx_hari_ini ?></div>
            <div class="sum-label"><?= $trx_hari_ini > 0 ? 'Omzet: '.rp($omzet_hari_ini) : 'Belum ada transaksi hari ini' ?></div>
          </div>
        </div>
        <div class="sum-card fade-up">
          <div class="sum-icon" style="background:<?= $stok_hampir_habis > 0 ? 'var(--danger-bg)' : 'var(--success-bg)' ?>; color:<?= $stok_hampir_habis > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
            <?= $stok_hampir_habis > 0 ? '&#x26A0;&#xFE0F;' : '&#x2705;' ?>
          </div>
          <div>
            <div class="sum-val" style="color:<?= $stok_hampir_habis > 0 ? 'var(--danger)' : 'var(--success)' ?>"><?= $stok_hampir_habis ?></div>
            <div class="sum-label"><?= $stok_hampir_habis > 0 ? 'Produk butuh isi ulang' : 'Semua stok produk aman' ?></div>
          </div>
        </div>
      </div>

      <div class="grid-2">
        <div class="panel">
          <div class="panel-head">
            <div class="panel-title">&#x1F4C8; Omzet 7 Hari Terakhir</div>
            <a class="panel-link" href="laporan.php">Selengkapnya &rarr;</a>
          </div>
          <div class="chart-wrap"><canvas id="chartOmzet"></canvas></div>
        </div>

        <div class="panel">
          <div class="panel-head">
            <div class="panel-title">&#x26A0;&#xFE0F; Evaluasi Stok Menipis</div>
            <a class="panel-link" href="stok.php">Kelola Stok &rarr;</a>
          </div>
          <?php if (empty($produk_menipis)): ?>
          <div class="empty-state">&#x2705; Semua stok dalam kondisi aman.</div>
          <?php else: foreach ($produk_menipis as $p): 
            $status = $p['stok_saat_ini'] == 0 ? 'habis' : 'menipis';
            $label_status = $p['stok_saat_ini'] == 0 ? 'Habis' : 'Sisa '.$p['stok_saat_ini'];
          ?>
          <div class="list-item">
            <div class="list-left">
              <div class="list-icon" style="background:var(--danger-bg); color:var(--danger);">&#x1F4E6;</div>
              <div>
                <div class="list-title"><?= htmlspecialchars($p['nama_produk']) ?></div>
                <div class="list-sub">Batas Minimum: <?= $p['stok_minimum'] ?> <?= htmlspecialchars($p['satuan']) ?></div>
              </div>
            </div>
            <div class="list-right">
              <span class="badge badge-<?= $status ?>"><?= $label_status ?></span>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <div class="panel" style="margin-bottom:1rem;">
        <div class="panel-head">
          <div class="panel-title">&#x1F6D2; Riwayat Transaksi Terakhir</div>
          <a class="panel-link" href="transaksi.php">Lihat Semua &rarr;</a>
        </div>
        <?php if (empty($transaksi_terakhir)): ?>
        <div class="empty-state">
          Belum ada catatan transaksi.<br>
          <a href="transaksi.php" style="color:var(--amber-dark);font-weight:700;text-decoration:none;display:inline-block;margin-top:8px;">+ Catat transaksi baru</a>
        </div>
        <?php else: foreach ($transaksi_terakhir as $t): ?>
        <div class="list-item">
          <div class="list-left">
            <div class="list-icon" style="background:var(--success-bg); color:var(--success);">&#x1F4B0;</div>
            <div>
              <div class="list-title"><?= htmlspecialchars($t['no_nota']) ?></div>
              <div class="list-sub"><?= htmlspecialchars($t['nama_pembeli'] ?? 'Pelanggan Umum') ?> &middot; <?= date('d M Y, H:i', strtotime($t['tanggal'])) ?></div>
            </div>
          </div>
          <div class="list-right">
            <div style="font-weight:700; color:var(--text-dark);"><?= rp($t['total']) ?></div>
            <div class="list-sub"><?= strtoupper(htmlspecialchars($t['metode_bayar'])) ?></div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

    </div>
  </div>
</div>

<script>
  // Format Tanggal Topbar
  document.getElementById('hariIni').textContent = new Date().toLocaleDateString('id-ID', {
    weekday:'long', day:'numeric', month:'long', year:'numeric'
  });

  // Sidebar 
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

  // Grafik Beranda (Diselaraskan dengan gaya laporan.php)
  const ctxOmzet = document.getElementById('chartOmzet');
  if (ctxOmzet) {
    new Chart(ctxOmzet.getContext('2d'), {
      type: 'bar',
      data: {
        labels: <?= json_encode($grafik_label) ?>,
        datasets: [{
          label: 'Omzet',
          data: <?= json_encode($grafik_data) ?>,
          backgroundColor: 'rgba(166,123,91,0.3)', 
          borderColor: '#A67B5B',
          borderWidth: 1.5,
          borderRadius: 4
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { 
          legend: { display: false }, 
          tooltip: { 
            backgroundColor: 'rgba(75,58,47,0.95)',
            titleFont: { family: "'DM Sans'", size: 12, weight: '700' },
            bodyFont: { family: "'DM Sans'", size: 12, weight: '600' },
            padding: 10,
            cornerRadius: 8,
            callbacks: { label: ctx => 'Rp ' + ctx.parsed.y.toLocaleString('id-ID') } 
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
          }
        }
      }
    });
  }
</script>
</body>
</html>