<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();
$nama_merek = getNamaMerek();
$pu_id = getPelakuUsahaId();
$pesan = ''; $tipe_pesan = '';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'update') {
        $pid=(int)($_POST['produk_id']??0);
        $jenis=in_array($_POST['jenis']??'',['masuk','keluar','koreksi'])?$_POST['jenis']:'masuk';
        $jumlah=(int)($_POST['jumlah']??0);
        $ket=trim($_POST['keterangan']??'');
        if($pid<=0||$jumlah<=0){$pesan='Data tidak valid.';$tipe_pesan='err';}
        else {
            $s=$db->prepare('SELECT stok_saat_ini,nama_produk FROM produk WHERE id=? AND pelaku_usaha_id=?');
            $s->execute([$pid,$pu_id]); $pr=$s->fetch();
            if($pr){
                $sl=(int)$pr['stok_saat_ini'];
                $sb=$jenis==='masuk'?$sl+$jumlah:($jenis==='keluar'?max(0,$sl-$jumlah):$jumlah);
                $db->prepare('UPDATE produk SET stok_saat_ini=? WHERE id=? AND pelaku_usaha_id=?')->execute([$sb,$pid,$pu_id]);
                $db->prepare('INSERT INTO stok (produk_id,pelaku_usaha_id,jenis,jumlah,stok_sebelum,stok_sesudah,keterangan,tanggal) VALUES (?,?,?,?,?,?,?,CURDATE())')->execute([$pid,$pu_id,$jenis,$jumlah,$sl,$sb,$ket?:null]);
                $pesan='Stok '.$pr['nama_produk'].' diperbarui: '.$sl.' &rarr; '.$sb.'.';$tipe_pesan='ok';
            }
        }
    }
}

$filter=$_GET['filter']??'semua'; $cari=trim($_GET['cari']??'');
$tgl_dari=$_GET['dari']??date('Y-m-01'); $tgl_sampai=$_GET['sampai']??date('Y-m-d');

$wp='WHERE pelaku_usaha_id=?'; $pp=[$pu_id];
if($filter==='menipis') $wp.=' AND is_aktif=1 AND stok_saat_ini<=stok_minimum';
if($filter==='habis')   $wp.=' AND is_aktif=1 AND stok_saat_ini=0';
if($filter==='aktif')   $wp.=' AND is_aktif=1';
if($cari!==''){$wp.=' AND nama_produk LIKE ?'; $pp[]='%'.$cari.'%';}
$stmt=$db->prepare("SELECT * FROM produk $wp ORDER BY stok_saat_ini ASC, nama_produk ASC");
$stmt->execute($pp); $produk_list=$stmt->fetchAll();

$ws='WHERE s.pelaku_usaha_id=? AND DATE(s.created_at) BETWEEN ? AND ?'; $ps=[$pu_id,$tgl_dari,$tgl_sampai];
$rstmt=$db->prepare("SELECT s.*,p.nama_produk FROM stok s JOIN produk p ON p.id=s.produk_id $ws ORDER BY s.created_at DESC LIMIT 100");
$rstmt->execute($ps); $riwayat=$rstmt->fetchAll();

$sm=$db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 AND stok_saat_ini<=stok_minimum AND stok_saat_ini>0'); $sm->execute([$pu_id]); $jml_menipis=(int)$sm->fetchColumn();
$sh=$db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 AND stok_saat_ini=0'); $sh->execute([$pu_id]); $jml_habis=(int)$sh->fetchColumn();
$sa=$db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1'); $sa->execute([$pu_id]); $jml_aktif=(int)$sa->fetchColumn();

$pa=$db->prepare('SELECT id,nama_produk,stok_saat_ini,satuan FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 ORDER BY nama_produk'); $pa->execute([$pu_id]); $produk_all=$pa->fetchAll();

$kata=explode(' ',$nama_merek); $inisial=strtoupper(count($kata)>=2?substr($kata[0],0,1).substr($kata[1],0,1):substr($kata[0],0,2));
function rp($n){return 'Rp '.number_format($n,0,',','.');}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>SiKue - Stok</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
    :root{
      --brown-dark:#C8A27A;--brown-mid:#B38E67;--brown-faint:#FFF8F0;--brown-pale:#E9D7C3;
      --cream:#F3E9DC;--amber:#A67B5B;--amber-light:#F7EDDE;--amber-dark:#704F37;
      --text-dark:#4B3A2F;--text-mid:#5C483A;--text-muted:#806858;--text-pale:#A18978;
      --border:#DBC8B1;--white:#FFFFFF;--sidebar-w:240px;
      --success:#11664E;--success-bg:#E2F3EE;
      --danger:#8F1D1D;--danger-bg:#FCEBEB;
      --warning:#8A540B;--warning-bg:#FDF3E5;
    }
    html,body{height:100%;font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--text-dark);-webkit-font-smoothing:antialiased;}
    .app{display:flex;min-height:100vh;}
    .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:90;pointer-events:none;}
    .sidebar-overlay.show{display:block;pointer-events:auto;}
    .sidebar{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;overflow:hidden;transition:transform .3s;box-shadow:2px 0 12px rgba(75,58,47,0.15);}
    .sidebar::before{content:'';position:absolute;top:-80px;right:-80px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.15);pointer-events:none;}
    .sidebar-close{display:none;position:absolute;top:1rem;right:1rem;width:32px;height:32px;border-radius:50%;background:rgba(0,0,0,.1);border:none;color:var(--text-dark);font-size:18px;cursor:pointer;align-items:center;justify-content:center;z-index:1;pointer-events:none;}
    .sidebar-logo{padding:1.5rem 1.25rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;}
    .logo-icon{width:36px;height:36px;background:var(--amber-dark);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .logo-name{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);line-height:1.2;}
    .logo-sub{font-size:9px;color:var(--text-dark);letter-spacing:1.5px;text-transform:uppercase;font-weight:700;}
    .sidebar-user{padding:1rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;transition:background .15s;cursor:pointer;}
    .user-avatar{width:36px;height:36px;border-radius:50%;background:var(--white);border:1.5px solid var(--amber);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--text-dark);flex-shrink:0;}
    .user-name{font-size:13px;font-weight:700;color:var(--text-dark);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .user-badge{font-size:10px;color:var(--amber-dark);font-weight:600;}
    .sidebar-nav{flex:1;padding:1rem .75rem;display:flex;flex-direction:column;gap:3px;overflow-y:auto;}
    .nav-label{font-size:9px;color:var(--amber-dark);letter-spacing:1.5px;text-transform:uppercase;padding:.5rem .5rem .25rem;margin-top:.5rem;font-weight:700;}
    .nav-item{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;text-decoration:none;color:var(--text-dark);font-size:14px;font-weight:600;transition:background .15s,color .15s;}
    .nav-item:hover{background:rgba(255,255,255,0.25);color:var(--text-dark);}
    .nav-item.active{background:var(--amber-dark);color:var(--white);font-weight:700;box-shadow:0 2px 6px rgba(0,0,0,0.15);}
    .nav-icon{font-size:16px;flex-shrink:0;width:20px;text-align:center;}
    .sidebar-footer{padding:.75rem;border-top:1px solid rgba(75,58,47,0.1);flex-shrink:0;}
    .logout-btn{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;width:100%;background:none;border:none;color:var(--danger);font-size:14px;font-family:'DM Sans',sans-serif;font-weight:700;cursor:pointer;transition:background .15s;}
    .logout-btn:hover{background:rgba(143,29,29,0.1);}
    .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;min-height:100vh;}
    .topbar{background:var(--white);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
    .topbar-left{display:flex;align-items:center;gap:12px;}
    .hamburger{display:none;width:40px;height:40px;border-radius:9px;border:1px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;flex-shrink:0;}
    .page-title{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
    .page-sub{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
    .topbar-right{display:flex;align-items:center;gap:10px;}
    .topbar-avatar{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);}
    .content{padding:1.5rem;flex:1;}
    .flash{border-radius:10px;padding:11px 16px;font-size:13px;margin-bottom:1.25rem;display:flex;align-items:center;gap:8px;font-weight:600;}
    .flash-ok{background:var(--success-bg);border:1px solid #7EC8A0;color:#085041;}
    .flash-err{background:var(--danger-bg);border:1px solid #F09595;color:var(--danger);}
    .btn{display:inline-flex;align-items:center;gap:7px;height:38px;padding:0 16px;border-radius:9px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:600;cursor:pointer;border:none;transition:background .15s,transform .1s;text-decoration:none;white-space:nowrap;}
    .btn:active{transform:scale(0.98);}
    .btn-primary{background:var(--amber-dark);color:var(--white);}
    .btn-primary:hover{background:var(--text-dark);}
    .btn-amber{background:var(--amber-dark);color:var(--white);}
    .btn-amber:hover{background:var(--text-dark);}
    .btn-sm{height:32px;padding:0 12px;font-size:12px;border-radius:7px;}
    .btn-outline{background:transparent;color:var(--text-mid);border:1.5px solid var(--border);}
    .btn-outline:hover{border-color:var(--amber-dark);color:var(--amber-dark);}
    .badge{display:inline-flex;align-items:center;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;}
    .badge-aktif,.badge-masuk{background:var(--success-bg);color:var(--success);}
    .badge-menipis,.badge-koreksi{background:var(--warning-bg);color:var(--warning);}
    .badge-habis,.badge-keluar{background:var(--danger-bg);color:var(--danger);}
    .summary-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;margin-bottom:1.25rem;}
    .sum-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1.1rem;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(75,58,47,0.02);transition:transform .15s,border-color .15s;}
    .sum-card:hover{border-color:var(--amber);transform:translateY(-2px);}
    .sum-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .sum-val{font-size:22px;font-weight:700;color:var(--text-dark);line-height:1.1;}
    .sum-label{font-size:11px;color:var(--text-muted);margin-top:2px;font-weight:600;}
    .two-col{display:grid;grid-template-columns:1fr 1.8fr;gap:1rem;align-items:start;}
    .panel{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:1rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .panel-head{padding:1rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--white);}
    .panel-title{font-size:14px;font-weight:700;color:var(--text-dark);}
    .panel-body{padding:1.25rem;}
    .form-group{margin-bottom:.875rem;}
    .form-label{display:block;font-size:11px;font-weight:700;color:var(--text-mid);letter-spacing:.5px;text-transform:uppercase;margin-bottom:5px;}
    .form-input,.form-select{width:100%;height:44px;background:var(--white);border:1.5px solid var(--border);border-radius:10px;padding:0 12px;font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--text-dark);outline:none;transition:border-color .2s,box-shadow .2s;}
    .form-input:focus,.form-select:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.12);}
    .form-input::placeholder{color:var(--text-pale);}
    .form-input:disabled{background:var(--cream);color:var(--text-pale);cursor:not-allowed;}
    .stok-preview{background:var(--amber-light);border-radius:9px;padding:10px 14px;font-size:13px;color:var(--amber-dark);margin-bottom:.875rem;line-height:1.7;font-weight:600;}
    .jenis-group{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:.875rem;}
    .jenis-label{display:flex;align-items:center;justify-content:center;gap:6px;padding:9px;border:1.5px solid var(--border);border-radius:9px;cursor:pointer;font-size:12px;font-weight:700;color:var(--text-mid);transition:border-color .15s,background .15s;text-align:center;}
    .jenis-label.masuk{border-color:var(--success);background:var(--success-bg);color:#085041;}
    .jenis-label.keluar{border-color:var(--danger);background:var(--danger-bg);color:var(--danger);}
    .jenis-label.koreksi{border-color:var(--amber-dark);background:var(--amber-light);color:var(--amber-dark);}
    .filter-bar{padding:.875rem 1.25rem;border-bottom:1px solid var(--border);display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;background:var(--white);}
    .fi{height:36px;background:var(--white);border:1.5px solid var(--border);border-radius:8px;padding:0 10px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:600;color:var(--text-dark);outline:none;}
    .fi:focus{border-color:var(--amber-dark);}
    .table-scroll{overflow-x:auto;}
    table{width:100%;border-collapse:collapse;min-width:520px;}
    thead tr{background:var(--cream);border-bottom:1px solid var(--border);}
    th{padding:10px 14px;text-align:left;font-size:11px;font-weight:700;color:var(--text-muted);letter-spacing:.5px;text-transform:uppercase;white-space:nowrap;}
    td{padding:11px 14px;font-size:13px;border-bottom:1px solid var(--border);vertical-align:middle;font-weight:500;}
    tr:last-child td{border-bottom:none;}
    tr:hover td{background:rgba(243,233,220,0.5);}
    .empty-state{padding:3rem;text-align:center;color:var(--text-pale);font-size:13px;font-weight:600;}
    .mob-list{display:none;flex-direction:column;gap:.75rem;padding:.875rem;}
    .mob-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .mc-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.5rem;}
    .mc-nama{font-size:13px;font-weight:700;}
    .mc-row{display:flex;justify-content:space-between;padding:.4rem 0;border-top:1px solid var(--border);font-size:12px;font-weight:600;}
    .mc-aksi{margin-top:.5rem;}
    @media(max-width:900px){.two-col{grid-template-columns:1fr;}.summary-row{grid-template-columns:1fr 1fr;}}
    @media(max-width:768px){.sidebar{transform:translateX(-100%);}.sidebar.open{transform:translateX(0);}.sidebar-close{display:flex;pointer-events:auto;}.main{margin-left:0;}.hamburger{display:flex;}.content{padding:1rem;}.topbar{padding:0 1rem;}.mob-list{display:flex;}.panel .table-scroll{display:none;}}
    @media(max-width:480px){.summary-row{grid-template-columns:1fr;}.jenis-group{grid-template-columns:1fr 1fr;}}
  </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupSidebar()"></div>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="tutupSidebar()">&#x2715;</button>
    <div class="sidebar-logo"><div class="logo-icon">&#x1F36A;</div><div><div class="logo-name">SiKue</div><div class="logo-sub">Manajemen UMKM</div></div></div>
    <a href="profil.php" class="sidebar-user" style="text-decoration:none;cursor:pointer;" title="Edit Profil">
      <div class="user-avatar"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;"><div class="user-name"><?= htmlspecialchars($nama_merek) ?></div><div class="user-badge">✏️ Edit Profil</div></div>
    </a>
        <nav class="sidebar-nav">
      <div class="nav-label">Menu Utama</div>
      <a class="nav-item" href="dashboard.php"><span class="nav-icon">&#x1F3E0;</span>Beranda</a>
      <a class="nav-item" href="produk.php"><span class="nav-icon">&#x1F36A;</span>Data Produk</a>
      <a class="nav-item" href="transaksi.php"><span class="nav-icon">&#x1F6D2;</span>Transaksi</a>
      <a class="nav-item" href="pelanggan.php"><span class="nav-icon">&#x1F465;</span>Buku Pelanggan</a>
      <a class="nav-item active" href="stok.php"><span class="nav-icon">&#x1F4E6;</span>Stok</a>
      <div class="nav-label">Analisis</div>
      <a class="nav-item" href="laporan.php"><span class="nav-icon">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sidebar-footer"><form action="api/logout.php" method="post"><button class="logout-btn" type="submit"><span class="nav-icon">&#x1F6AA;</span>Keluar</button></form></div>
  </aside>
  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" onclick="bukaSidebar()">&#9776;</button>
        <div><div class="page-title">Manajemen Stok</div><div class="page-sub">Pantau dan kelola stok kue kering</div></div>
      </div>
      <div class="topbar-right"><div class="topbar-avatar"><?= htmlspecialchars($inisial) ?></div></div>
    </header>
    <div class="content">
      <?php if($pesan): ?><div class="flash flash-<?= $tipe_pesan ?>"><?= $tipe_pesan==='ok'?'&#x2713;':'&#x26A0;' ?> <?= $pesan ?></div><?php endif; ?>
      <div class="summary-row">
        <div class="sum-card"><div class="sum-icon" style="background:#FAEEDA;">&#x1F4E6;</div><div><div class="sum-val"><?= $jml_aktif ?></div><div class="sum-label">Total produk aktif</div></div></div>
        <div class="sum-card"><div class="sum-icon" style="background:var(--warning-bg);">&#x26A0;&#xFE0F;</div><div><div class="sum-val" style="color:<?= $jml_menipis>0?'var(--warning)':'var(--success)' ?>"><?= $jml_menipis ?></div><div class="sum-label">Stok menipis</div></div></div>
        <div class="sum-card"><div class="sum-icon" style="background:var(--danger-bg);">&#x274C;</div><div><div class="sum-val" style="color:<?= $jml_habis>0?'var(--danger)':'var(--success)' ?>"><?= $jml_habis ?></div><div class="sum-label">Stok habis</div></div></div>
      </div>
      <div class="two-col">
        <!-- FORM UPDATE STOK -->
        <div class="panel">
          <div class="panel-head"><div class="panel-title">&#x1F4DD; Update Stok</div></div>
          <div class="panel-body">
            <form method="POST">
              <input type="hidden" name="aksi" value="update"/>
              <div class="form-group">
                <label class="form-label">Pilih Produk</label>
                <select class="form-select" name="produk_id" id="produkSel" onchange="perbaruiInfo()">
                  <option value="">-- Pilih produk --</option>
                  <?php foreach($produk_all as $p): ?>
                  <option value="<?= $p['id'] ?>" data-stok="<?= $p['stok_saat_ini'] ?>" data-satuan="<?= htmlspecialchars($p['satuan'],ENT_QUOTES) ?>"><?= htmlspecialchars($p['nama_produk']) ?> (stok: <?= $p['stok_saat_ini'] ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="stok-preview" id="stokPreview" style="display:none;">
                Stok saat ini: <strong id="infoStok">0</strong> <span id="infoSatuan"></span>
              </div>
              <div class="form-group">
                <label class="form-label">Jenis Perubahan</label>
                <div class="jenis-group">
                  <label class="jenis-label masuk" id="lMasuk"><input type="radio" name="jenis" value="masuk" checked onchange="gJenis()" style="display:none;"/> &#x1F4E5; Masuk</label>
                  <label class="jenis-label" id="lKeluar"><input type="radio" name="jenis" value="keluar" onchange="gJenis()" style="display:none;"/> &#x1F4E4; Keluar</label>
                  <label class="jenis-label" id="lKoreksi"><input type="radio" name="jenis" value="koreksi" onchange="gJenis()" style="display:none;"/> &#x1F527; Koreksi</label>
                </div>
                <div style="font-size:11px;color:var(--text-pale);margin-top:4px;" id="hintJenis">Tambahkan jumlah ke stok yang ada</div>
              </div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:.875rem;">
                <div class="form-group" style="margin-bottom:0;">
                  <label class="form-label" id="labelJml">Jumlah Masuk</label>
                  <input class="form-input" type="number" name="jumlah" id="jmlInput" placeholder="0" min="1" oninput="hitungPreview()"/>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                  <label class="form-label">Stok Setelah</label>
                  <input class="form-input" type="text" id="stokSetelah" disabled/>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">Keterangan</label>
                <input class="form-input" type="text" name="keterangan" placeholder="contoh: produksi batch ke-3..."/>
              </div>
              <button class="btn btn-primary" type="submit" style="width:100%;">Simpan Perubahan Stok</button>
            </form>
          </div>
        </div>
        <!-- PANEL KANAN -->
        <div>
          <!-- DAFTAR STOK PRODUK -->
          <div class="panel">
            <div class="panel-head"><div class="panel-title">&#x1F4CB; Status Stok Produk</div></div>
            <form method="GET"><div class="filter-bar">
              <input class="fi" type="text" name="cari" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari produk..." style="flex:1;min-width:120px;"/>
              <select class="fi" name="filter">
                <option value="semua" <?= $filter==='semua'?'selected':'' ?>>Semua</option>
                <option value="aktif" <?= $filter==='aktif'?'selected':'' ?>>Aktif</option>
                <option value="menipis" <?= $filter==='menipis'?'selected':'' ?>>Menipis</option>
                <option value="habis" <?= $filter==='habis'?'selected':'' ?>>Habis</option>
              </select>
              <button class="btn btn-primary btn-sm" type="submit">Filter</button>
            </div></form>
            <div class="table-scroll">
              <table><thead><tr><th>Produk</th><th>Satuan</th><th>Stok</th><th>Min.</th><th>Status</th></tr></thead>
              <tbody>
                <?php if(empty($produk_list)): ?><tr><td colspan="5" class="empty-state">Tidak ada produk.</td></tr>
                <?php else: foreach($produk_list as $p):
                  $stok=$p['stok_saat_ini']; $min=$p['stok_minimum'];
                  if($stok==0) $b=['habis','Habis'];
                  elseif($stok<=$min) $b=['menipis','Menipis'];
                  else $b=['aktif','Aman'];
                ?>
                <tr>
                  <td style="font-weight:500;"><?= htmlspecialchars($p['nama_produk']) ?></td>
                  <td><?= htmlspecialchars($p['satuan']) ?></td>
                  <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                      <span style="font-weight:500;font-size:16px;"><?= $stok ?></span>
                      <div style="flex:1;height:6px;background:var(--border);border-radius:3px;min-width:60px;max-width:100px;">
                        <?php $pct = $min > 0 ? min(100, round($stok/$min*50)) : ($stok>0?100:0); ?>
                        <div style="height:100%;width:<?= $pct ?>%;border-radius:3px;background:<?= $stok==0?'var(--danger)':($stok<=$min?'var(--warning)':'var(--success)') ?>;transition:width .3s;"></div>
                      </div>
                    </div>
                  </td>
                  <td><?= $min ?></td>
                  <td><span class="badge badge-<?= $b[0] ?>"><?= $b[1] ?></span></td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody></table>
            </div>
            <!-- Mobile -->
            <div class="mob-list">
              <?php if(empty($produk_list)): ?><div class="empty-state">Tidak ada produk.</div>
              <?php else: foreach($produk_list as $p):
                $stok=$p['stok_saat_ini']; $min=$p['stok_minimum'];
                if($stok==0) $b=['habis','Habis']; elseif($stok<=$min) $b=['menipis','Menipis']; else $b=['aktif','Aman'];
              ?>
              <div class="mob-card">
                <div class="mc-top"><div class="mc-nama"><?= htmlspecialchars($p['nama_produk']) ?></div><span class="badge badge-<?= $b[0] ?>"><?= $b[1] ?></span></div>
                <div class="mc-row"><span style="color:var(--text-pale);">Stok</span><span style="font-weight:500;font-size:15px;"><?= $stok ?> <?= htmlspecialchars($p['satuan']) ?></span></div>
                <div class="mc-row"><span style="color:var(--text-pale);">Minimum</span><span><?= $min ?></span></div>
              </div>
              <?php endforeach; endif; ?>
            </div>
          </div>
          <!-- RIWAYAT MUTASI -->
          <div class="panel">
            <div class="panel-head"><div class="panel-title">&#x1F4C5; Riwayat Mutasi Stok</div></div>
            <form method="GET"><div class="filter-bar">
              <input class="fi" type="date" name="dari" value="<?= $tgl_dari ?>" style="width:130px;"/>
              <span style="font-size:12px;color:var(--text-pale);">s/d</span>
              <input class="fi" type="date" name="sampai" value="<?= $tgl_sampai ?>" style="width:130px;"/>
              <button class="btn btn-primary btn-sm" type="submit">Filter</button>
            </div></form>
            <div class="table-scroll">
              <table><thead><tr><th>Produk</th><th>Tgl</th><th>Jenis</th><th>Jumlah</th><th>Sebelum</th><th>Sesudah</th><th>Ket.</th></tr></thead>
              <tbody>
                <?php if(empty($riwayat)): ?><tr><td colspan="7" class="empty-state">Tidak ada riwayat.</td></tr>
                <?php else: foreach($riwayat as $r): ?>
                <tr>
                  <td style="font-weight:500;"><?= htmlspecialchars($r['nama_produk']) ?></td>
                  <td style="font-size:12px;"><?= date('d/m/y',strtotime($r['tanggal'])) ?></td>
                  <td><span class="badge badge-<?= $r['jenis'] ?>"><?= ucfirst($r['jenis']) ?></span></td>
                  <td style="font-weight:500;color:<?= $r['jenis']==='masuk'?'var(--success)':($r['jenis']==='keluar'?'var(--danger)':'var(--warning)') ?>;"><?= $r['jenis']==='masuk'?'+':($r['jenis']==='keluar'?'-':'=') ?><?= $r['jumlah'] ?></td>
                  <td><?= $r['stok_sebelum'] ?></td>
                  <td style="font-weight:500;"><?= $r['stok_sesudah'] ?></td>
                  <td style="font-size:12px;color:var(--text-pale);"><?= htmlspecialchars($r['keterangan']??'-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody></table>
            </div>
            <!-- Mobile -->
            <div class="mob-list">
              <?php if(empty($riwayat)): ?><div class="empty-state">Tidak ada riwayat.</div>
              <?php else: foreach($riwayat as $r): ?>
              <div class="mob-card">
                <div class="mc-top"><div class="mc-nama"><?= htmlspecialchars($r['nama_produk']) ?></div><span class="badge badge-<?= $r['jenis'] ?>"><?= ucfirst($r['jenis']) ?></span></div>
                <div class="mc-row"><span style="color:var(--text-pale);">Tanggal</span><span><?= date('d M Y',strtotime($r['tanggal'])) ?></span></div>
                <div class="mc-row"><span style="color:var(--text-pale);">Perubahan</span><span style="font-weight:500;"><?= $r['stok_sebelum'] ?> &rarr; <?= $r['stok_sesudah'] ?></span></div>
                <?php if($r['keterangan']): ?><div class="mc-row"><span style="color:var(--text-pale);">Ket.</span><span><?= htmlspecialchars($r['keterangan']) ?></span></div><?php endif; ?>
              </div>
              <?php endforeach; endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
  var stokSaatIni=0, satuanSaatIni='';
  function bukaSidebar(){document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('show');document.body.style.overflow='hidden';}
  function tutupSidebar(){document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('show');document.body.style.overflow='';}
  function perbaruiInfo(){
    var sel=document.getElementById('produkSel'),opt=sel.options[sel.selectedIndex];
    var prev=document.getElementById('stokPreview');
    if(sel.value){
      stokSaatIni=parseInt(opt.dataset.stok)||0; satuanSaatIni=opt.dataset.satuan||'';
      document.getElementById('infoStok').textContent=stokSaatIni;
      document.getElementById('infoSatuan').textContent=satuanSaatIni;
      prev.style.display='block';
    } else { prev.style.display='none'; }
    hitungPreview();
  }
  function gJenis(){
    var j=document.querySelector('input[name="jenis"]:checked').value;
    var h={masuk:'Tambahkan ke stok',keluar:'Kurangi dari stok',koreksi:'Set langsung ke angka ini'};
    var l={masuk:'Jumlah Masuk',keluar:'Jumlah Keluar',koreksi:'Set Stok Menjadi'};
    document.getElementById('hintJenis').textContent=h[j];
    document.getElementById('labelJml').textContent=l[j];
    document.getElementById('lMasuk').className='jenis-label'+(j==='masuk'?' masuk':'');
    document.getElementById('lKeluar').className='jenis-label'+(j==='keluar'?' keluar':'');
    document.getElementById('lKoreksi').className='jenis-label'+(j==='koreksi'?' koreksi':'');
    hitungPreview();
  }
  function hitungPreview(){
    var j=document.querySelector('input[name="jenis"]:checked').value;
    var jml=parseInt(document.getElementById('jmlInput').value)||0;
    var hasil=j==='masuk'?stokSaatIni+jml:(j==='keluar'?Math.max(0,stokSaatIni-jml):jml);
    document.getElementById('stokSetelah').value=hasil+' '+satuanSaatIni;
  }
</script>
</body>
</html>