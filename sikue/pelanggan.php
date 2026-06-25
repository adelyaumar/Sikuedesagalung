<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$nama_merek = getNamaMerek();
$pu_id      = getPelakuUsahaId();
$pesan      = '';
$tipe_pesan = '';
$db         = getDB();

// ── HANDLE POST PEMBAYARAN HUTANG ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

if ($aksi === 'bayar') {
        $nama_p    = trim($_POST['nama_pelanggan'] ?? '');
        $jml_bayar = (float)($_POST['jumlah_bayar'] ?? 0);
        $metode    = $_POST['metode_bayar'] ?? 'tunai';

        if ($nama_p && $jml_bayar > 0) {
            // 1. Ambil semua transaksi hutang milik pelanggan ini, urut dari yang terlama
            $stmt = $db->prepare("
                SELECT id, total, jumlah_bayar, sisa_bayar
                FROM transaksi
                WHERE pelaku_usaha_id=? AND nama_pembeli=?
                  AND status='selesai' AND status_bayar!='lunas'
                ORDER BY tanggal ASC
            ");
            $stmt->execute([$pu_id, $nama_p]);
            $hutang_list = $stmt->fetchAll();

            $sisa_input = $jml_bayar;
            foreach ($hutang_list as $h) {
                if ($sisa_input <= 0) break;

                $id_trx     = $h['id'];
                $sisa_htg   = (float)$h['sisa_bayar'];
                $curr_bayar = (float)$h['jumlah_bayar'];

                // Tentukan nominal yang dialokasikan untuk nota ini
                $nominal_terpakai = 0;

                if ($sisa_input >= $sisa_htg) {
                    $nominal_terpakai = $sisa_htg;
                    $baru_bayar = $curr_bayar + $sisa_htg;
                    $sisa_input -= $sisa_htg;
                    
                    $u = $db->prepare("UPDATE transaksi SET jumlah_bayar=?, sisa_bayar=0, status_bayar='lunas' WHERE id=?");
                    $u->execute([$baru_bayar, $id_trx]);
                } else {
                    $nominal_terpakai = $sisa_input;
                    $baru_bayar = $curr_bayar + $sisa_input;
                    $baru_sisa  = $sisa_htg - $sisa_input;
                    $sisa_input = 0;

                    $u = $db->prepare("UPDATE transaksi SET jumlah_bayar=?, sisa_bayar=?, status_bayar='belum_lunas' WHERE id=?");
                    $u->execute([$baru_bayar, $baru_sisa, $id_trx]);
                }

                // ── [BAGIAN BARU] SIMPAN LOG KRONOLOGI KE TABEL riwayat_pembayaran ──
                if ($nominal_terpakai > 0) {
                    $ins_log = $db->prepare("
                        INSERT INTO riwayat_pembayaran 
                        (transaksi_id, pelaku_usaha_id, nama_pelanggan, tanggal_bayar, jumlah_bayar, metode_bayar) 
                        VALUES (?, ?, ?, NOW(), ?, ?)
                    ");
                    $ins_log->execute([$id_trx, $pu_id, $nama_p, $nominal_terpakai, $metode]);
                }
            }

            $pesan = "Berhasil mencatat pembayaran dari <strong>" . htmlspecialchars($nama_p) . "</strong> sebesar <strong>Rp " . number_format($jml_bayar,0,',','.') . "</strong> dan log riwayat telah disimpan.";
            $tipe_pesan = "sukses";
        } else {
            $pesan = "Jumlah pembayaran tidak valid.";
            $tipe_pesan = "gagal";
        }
    }
}

// ── AMBIL DATA BUKU PELANGGAN ────────────────────────────────
$stmt = $db->prepare("
    SELECT 
        nama_pembeli,
        COUNT(id) AS total_transaksi,
        SUM(total) AS total_belanja,
        SUM(CASE WHEN status_bayar != 'lunas' THEN sisa_bayar ELSE 0 END) AS total_hutang,
        MAX(tanggal) AS transaksi_terakhir
    FROM transaksi
    WHERE pelaku_usaha_id = ? AND status = 'selesai' AND nama_pembeli IS NOT NULL AND nama_pembeli != ''
    GROUP BY nama_pembeli
    ORDER BY total_hutang DESC, transaksi_terakhir DESC
");
$stmt->execute([$pu_id]);
$pelanggan_list = $stmt->fetchAll();

$kata = explode(' ', $nama_merek);
$inisial = strtoupper(count($kata) >= 2 ? substr($kata[0],0,1).substr($kata[1],0,1) : substr($kata[0],0,2));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>SiKue - Buku Pelanggan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
    :root{
      --brown-dark:#C8A27A; --brown-mid:#B38E67; --brown-faint:#FFF8F0; --brown-pale:#E9D7C3;
      --cream:#F3E9DC; --amber:#A67B5B; --amber-light:#F7EDDE; --amber-dark:#704F37;
      --text-dark:#4B3A2F; --text-mid:#5C483A; --text-muted:#806858; --text-pale:#A18978;
      --border:#DBC8B1; --white:#FFFFFF; --sidebar-w:240px;
      --success:#11664E; --success-bg:#E2F3EE; --danger:#8F1D1D; --danger-bg:#FCEBEB;
    }
    
    html,body{ height:100%; font-family:'DM Sans',sans-serif; background:var(--cream); color:var(--text-dark); -webkit-font-smoothing:antialiased; }
    .app{display:flex;min-height:100vh;}
    .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:90;pointer-events:none;}
    .sidebar-overlay.show{display:block;pointer-events:auto;}
    
    /* SIDEBAR */
    .sidebar{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;overflow:hidden;transition:transform .3s;box-shadow:2px 0 12px rgba(75,58,47,0.15);}
    .sidebar::before{content:'';position:absolute;top:-80px;right:-80px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.15);pointer-events:none;}
    .sidebar-close{display:none;position:absolute;top:1rem;right:1rem;width:32px;height:32px;border-radius:50%;background:rgba(0,0,0,.1);border:none;color:var(--text-dark);font-size:18px;cursor:pointer;align-items:center;justify-content:center;}
    .sidebar-logo{padding:1.5rem 1.25rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;}
    .logo-icon{width:36px;height:36px;background:var(--amber-dark);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;}
    .logo-name{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);line-height:1.2;}
    .logo-sub{font-size:9px;color:var(--text-dark);letter-spacing:1.5px;text-transform:uppercase;font-weight:700;}
    
    .sidebar-user{padding:1rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;text-decoration:none;}
    .user-avatar{width:36px;height:36px;border-radius:50%;background:var(--white);border:1.5px solid var(--amber);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--text-dark);}
    .user-name{font-size:13px;font-weight:700;color:var(--text-dark);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .user-badge{font-size:10px;color:var(--amber-dark);font-weight:600;}
    
    .sidebar-nav{flex:1;padding:1rem .75rem;display:flex;flex-direction:column;gap:3px;overflow-y:auto;}
    .nav-label{font-size:9px;color:var(--amber-dark);letter-spacing:1.5px;text-transform:uppercase;padding:.5rem .5rem .25rem;margin-top:.5rem;font-weight:700;}
    .nav-item{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;text-decoration:none;color:var(--text-dark);font-size:14px;font-weight:600;transition:all .15s;}
    .nav-item:hover{background:rgba(255,255,255,0.25);}
    .nav-item.active{background:var(--amber-dark);color:var(--white);font-weight:700;box-shadow:0 2px 6px rgba(0,0,0,0.15);}
    .nav-icon{font-size:16px;width:20px;text-align:center;}
    .sidebar-footer{padding:.75rem;border-top:1px solid rgba(75,58,47,0.1);}
    .logout-btn{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;width:100%;background:none;border:none;color:var(--danger);font-size:14px;font-family:'DM Sans',sans-serif;font-weight:700;cursor:pointer;}
    .logout-btn:hover{background:rgba(143,29,29,0.1);}
    
    .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;min-height:100vh;}
    .topbar{background:var(--white);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
    .topbar-left{display:flex;align-items:center;gap:12px;}
    .hamburger{display:none;width:40px;height:40px;border-radius:9px;border:1.5px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;color:var(--text-dark);flex-shrink:0;}
    
    .page-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
    .page-sub{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
    .topbar-avatar{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);flex-shrink:0;}

    .search-bar{display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;}
    .search-wrap{position:relative;flex:1;max-width:360px;}
    .search-icon{position:absolute;left:11px;top:50%;transform:translateY(-50%);font-size:13px;color:var(--text-muted);pointer-events:none;}
    .search-input{width:100%;height:38px;background:var(--white);border:1.5px solid var(--border);border-radius:9px;padding:0 12px 0 34px;font-family:'DM Sans',sans-serif;font-size:13px;font-weight:500;color:var(--text-dark);outline:none;transition:border-color .2s;}
    .search-input:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.1);}
    
    .content{padding:1.5rem;flex:1;}

    /* NOTIFIKASI */
    .alert { padding:12px 16px; border-radius:12px; font-size:13px; font-weight:600; margin-bottom:1.25rem; display:flex; align-items:center; gap:10px; line-height:1.4; }
    .alert-sukses { background:var(--success-bg); color:var(--success); border:1px solid rgba(17,102,78,0.15); }
    .alert-gagal { background:var(--danger-bg); color:var(--danger); border:1px solid rgba(143,29,29,0.15); }

    /* PANEL */
    .panel{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;}
    .panel-head{padding:1.1rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--white);}
    .panel-title{font-size:14px;font-weight:700;color:var(--text-dark);}
    .panel-count{font-size:12px;font-weight:700;color:var(--amber-dark);background:var(--amber-light);padding:3px 10px;border-radius:12px;}

    /* ACCORDION ITEMS DESIGN */
    .row-pelanggan { border-bottom:1px solid var(--border); background:var(--white); }
    .list-item{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;cursor:pointer;transition:background .15s;}
    .list-item:hover{background:rgba(243,233,220,0.35);}
    
    .cust-info{display:flex;align-items:center;gap:12px;min-width:0;flex:1.5;}
    .cust-avatar{width:40px;height:40px;border-radius:10px;background:var(--amber-light);color:var(--amber-dark);font-size:15px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
    .cust-name{font-size:14px;font-weight:700;color:var(--text-dark);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .cust-meta{font-size:11px;color:var(--text-muted);font-weight:600;margin-top:2px;}

    .cust-stats{display:flex;align-items:center;gap:2rem;flex:2;justify-content:flex-end;padding-right:1rem;}
    .stat-box{text-align:right;}
    .stat-val{font-size:13px;font-weight:700;color:var(--text-dark);}
    .stat-lbl{font-size:10px;color:var(--text-pale);text-transform:uppercase;font-weight:700;letter-spacing:0.5px;}

    .cust-action{flex:1.2;display:flex;justify-content:flex-end;gap:6px;min-width:180px;}
    
    /* RINCIAN TRANSAKSI SLIDEOUT (ACCORDION) */
    .detail-transaksi { display:none; background:var(--brown-faint); padding:0 18px 16px 70px; border-top:1px dashed var(--border); }
    .detail-transaksi.open { display:block; }
    
    .tbl-detail { width:100%; border-collapse:collapse; margin-top:10px; font-size:12.5px; }
    .tbl-detail th { text-align:left; padding:8px; color:var(--text-muted); font-weight:700; border-bottom:1px solid var(--border); text-transform:uppercase; font-size:10px; letter-spacing:0.5px; }
    .tbl-detail td { padding:10px 8px; border-bottom:1px solid rgba(219,200,177,0.4); color:var(--text-dark); font-weight:500; }
    .tbl-detail tr:last-child td { border-bottom:none; }
    
    /* BUTTONS */
    .btn-action{height:34px;padding:0 12px;border-radius:8px;font-family:'DM Sans',sans-serif;font-size:12px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:all .15s;}
    .btn-pay{background:var(--amber);color:var(--white);border:none;}
    .btn-pay:hover{background:var(--amber-dark);transform:translateY(-1px);}
    .btn-print{background:var(--white);color:var(--text-mid);border:1px solid var(--border);}
    .btn-print:hover{background:var(--amber-light);border-color:var(--amber-dark);}
    .btn-mini-print { background:var(--white); border:1px solid var(--border); padding:3px 8px; border-radius:5px; font-size:11px; font-weight:600; color:var(--text-mid); cursor:pointer; }
    .btn-mini-print:hover { border-color:var(--amber-dark); background:var(--amber-light); }
    
    .badge-status { padding:3px 8px; border-radius:12px; font-size:10px; font-weight:700; text-transform:uppercase; }
    .bg-lunas { background:var(--success-bg); color:var(--success); }
    .bg-hutang { background:var(--danger-bg); color:var(--danger); }
    .badge-lunas{background:var(--success-bg); color:var(--success); padding:6px 12px; border-radius:20px; font-size:11px; font-weight:700; display:inline-block;}
    .empty-state{padding:4rem 2rem;text-align:center;color:var(--text-muted);font-size:13px;font-weight:600;background:var(--white);}

    /* MODAL */
    .modal-overlay{position:fixed;inset:0;background:rgba(75,58,47,0.4);backdrop-filter:blur(2px);z-index:200;display:none;align-items:center;justify-content:center;padding:1rem;opacity:0;transition:opacity .2s ease;}
    .modal-overlay.show{display:flex;opacity:1;}
    .modal-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:16px;width:100%;max-width:400px;overflow:hidden;}
    .modal-head{padding:1.25rem 1.5rem;background:var(--white);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;}
    .modal-title{font-family:'Playfair Display',serif;font-size:16px;font-weight:700;color:var(--text-dark);}
    .modal-close{background:none;border:none;font-size:20px;color:var(--text-muted);cursor:pointer;}
    .modal-body{padding:1.5rem;}
    .info-box{background:var(--amber-light);border:1px solid var(--border);border-radius:10px;padding:12px;font-size:12.5px;color:var(--text-mid);margin-bottom:1.25rem;}
    
    .form-group{margin-bottom:1.1rem;}
    .form-label{display:block;font-size:11px;font-weight:700;color:var(--text-mid);text-transform:uppercase;margin-bottom:6px;}
    .input-wrap{position:relative;display:flex;align-items:center;}
    .input-prefix{position:absolute;left:12px;font-size:13px;font-weight:700;color:var(--text-muted);}
    .form-input{width:100%;height:40px;background:var(--white);border:1px solid var(--border);border-radius:8px;padding:0 12px 0 36px;font-family:'DM Sans',sans-serif;font-size:13.5px;outline:none;}
    .btn-max{position:absolute;right:8px;height:26px;padding:0 8px;background:var(--cream);border:1px solid var(--border);border-radius:5px;font-size:10px;font-weight:700;cursor:pointer;}
    .form-select{width:100%;height:40px;background:var(--white);border:1px solid var(--border);border-radius:8px;padding:0 12px;font-family:'DM Sans',sans-serif;font-size:13.5px;cursor:pointer;}
    .modal-foot{padding:1rem 1.5rem;background:var(--white);border-top:1px solid var(--border);display:flex;gap:10px;justify-content:flex-end;}
    .btn-cancel{height:38px;padding:0 16px;background:var(--white);border:1px solid var(--border);border-radius:8px;font-weight:600;cursor:pointer;}
    .btn-submit{height:38px;padding:0 18px;background:var(--success);color:var(--white);border:none;border-radius:8px;font-weight:700;cursor:pointer;}

    @media(max-width:768px){
      .sidebar{transform:translateX(-100%);}
      .sidebar.open{transform:translateX(0);}
      .sidebar-close{display:flex;}
      .main{margin-left:0;}
      .hamburger{display:flex;}
      .content{padding:1rem;}
      .topbar{padding:0 1rem;}
      .list-item{flex-direction:column;align-items:stretch;gap:12px;}
      .cust-stats{justify-content:flex-start;padding-left:0;gap:1.5rem;}
      .cust-action{justify-content:flex-start;}
      .detail-transaksi { padding:10px; }
    }
  </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupSidebar()"></div>

<div class="modal-overlay" id="mdlBayar" onclick="if(event.target===this)mdlClose()">
  <div class="modal-card">
    <div class="modal-head">
      <div class="modal-title">Catat Cicilan / Pelunasan</div>
      <button class="modal-close" onclick="mdlClose()">&times;</button>
    </div>
    <form action="" method="post">
      <input type="hidden" name="aksi" value="bayar">
      <input type="hidden" name="nama_pelanggan" id="bNama">
      <div class="modal-body">
        <div class="info-box" id="bInfo"></div>
        <div class="form-group">
          <label class="form-label" for="bJml">Jumlah Pembayaran</label>
          <div class="input-wrap">
            <span class="input-prefix">Rp</span>
            <input class="form-input" type="number" step="any" name="jumlah_bayar" id="bJml" required placeholder="0">
            <button class="btn-max" type="button" onclick="bayarLunas()">Lunas</button>
          </div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" for="bMetode">Metode Pembayaran</label>
          <select class="form-select" name="metode_bayar" id="bMetode">
            <option value="tunai">Tunai / Cash</option>
            <option value="transfer">Transfer Bank</option>
            <option value="qris">QRIS</option>
          </select>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn-cancel" type="button" onclick="mdlClose()">Batal</button>
        <button class="btn-submit" type="submit">Simpan Pembayaran</button>
      </div>
    </form>
  </div>
</div>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="tutupSidebar()">&#x2715;</button>
    <div class="sidebar-logo">
      <div class="logo-icon" style="color:var(--white);">&#x1F36A;</div>
      <div><div class="logo-name">SiKue</div><div class="logo-sub">Manajemen UMKM</div></div>
    </div>
    <a href="profil.php" class="sidebar-user">
      <div class="user-avatar"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;"><div class="user-name"><?= htmlspecialchars($nama_merek) ?></div><div class="user-badge">✏️ Edit Profil</div></div>
    </a>
    <nav class="sidebar-nav">
      <div class="nav-label">Menu Utama</div>
      <a class="nav-item" href="dashboard.php"><span class="nav-icon">&#x1F3E0;</span>Beranda</a>
      <a class="nav-item" href="produk.php"><span class="nav-icon">&#x1F36A;</span>Data Produk</a>
      <a class="nav-item" href="transaksi.php"><span class="nav-icon">&#x1F6D2;</span>Transaksi</a>
      <a class="nav-item active" href="pelanggan.php"><span class="nav-icon">&#x1F465;</span>Buku Pelanggan</a>
      <a class="nav-item" href="stok.php"><span class="nav-icon">&#x1F4E6;</span>Stok</a>
      <div class="nav-label">Analisis</div>
      <a class="nav-item" href="laporan.php"><span class="nav-icon">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sidebar-footer">
      <form action="api/logout.php" method="post">
        <button class="logout-btn" type="submit"><span class="nav-icon">&#x1F6AA;</span>Keluar</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" onclick="bukaSidebar()">&#9776;</button>
        <div>
          <div class="page-title">Buku Pelanggan</div>
          <div class="page-sub">Riwayat belanja &amp; kelola hutang pelanggan</div>
        </div>
      </div>
      <div class="topbar-avatar"><?= htmlspecialchars($inisial) ?></div>
    </header>

    <div class="content">
      <?php if (!empty($pesan)): ?>
        <div class="alert alert-<?= $tipe_pesan ?>"><?= $pesan ?></div>
      <?php endif; ?>

      <div class="search-bar">
        <div class="search-wrap">
          <span class="search-icon">&#x1F50D;</span>
          <input class="search-input" type="text" placeholder="Cari nama pelanggan..." oninput="filterPel(this.value)">
        </div>
      </div>

      <div class="panel">
        <div class="panel-head">
          <div class="panel-title">Daftar Kontak Pelanggan</div>
          <div class="panel-count" id="totalCount"><?= count($pelanggan_list) ?> Orang</div>
        </div>

        <div id="wrapperList">
          <?php if (empty($pelanggan_list)): ?>
            <div class="empty-state">Belum ada catatan history transaksi untuk pelanggan.</div>
          <?php else: $idx = 0; foreach ($pelanggan_list as $p): 
            $idx++;
            $p_inisial = strtoupper(substr($p['nama_pembeli'], 0, 2));
            $has_hutang = $p['total_hutang'] > 0;
            $nama_p_clean = $p['nama_pembeli'];
          ?>
            <div class="row-pelanggan" data-nama="<?= strtolower(htmlspecialchars($nama_p_clean)) ?>">
              <div class="list-item" onclick="toggleDetail('det-<?= $idx ?>', event)">
                <div class="cust-info">
                  <div class="cust-avatar"><?= htmlspecialchars($p_inisial) ?></div>
                  <div style="min-width:0;">
                    <div class="cust-name"><?= htmlspecialchars($nama_p_clean) ?></div>
                    <div class="cust-meta">Klik untuk detail • Terakhir: <?= date('d/m/Y', strtotime($p['transaksi_terakhir'])) ?></div>
                  </div>
                </div>

                <div class="cust-stats">
                  <div class="stat-box">
                    <div class="stat-val"><?= $p['total_transaksi'] ?>x</div>
                    <div class="stat-lbl">Belanja</div>
                  </div>
                  <div class="stat-box">
                    <div class="stat-val">Rp <?= number_format($p['total_belanja'], 0, ',', '.') ?></div>
                    <div class="stat-lbl">Total</div>
                  </div>
                  <div class="stat-box">
                    <div class="stat-val" style="color: <?= $has_hutang ? 'var(--danger)' : 'var(--success)' ?>;">
                      Rp <?= number_format($p['total_hutang'], 0, ',', '.') ?>
                    </div>
                    <div class="stat-lbl">Hutang</div>
                  </div>
                </div>

                <div class="cust-action" onclick="event.stopPropagation();">
                  <button class="btn-action btn-print" type="button" onclick="cetakRekapPelanggan('<?= urlencode($nama_p_clean) ?>')">
                    <span>🖨️</span> Rekap
                  </button>
                  <?php if ($has_hutang): ?>
                    <button class="btn-action btn-pay" type="button" onclick="bkBayar('<?= addslashes($nama_p_clean) ?>', <?= (float)$p['total_hutang'] ?>)">
                      <span>💵</span> Bayar
                    </button>
                  <?php else: ?>
                    <span class="badge-lunas">✓ Lunas</span>
                  <?php endif; ?>
                </div>
              </div>

              <div class="detail-transaksi" id="det-<?= $idx ?>">
                <table class="tbl-detail">
                  <thead>
                    <tr>
                      <th>Tanggal / Waktu</th>
                      <th>Total Belanja</th>
                      <th>Telah Dibayar</th>
                      <th>Sisa Hutang</th>
                      <th>Status</th>
                      <th style="text-align:right;">Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                      // Ambil history transaksi spesifik pelanggan ini
                      $det_stmt = $db->prepare("SELECT id, tanggal, total, jumlah_bayar, sisa_bayar, status_bayar FROM transaksi WHERE pelaku_usaha_id=? AND nama_pembeli=? AND status='selesai' ORDER BY tanggal DESC");
                      $det_stmt->execute([$pu_id, $nama_p_clean]);
                      $list_trx = $det_stmt->fetchAll();
                      foreach($list_trx as $t):
                    ?>
                    <tr>
                      <td><?= date('d M Y H:i', strtotime($t['tanggal'])) ?></td>
                      <td>Rp <?= number_format($t['total'], 0, ',', '.') ?></td>
                      <td>Rp <?= number_format($t['jumlah_bayar'], 0, ',', '.') ?></td>
                      <td style="color:<?= $t['sisa_bayar']>0?'var(--danger)':'var(--success)' ?>;">Rp <?= number_format($t['sisa_bayar'], 0, ',', '.') ?></td>
                      <td>
                        <span class="badge-status <?= $t['status_bayar']=='lunas'?'bg-lunas':'bg-hutang' ?>">
                          <?= $t['status_bayar']=='lunas'?'Lunas':'Belum Lunas' ?>
                        </span>
                      </td>
                      <td style="text-align:right;">
                        <button class="btn-mini-print" onclick="cetakNotaTrx(<?= $t['id'] ?>)">🖨️ Cetak Nota</button>
                      </td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  function bukaSidebar() { document.getElementById('sidebar').classList.add('open'); document.getElementById('sidebarOverlay').classList.add('show'); }
  function tutupSidebar() { document.getElementById('sidebar').classList.remove('open'); document.getElementById('sidebarOverlay').classList.remove('show'); }

  // Fungsi memicu Dropdown Rincian Transaksi
  function toggleDetail(id, event) {
    document.getElementById(id).classList.toggle('open');
  }

  var _hutang = 0;
  function bkBayar(nama, hutang) {
    _hutang = hutang;
    document.getElementById('bNama').value = nama;
    document.getElementById('bJml').value  = '';
    document.getElementById('bInfo').innerHTML = 'Pelanggan: <strong>'+nama+'</strong><br>Sisa Hutang: <strong>Rp '+parseFloat(hutang).toLocaleString('id-ID')+'</strong>';
    document.getElementById('mdlBayar').classList.add('show');
    setTimeout(function(){ document.getElementById('bJml').focus(); }, 180);
  }
  function mdlClose() { document.getElementById('mdlBayar').classList.remove('show'); }
  function bayarLunas() { document.getElementById('bJml').value = Math.round(_hutang); }

  // Fungsi Cetak 1: Rekapitulasi Kolektif per Pelanggan
  function cetakRekapPelanggan(namaPelanggan) {
    window.open('cetak_rekap_pelanggan.php?nama=' + namaPelanggan, 'CetakRekap', 'width=800,height=600,scrollbars=yes');
  }

  // Fungsi Cetak 2: Nota Spesifik per Transaksi (Hari itu)
  function cetakNotaTrx(idTransaksi) {
    window.open('cetak_nota.php?id=' + idTransaksi, 'CetakNota', 'width=450,height=650,scrollbars=yes');
  }

  function filterPel(q) {
    var query = q.toLowerCase().trim();
    var items = document.querySelectorAll('#wrapperList .row-pelanggan');
    var count = 0;
    items.forEach(function(item) {
      if (item.getAttribute('data-nama').indexOf(query) !== -1) {
        item.style.display = 'block'; count++;
      } else {
        item.style.display = 'none';
      }
    });
    document.getElementById('totalCount').textContent = count + " Orang";
  }
  document.addEventListener('keydown', function(e) { if (e.key === 'Escape') mdlClose(); });
</script>
</body>
</html>