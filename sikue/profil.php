<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$nama_merek = getNamaMerek();
$pu_id      = getPelakuUsahaId();
$db         = getDB();
$pesan      = '';
$tipe_pesan = '';

// Ambil data profil lengkap
$stmt = $db->prepare('SELECT * FROM pelaku_usaha WHERE id=?');
$stmt->execute([$pu_id]);
$profil = $stmt->fetch();

// ── HANDLE POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    // UPDATE INFO DASAR
    if ($aksi === 'update_dasar') {
        $nama_baru  = trim($_POST['nama_merek']  ?? '');
        $email      = trim($_POST['email']        ?? '');
        $telepon    = trim($_POST['no_telepon']   ?? '');
        $whatsapp   = trim($_POST['whatsapp']     ?? '');
        $kota       = trim($_POST['kota']         ?? '');
        $alamat     = trim($_POST['alamat']       ?? '');
        $deskripsi  = trim($_POST['deskripsi_usaha'] ?? '');

        if (empty($nama_baru)) {
            $pesan = 'Nama merek tidak boleh kosong.'; $tipe_pesan = 'err';
        } else {
            // Cek nama merek duplikat (kecuali milik sendiri)
            $cek = $db->prepare('SELECT id FROM pelaku_usaha WHERE nama_merek=? AND id!=?');
            $cek->execute([$nama_baru, $pu_id]);
            if ($cek->fetch()) {
                $pesan = 'Nama merek sudah digunakan akun lain.'; $tipe_pesan = 'err';
            } else {
                $db->prepare('UPDATE pelaku_usaha SET nama_merek=?,email=?,no_telepon=?,whatsapp=?,kota=?,alamat=?,deskripsi_usaha=? WHERE id=?')
                   ->execute([$nama_baru, $email?:null, $telepon?:null, $whatsapp?:null, $kota?:null, $alamat?:null, $deskripsi?:null, $pu_id]);
                $_SESSION['nama_merek'] = $nama_baru;
                $nama_merek = $nama_baru;
                $pesan = 'Informasi dasar berhasil diperbarui.'; $tipe_pesan = 'ok';
            }
        }
    }

    // UPDATE LEGALITAS
    if ($aksi === 'update_legalitas') {
        $label_halal         = trim($_POST['label_halal']          ?? '');
        $no_sertifikat_halal = trim($_POST['no_sertifikat_halal']  ?? '');
        $izin_produksi       = trim($_POST['izin_produksi']        ?? '');
        $no_pirt             = trim($_POST['no_pirt']              ?? '');
        $no_bpom             = trim($_POST['no_bpom']              ?? '');

        $db->prepare('UPDATE pelaku_usaha SET label_halal=?,no_sertifikat_halal=?,izin_produksi=?,no_pirt=?,no_bpom=? WHERE id=?')
           ->execute([$label_halal?:null,$no_sertifikat_halal?:null,$izin_produksi?:null,$no_pirt?:null,$no_bpom?:null,$pu_id]);
        $pesan = 'Informasi legalitas berhasil diperbarui.'; $tipe_pesan = 'ok';
    }

    // UPDATE SOSMED
    if ($aksi === 'update_sosmed') {
        $instagram = trim($_POST['instagram'] ?? '');
        $facebook  = trim($_POST['facebook']  ?? '');
        $website   = trim($_POST['website']   ?? '');

        $db->prepare('UPDATE pelaku_usaha SET instagram=?,facebook=?,website=? WHERE id=?')
           ->execute([$instagram?:null,$facebook?:null,$website?:null,$pu_id]);
        $pesan = 'Media sosial berhasil diperbarui.'; $tipe_pesan = 'ok';
    }

    // GANTI PASSWORD
    if ($aksi === 'ganti_password') {
        $pw_lama  = $_POST['password_lama']  ?? '';
        $pw_baru  = $_POST['password_baru']  ?? '';
        $pw_ulang = $_POST['password_ulang'] ?? '';

        if (!password_verify($pw_lama, $profil['password_hash'])) {
            $pesan = 'Password lama tidak sesuai.'; $tipe_pesan = 'err';
        } elseif (strlen($pw_baru) < 8) {
            $pesan = 'Password baru minimal 8 karakter.'; $tipe_pesan = 'err';
        } elseif (!preg_match('/[A-Z]/', $pw_baru)) {
            $pesan = 'Password harus mengandung minimal 1 huruf kapital (A-Z).'; $tipe_pesan = 'err';
        } elseif (!preg_match('/[a-z]/', $pw_baru)) {
            $pesan = 'Password harus mengandung minimal 1 huruf kecil (a-z).'; $tipe_pesan = 'err';
        } elseif (!preg_match('/[0-9]/', $pw_baru)) {
            $pesan = 'Password harus mengandung minimal 1 angka (0-9).'; $tipe_pesan = 'err';
        } elseif (!preg_match('/[^A-Za-z0-9]/', $pw_baru)) {
            $pesan = 'Password harus mengandung minimal 1 karakter khusus (!@#$%^&* dll).'; $tipe_pesan = 'err';
        } elseif ($pw_baru !== $pw_ulang) {
            $pesan = 'Konfirmasi password tidak cocok.'; $tipe_pesan = 'err';
        } else {
            $hash = password_hash($pw_baru, PASSWORD_BCRYPT);
            $db->prepare('UPDATE pelaku_usaha SET password_hash=? WHERE id=?')->execute([$hash, $pu_id]);
            $pesan = 'Password berhasil diubah.'; $tipe_pesan = 'ok';
        }
    }

    // Refresh profil setelah update
    $stmt = $db->prepare('SELECT * FROM pelaku_usaha WHERE id=?');
    $stmt->execute([$pu_id]);
    $profil = $stmt->fetch();
}

// Statistik ringkasan
$s = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1'); $s->execute([$pu_id]); $jml_produk = (int)$s->fetchColumn();
$s = $db->prepare('SELECT COUNT(*),COALESCE(SUM(total),0) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\''); $s->execute([$pu_id]); [$jml_trx,$total_omzet] = $s->fetch(PDO::FETCH_NUM);
$s = $db->prepare('SELECT COALESCE(SUM(sisa_bayar),0) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND status_bayar!=\'lunas\''); $s->execute([$pu_id]); $total_hutang = (float)$s->fetchColumn();

$kata    = explode(' ', $nama_merek);
$inisial = strtoupper(count($kata)>=2?substr($kata[0],0,1).substr($kata[1],0,1):substr($kata[0],0,2));
function rp($n){return 'Rp '.number_format($n,0,',','.');}
function val($v){return htmlspecialchars($v??'');}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>SiKue &mdash; Profil Usaha</title>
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
  /* Alias untuk kode lama */
  --br:var(--brown-dark);--bm:var(--brown-mid);--bf:var(--brown-faint);--bp:var(--brown-pale);
  --cr:var(--cream);--am:var(--amber);--al:var(--amber-light);--ad:var(--amber-dark);
  --td:var(--text-dark);--tm:var(--text-mid);--tu:var(--text-muted);--tp:var(--text-pale);
  --bo:var(--border);--wh:var(--white);--sw:var(--sidebar-w);
  --sg:var(--success);--sb:var(--success-bg);
  --dg:var(--danger);--db:var(--danger-bg);
  --wg:var(--warning);--wb:var(--warning-bg);
}
html,body{min-height:100%;font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--text-dark);-webkit-font-smoothing:antialiased;}
.app{display:flex;min-height:100vh;}

/* SIDEBAR */
.ov{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:89;pointer-events:none;}
.ov.on{display:block;pointer-events:auto;}
.sb{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:90;overflow:hidden;transition:transform .3s;box-shadow:2px 0 12px rgba(75,58,47,0.15);}
.sb::before{content:'';position:absolute;top:-80px;right:-80px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.15);pointer-events:none;}
@media(max-width:768px){.sb{transform:translateX(-100%);}}
.sb.open{transform:none!important;}
.sb-x{display:none;position:absolute;top:.875rem;right:.875rem;width:30px;height:30px;border-radius:50%;background:rgba(0,0,0,.1);border:none;color:var(--text-dark);font-size:16px;cursor:pointer;z-index:1;}
.sb-logo{padding:1.5rem 1.25rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;}
.sb-li{width:36px;height:36px;background:var(--amber-dark);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.sb-ln{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);line-height:1.2;}
.sb-ls{font-size:9px;color:var(--text-dark);letter-spacing:1.5px;text-transform:uppercase;font-weight:700;}
.sb-user{padding:1rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;text-decoration:none;transition:background .15s;}
.sb-user:hover{background:rgba(255,255,255,0.1);}
.sb-av{width:36px;height:36px;border-radius:50%;background:var(--white);border:1.5px solid var(--amber);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--text-dark);flex-shrink:0;}
.sb-un{font-size:13px;font-weight:700;color:var(--text-dark);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.sb-ub{font-size:10px;color:var(--amber-dark);font-weight:600;}
.sb-nav{flex:1;padding:1rem .75rem;display:flex;flex-direction:column;gap:3px;overflow-y:auto;}
.nl{font-size:9px;color:var(--amber-dark);letter-spacing:1.5px;text-transform:uppercase;padding:.5rem .5rem .25rem;margin-top:.5rem;font-weight:700;}
.ni{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;text-decoration:none;color:var(--text-dark);font-size:14px;font-weight:600;transition:background .15s,color .15s;}
.ni:hover{background:rgba(255,255,255,0.25);color:var(--text-dark);}
.ni.on{background:var(--amber-dark);color:var(--white);font-weight:700;box-shadow:0 2px 6px rgba(0,0,0,0.15);}
.ni-ic{font-size:16px;flex-shrink:0;width:20px;text-align:center;}
.sb-ft{padding:.75rem;border-top:1px solid rgba(75,58,47,0.1);flex-shrink:0;}
.lo-btn{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:9px;width:100%;background:none;border:none;color:var(--danger);font-size:14px;font-family:'DM Sans',sans-serif;font-weight:700;cursor:pointer;transition:background .15s;}
.lo-btn:hover{background:rgba(143,29,29,0.1);}

/* MAIN */
.main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;min-height:100vh;}
@media(max-width:768px){.main{margin-left:0;}}
.topbar{background:var(--white);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:40;}
.tb-l{display:flex;align-items:center;gap:12px;}
.hbg{display:none;width:40px;height:40px;border-radius:9px;border:1px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;flex-shrink:0;}
@media(max-width:768px){.hbg{display:flex;}.sb-x{display:flex;}.topbar{padding:0 1rem;}}
.pt{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
.ps{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
.tb-av{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);}
.ct{padding:1.5rem;flex:1;max-width:800px;}
@media(max-width:768px){.ct{padding:1rem;}}

/* FLASH */
.flash{border-radius:9px;padding:10px 14px;font-size:13px;margin-bottom:1rem;line-height:1.5;font-weight:600;}
.flash-ok{background:var(--success-bg);border:1px solid #7EC8A0;color:#085041;}
.flash-err{background:var(--danger-bg);border:1px solid #F09595;color:var(--danger);}

/* BUTTONS */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:none;border-radius:9px;font-family:'DM Sans',sans-serif;font-weight:600;cursor:pointer;text-decoration:none;transition:background .15s,opacity .15s;white-space:nowrap;}
.btn:active{opacity:.8;}
.btn-md{height:40px;padding:0 18px;font-size:13px;}
.btn-sm{height:32px;padding:0 14px;font-size:12px;border-radius:7px;}
.btn-dark{background:var(--amber-dark);color:var(--white);}
.btn-dark:hover{background:var(--text-dark);}
.btn-amber{background:var(--amber-dark);color:var(--white);}
.btn-amber:hover{background:var(--text-dark);}
.btn-ghost{background:transparent;color:var(--text-mid);border:1.5px solid var(--border);}
.btn-ghost:hover{border-color:var(--amber-dark);color:var(--amber-dark);}
.btn-red{background:var(--danger-bg);color:var(--danger);border:1px solid #F09595;}

/* PROFIL HEADER CARD */
.profil-hero{background:linear-gradient(135deg,var(--brown-dark),var(--brown-mid));border-radius:14px;padding:1.5rem 1.75rem;margin-bottom:1.25rem;display:flex;align-items:center;gap:1.25rem;position:relative;overflow:hidden;box-shadow:0 6px 18px rgba(75,58,47,.08);}
.profil-hero::before{content:'';position:absolute;top:-60px;right:-60px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.12);pointer-events:none;}
.profil-hero::after{content:'';position:absolute;bottom:-40px;right:80px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.07);pointer-events:none;}
.ph-av{width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.15);border:2.5px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;color:var(--white);flex-shrink:0;font-family:'Playfair Display',serif;}
.ph-info{flex:1;min-width:0;}
.ph-nama{font-family:'Playfair Display',serif;font-size:22px;font-weight:700;color:var(--white);line-height:1.2;}
.ph-sub{font-size:12px;color:var(--brown-faint);margin-top:4px;line-height:1.6;font-weight:500;}
.ph-tags{display:flex;gap:6px;margin-top:.625rem;flex-wrap:wrap;}
.ph-tag{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);color:var(--white);font-size:11px;padding:2px 10px;border-radius:20px;font-weight:600;}
.ph-stats{display:flex;gap:1.25rem;flex-shrink:0;}
.ph-stat{text-align:center;}
.ph-stat-v{font-size:18px;font-weight:700;color:var(--white);}
.ph-stat-l{font-size:10px;color:var(--brown-faint);margin-top:2px;font-weight:600;}

/* SECTION CARD */
.sec{background:var(--brown-faint);border:1px solid var(--border);border-radius:13px;overflow:hidden;margin-bottom:1rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
.sec-head{padding:.875rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px;background:var(--white);}
.sec-icon{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
.sec-title{font-size:14px;font-weight:700;color:var(--text-dark);}
.sec-sub{font-size:11px;color:var(--text-pale);margin-top:1px;font-weight:500;}
.sec-body{padding:1.25rem;}

/* FORM */
.fg{margin-bottom:1rem;}
.fg:last-child{margin-bottom:0;}
.fl{display:block;font-size:11px;font-weight:700;color:var(--text-mid);letter-spacing:.4px;text-transform:uppercase;margin-bottom:5px;}
.fi{width:100%;height:44px;background:var(--white);border:1.5px solid var(--border);border-radius:10px;padding:0 12px;font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--text-dark);outline:none;transition:border-color .2s,box-shadow .2s;}
.fi:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.12);}
.fi::placeholder{color:var(--text-pale);}
.fi-ta{width:100%;background:var(--white);border:1.5px solid var(--border);border-radius:10px;padding:10px 12px;font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--text-dark);outline:none;resize:vertical;min-height:80px;line-height:1.5;}
.fi-ta:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.12);}
.fi-ta::placeholder{color:var(--text-pale);}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;}
@media(max-width:500px){.form-row{grid-template-columns:1fr;}}
.form-hint{font-size:11px;color:var(--text-pale);margin-top:4px;font-weight:500;}
.form-opt{font-size:11px;color:var(--amber-dark);font-weight:600;margin-left:4px;}
.sec-footer{padding:.875rem 1.25rem;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:8px;background:var(--white);}

/* LEGALITAS BADGE */
.lgl-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600;}
.lgl-ok{background:var(--success-bg);color:var(--success);border:1px solid #7EC8A0;}
.lgl-empty{background:var(--cream);color:var(--text-pale);border:1px solid var(--border);}

/* TOGGLE PASSWORD */
.pw-wrap{position:relative;}
.pw-wrap .fi{padding-right:44px;}
.pw-eye{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:16px;color:var(--text-pale);padding:0;}
.pw-eye:hover{color:var(--text-dark);}

/* STRENGTH BAR */
.pw-strength{height:4px;border-radius:2px;background:var(--border);margin-top:6px;overflow:hidden;}
.pw-fill{height:100%;border-radius:2px;transition:width .3s,background .3s;}

/* INFO ITEM */
.info-item{display:flex;align-items:flex-start;gap:10px;padding:.625rem 0;border-bottom:1px solid var(--border);font-size:13px;}
.info-item:last-child{border-bottom:none;}
.info-label{color:var(--text-pale);width:130px;flex-shrink:0;font-weight:600;}
.info-val{color:var(--text-dark);font-weight:600;flex:1;}
.info-empty{color:var(--border);font-style:italic;}

@media(max-width:768px){
  .ph-stats{display:none;}
  .profil-hero{padding:1.25rem;}
  .ph-av{width:56px;height:56px;font-size:20px;}
  .ph-nama{font-size:18px;}
}
</style>
</head>
<body>
<div class="ov" id="ov" onclick="sbClose()"></div>
<div class="app">

  <!-- SIDEBAR -->
  <aside class="sb" id="sb">
    <button type="button" class="sb-x" onclick="sbClose()">&#x2715;</button>
    <div class="sb-logo">
      <div class="sb-li">&#x1F36A;</div>
      <div><div class="sb-ln">SiKue</div><div class="sb-ls">Manajemen UMKM</div></div>
    </div>
    <a class="sb-user" href="profil.php" title="Lihat & edit profil">
      <div class="sb-av"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;">
        <div class="sb-un"><?= val($nama_merek) ?></div>
        <div class="sb-ub">&#x270F; Edit Profil</div>
      </div>
    </a>
    <nav class="sb-nav">
      <div class="nl">Menu Utama</div>
      <a class="ni" href="dashboard.php"><span class="ni-ic">&#x1F3E0;</span>Beranda</a>
      <a class="ni" href="produk.php"><span class="ni-ic">&#x1F36A;</span>Data Produk</a>
      <a class="ni" href="transaksi.php"><span class="ni-ic">&#x1F6D2;</span>Transaksi</a>
      <a class="ni" href="pelanggan.php"><span class="ni-ic">&#x1F465;</span>Buku Pelanggan</a>
      <a class="ni" href="stok.php"><span class="ni-ic">&#x1F4E6;</span>Stok</a>
      <div class="nl">Analisis</div>
      <a class="ni" href="laporan.php"><span class="ni-ic">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sb-ft">
      <form action="api/logout.php" method="post">
        <button type="submit" class="lo-btn"><span class="ni-ic">&#x1F6AA;</span>Keluar</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="tb-l">
        <button type="button" class="hbg" onclick="sbOpen()">&#9776;</button>
        <div>
          <div class="pt">Profil Usaha</div>
          <div class="ps">Kelola informasi merek &amp; legalitas</div>
        </div>
      </div>
      <div class="tb-av"><?= htmlspecialchars($inisial) ?></div>
    </header>

    <div class="ct">
      <?php if($pesan): ?>
      <div class="flash flash-<?= $tipe_pesan ?>"><?= $tipe_pesan==='ok'?'&#x2713;':'&#x26A0;' ?> <?= htmlspecialchars($pesan) ?></div>
      <?php endif; ?>

      <!-- HERO PROFIL -->
      <div class="profil-hero">
        <div class="ph-av"><?= htmlspecialchars($inisial) ?></div>
        <div class="ph-info">
          <div class="ph-nama"><?= val($nama_merek) ?></div>
          <div class="ph-sub">
            <?= $profil['kota'] ? val($profil['kota']) : 'Kota belum diisi' ?>
            <?php if($profil['email']): ?> &bull; <?= val($profil['email']) ?><?php endif; ?>
            <?php if($profil['no_telepon']): ?> &bull; <?= val($profil['no_telepon']) ?><?php endif; ?>
          </div>
          <div class="ph-tags">
            <?php if($profil['no_pirt']): ?><span class="ph-tag">&#x1F4DC; PIRT</span><?php endif; ?>
            <?php if($profil['label_halal']): ?><span class="ph-tag">&#x2611; Halal</span><?php endif; ?>
            <?php if($profil['no_bpom']): ?><span class="ph-tag">&#x1F3DB; BPOM</span><?php endif; ?>
            <?php if($profil['izin_produksi']): ?><span class="ph-tag">&#x1F4CB; Izin Produksi</span><?php endif; ?>
          </div>
        </div>
        <div class="ph-stats">
          <div class="ph-stat">
            <div class="ph-stat-v"><?= $jml_produk ?></div>
            <div class="ph-stat-l">Produk Aktif</div>
          </div>
          <div class="ph-stat">
            <div class="ph-stat-v"><?= $jml_trx ?></div>
            <div class="ph-stat-l">Total Transaksi</div>
          </div>
          <div class="ph-stat">
            <div class="ph-stat-v" style="font-size:14px;"><?= rp($total_omzet) ?></div>
            <div class="ph-stat-l">Total Omzet</div>
          </div>
        </div>
      </div>

      <!-- ── INFORMASI DASAR ── -->
      <div class="sec">
        <div class="sec-head">
          <div class="sec-icon" style="background:#FAEEDA;">&#x1F3EA;</div>
          <div>
            <div class="sec-title">Informasi Dasar</div>
            <div class="sec-sub">Nama merek, kontak, dan lokasi usaha</div>
          </div>
        </div>
        <form method="POST">
          <input type="hidden" name="aksi" value="update_dasar"/>
          <div class="sec-body">
            <div class="fg">
              <label class="fl">Nama Merek / Label Produk</label>
              <input class="fi" type="text" name="nama_merek" value="<?= val($nama_merek) ?>" required placeholder="contoh: Dapur Nenek, Aneka Kue Bu Sari"/>
              <div class="form-hint">Nama ini yang muncul di semua halaman dan nota.</div>
            </div>
            <div class="form-row">
              <div class="fg">
                <label class="fl">Email</label>
                <input class="fi" type="email" name="email" value="<?= val($profil['email']) ?>" placeholder="email@contoh.com"/>
              </div>
              <div class="fg">
                <label class="fl">Nomor Telepon</label>
                <input class="fi" type="tel" name="no_telepon" value="<?= val($profil['no_telepon']) ?>" placeholder="08xx-xxxx-xxxx"/>
              </div>
            </div>
            <div class="form-row">
              <div class="fg">
                <label class="fl">WhatsApp <span class="form-opt">(opsional)</span></label>
                <input class="fi" type="tel" name="whatsapp" value="<?= val($profil['whatsapp']) ?>" placeholder="08xx-xxxx-xxxx"/>
              </div>
              <div class="fg">
                <label class="fl">Kota / Kabupaten <span class="form-opt">(opsional)</span></label>
                <input class="fi" type="text" name="kota" value="<?= val($profil['kota']) ?>" placeholder="contoh: Makassar"/>
              </div>
            </div>
            <div class="fg">
              <label class="fl">Alamat Lengkap <span class="form-opt">(opsional)</span></label>
              <textarea class="fi-ta" name="alamat" placeholder="Jalan, RT/RW, Kelurahan, Kecamatan..."><?= val($profil['alamat']) ?></textarea>
            </div>
            <div class="fg">
              <label class="fl">Deskripsi Usaha <span class="form-opt">(opsional)</span></label>
              <textarea class="fi-ta" name="deskripsi_usaha" placeholder="Ceritakan sedikit tentang usaha kue kering Anda..."><?= val($profil['deskripsi_usaha']) ?></textarea>
            </div>
          </div>
          <div class="sec-footer">
            <button type="submit" class="btn btn-dark btn-md">&#x1F4BE; Simpan Perubahan</button>
          </div>
        </form>
      </div>

      <!-- ── LEGALITAS & SERTIFIKASI ── -->
      <div class="sec">
        <div class="sec-head">
          <div class="sec-icon" style="background:#E1F5EE;">&#x1F4DC;</div>
          <div>
            <div class="sec-title">Legalitas &amp; Sertifikasi <span style="font-size:11px;color:var(--tp);font-weight:400;">(semua opsional)</span></div>
            <div class="sec-sub">Label Halal MUI, PIRT, BPOM, dan izin produksi</div>
          </div>
        </div>

        <!-- Preview badge legalitas -->
        <?php
        $ada_legalitas = $profil['label_halal']||$profil['no_pirt']||$profil['no_bpom']||$profil['izin_produksi'];
        if($ada_legalitas):
        ?>
        <div style="padding:.875rem 1.25rem;border-bottom:.5px solid var(--bo);display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
          <span style="font-size:12px;color:var(--tp);">Status saat ini:</span>
          <?php if($profil['label_halal']): ?><span class="lgl-badge lgl-ok">&#x2611; Halal — <?= val($profil['label_halal']) ?></span><?php endif; ?>
          <?php if($profil['no_pirt']): ?><span class="lgl-badge lgl-ok">&#x1F4DC; PIRT <?= val($profil['no_pirt']) ?></span><?php endif; ?>
          <?php if($profil['no_bpom']): ?><span class="lgl-badge lgl-ok">&#x1F3DB; BPOM <?= val($profil['no_bpom']) ?></span><?php endif; ?>
          <?php if($profil['izin_produksi']): ?><span class="lgl-badge lgl-ok">&#x1F4CB; <?= val($profil['izin_produksi']) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>

        <form method="POST">
          <input type="hidden" name="aksi" value="update_legalitas"/>
          <div class="sec-body">

            <!-- HALAL -->
            <div style="background:var(--sb);border-radius:10px;padding:.875rem 1rem;margin-bottom:1rem;">
              <div style="font-size:12px;font-weight:500;color:var(--sg);margin-bottom:.625rem;">&#x2611; Label Halal MUI</div>
              <div class="form-row">
                <div class="fg" style="margin-bottom:0;">
                  <label class="fl">Nama Label / Lembaga</label>
                  <input class="fi" type="text" name="label_halal" value="<?= val($profil['label_halal']) ?>" placeholder="contoh: MUI, LPPOM"/>
                </div>
                <div class="fg" style="margin-bottom:0;">
                  <label class="fl">No. Sertifikat Halal</label>
                  <input class="fi" type="text" name="no_sertifikat_halal" value="<?= val($profil['no_sertifikat_halal']) ?>" placeholder="contoh: ID12345678901234"/>
                </div>
              </div>
            </div>

            <!-- PIRT -->
            <div style="background:#F0F8FF;border-radius:10px;padding:.875rem 1rem;margin-bottom:1rem;">
              <div style="font-size:12px;font-weight:500;color:#0C447C;margin-bottom:.625rem;">&#x1F4DC; Izin P-IRT (Pangan Industri Rumah Tangga)</div>
              <div class="form-row">
                <div class="fg" style="margin-bottom:0;">
                  <label class="fl">Nomor P-IRT</label>
                  <input class="fi" type="text" name="no_pirt" value="<?= val($profil['no_pirt']) ?>" placeholder="contoh: 2153371010234-22"/>
                </div>
                <div class="fg" style="margin-bottom:0;">
                  <label class="fl">Jenis Izin Produksi Lain</label>
                  <input class="fi" type="text" name="izin_produksi" value="<?= val($profil['izin_produksi']) ?>" placeholder="contoh: NIB, SIUP, dll"/>
                </div>
              </div>
            </div>

            <!-- BPOM -->
            <div style="background:#FFF8E6;border-radius:10px;padding:.875rem 1rem;">
              <div style="font-size:12px;font-weight:500;color:var(--wg);margin-bottom:.625rem;">&#x1F3DB; Izin BPOM</div>
              <div class="fg" style="margin-bottom:0;">
                <label class="fl">Nomor Registrasi BPOM</label>
                <input class="fi" type="text" name="no_bpom" value="<?= val($profil['no_bpom']) ?>" placeholder="contoh: MD 123456789012"/>
              </div>
            </div>

          </div>
          <div class="sec-footer">
            <button type="submit" class="btn btn-dark btn-md">&#x1F4BE; Simpan Legalitas</button>
          </div>
        </form>
      </div>

      <!-- ── MEDIA SOSIAL ── -->
      <div class="sec">
        <div class="sec-head">
          <div class="sec-icon" style="background:#EEEDFE;">&#x1F4F1;</div>
          <div>
            <div class="sec-title">Media Sosial &amp; Website <span style="font-size:11px;color:var(--tp);font-weight:400;">(opsional)</span></div>
            <div class="sec-sub">Informasi kontak online usaha Anda</div>
          </div>
        </div>
        <form method="POST">
          <input type="hidden" name="aksi" value="update_sosmed"/>
          <div class="sec-body">
            <div class="form-row">
              <div class="fg">
                <label class="fl">&#x1F4F7; Instagram</label>
                <input class="fi" type="text" name="instagram" value="<?= val($profil['instagram']) ?>" placeholder="@namausaha"/>
              </div>
              <div class="fg">
                <label class="fl">&#x1F4D8; Facebook</label>
                <input class="fi" type="text" name="facebook" value="<?= val($profil['facebook']) ?>" placeholder="nama halaman facebook"/>
              </div>
            </div>
            <div class="fg">
              <label class="fl">&#x1F310; Website</label>
              <input class="fi" type="url" name="website" value="<?= val($profil['website']) ?>" placeholder="https://"/>
            </div>
          </div>
          <div class="sec-footer">
            <button type="submit" class="btn btn-dark btn-md">&#x1F4BE; Simpan</button>
          </div>
        </form>
      </div>

      <!-- ── GANTI PASSWORD ── -->
      <div class="sec">
        <div class="sec-head">
          <div class="sec-icon" style="background:#FCEBEB;">&#x1F512;</div>
          <div>
            <div class="sec-title">Keamanan Akun</div>
            <div class="sec-sub">Ganti password untuk menjaga keamanan akun</div>
          </div>
        </div>
        <form method="POST" id="fPw">
          <input type="hidden" name="aksi" value="ganti_password"/>
          <div class="sec-body">
            <div class="fg">
              <label class="fl">Password Saat Ini</label>
              <div class="pw-wrap">
                <input class="fi" type="password" name="password_lama" id="pwLama" placeholder="Masukkan password saat ini"/>
                <button type="button" class="pw-eye" onclick="togglePw('pwLama',this)">&#x1F441;</button>
              </div>
            </div>
            <div class="fg">
              <label class="fl">Password Baru</label>
              <div class="pw-wrap">
                <input class="fi" type="password" name="password_baru" id="pwBaru" placeholder="Min. 8 karakter, huruf besar+kecil+angka+simbol" oninput="cekKekuatan(this.value)"/>
                <button type="button" class="pw-eye" onclick="togglePw('pwBaru',this)">&#x1F441;</button>
              </div>
              <div class="pw-strength"><div class="pw-fill" id="pwFill" style="width:0;"></div></div>
              <div style="font-size:11px;margin-top:3px;" id="pwLabel"></div>
              <div id="pwReq"></div>
            </div>
            <div class="fg">
              <label class="fl">Konfirmasi Password Baru</label>
              <div class="pw-wrap">
                <input class="fi" type="password" name="password_ulang" id="pwUlang" placeholder="Ulangi password baru" oninput="cekMatch()"/>
                <button type="button" class="pw-eye" onclick="togglePw('pwUlang',this)">&#x1F441;</button>
              </div>
              <div style="font-size:11px;margin-top:3px;" id="matchLabel"></div>
            </div>
            <div style="background:var(--cr);border-radius:9px;padding:10px 12px;font-size:12px;color:var(--tu);line-height:1.7;">
              &#x26A0; Password harus memenuhi <strong>semua</strong> syarat berikut: minimal 8 karakter, mengandung huruf kapital, huruf kecil, angka, dan karakter khusus (!@#$%^&* dll).
            </div>
          </div>
          <div class="sec-footer">
            <button type="submit" class="btn btn-dark btn-md" id="btnGantiPw" disabled>&#x1F512; Ganti Password</button>
          </div>
        </form>
      </div>

      <!-- ── INFO AKUN ── -->
      <div class="sec" style="margin-bottom:2rem;">
        <div class="sec-head">
          <div class="sec-icon" style="background:var(--cr);">&#x2139;</div>
          <div>
            <div class="sec-title">Informasi Akun</div>
            <div class="sec-sub">Data tidak bisa diubah langsung</div>
          </div>
        </div>
        <div style="padding:.5rem 1.25rem;">
          <div class="info-item">
            <span class="info-label">Terdaftar sejak</span>
            <span class="info-val"><?= date('d F Y', strtotime($profil['created_at'])) ?></span>
          </div>
          <div class="info-item">
            <span class="info-label">Status akun</span>
            <span class="info-val"><?= $profil['is_verified'] ? '&#x2705; Terverifikasi' : '&#x26A0; Belum verifikasi' ?></span>
          </div>
          <div class="info-item">
            <span class="info-label">Total produk</span>
            <span class="info-val"><?= $jml_produk ?> produk aktif</span>
          </div>
          <div class="info-item">
            <span class="info-label">Total transaksi</span>
            <span class="info-val"><?= number_format($jml_trx) ?> transaksi &bull; <?= rp($total_omzet) ?> omzet</span>
          </div>
          <?php if($total_hutang > 0): ?>
          <div class="info-item">
            <span class="info-label">Hutang aktif</span>
            <span class="info-val" style="color:var(--dg);"><?= rp($total_hutang) ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
function sbOpen()  { document.getElementById('sb').classList.add('open'); document.getElementById('ov').classList.add('on'); document.body.style.overflow='hidden'; }
function sbClose() { document.getElementById('sb').classList.remove('open'); document.getElementById('ov').classList.remove('on'); document.body.style.overflow=''; }

function togglePw(id, btn) {
  var el = document.getElementById(id);
  el.type = el.type === 'password' ? 'text' : 'password';
  btn.textContent = el.type === 'password' ? '\uD83D\uDC41' : '\uD83D\uDE48';
}

function cekKekuatan(v) {
  var fill = document.getElementById('pwFill');
  var lbl  = document.getElementById('pwLabel');
  var req  = document.getElementById('pwReq');

  if (v.length === 0) {
    fill.style.width = '0'; lbl.textContent = '';
    if (req) req.innerHTML = buatSyarat(v);
    return;
  }

  // Cek setiap syarat
  var cekPanjang  = v.length >= 8;
  var cekKapital  = /[A-Z]/.test(v);
  var cekKecil    = /[a-z]/.test(v);
  var cekAngka    = /[0-9]/.test(v);
  var cekSimbol   = /[^A-Za-z0-9]/.test(v);
  var cekExtra    = v.length >= 12;

  // Hitung skor
  var skor = 0;
  if (cekPanjang) skor += 20;
  if (cekKapital) skor += 20;
  if (cekKecil)   skor += 20;
  if (cekAngka)   skor += 20;
  if (cekSimbol)  skor += 20;
  if (cekExtra)   skor = Math.min(100, skor + 10); // bonus panjang > 12

  // Semua syarat wajib terpenuhi
  var semua = cekPanjang && cekKapital && cekKecil && cekAngka && cekSimbol;

  var warna, teks;
  if (!semua) {
    // Belum memenuhi syarat minimum
    warna = 'var(--dg)'; teks = 'Belum memenuhi syarat';
    skor  = Math.min(skor, 60); // cap di 60% selama belum lengkap
  } else if (skor <= 80) {
    warna = 'var(--wg)'; teks = 'Kuat';
  } else {
    warna = 'var(--sg)'; teks = 'Sangat Kuat';
  }

  fill.style.width      = skor + '%';
  fill.style.background = warna;
  lbl.textContent = teks;
  lbl.style.color = warna;

  if (req) req.innerHTML = buatSyarat(v);

  // Disable tombol submit jika syarat belum terpenuhi
  var btnPw = document.getElementById('btnGantiPw');
  if (btnPw) btnPw.disabled = !semua;
}

function buatSyarat(v) {
  var syarat = [
    { ok: v.length >= 8,            txt: 'Minimal 8 karakter' },
    { ok: /[A-Z]/.test(v),          txt: 'Minimal 1 huruf kapital (A-Z)' },
    { ok: /[a-z]/.test(v),          txt: 'Minimal 1 huruf kecil (a-z)' },
    { ok: /[0-9]/.test(v),          txt: 'Minimal 1 angka (0-9)' },
    { ok: /[^A-Za-z0-9]/.test(v),   txt: 'Minimal 1 karakter khusus (!@#$%^&*)' },
  ];
  var html = '<div style="display:flex;flex-direction:column;gap:3px;margin-top:6px;">';
  syarat.forEach(function(s) {
    var ic    = s.ok ? '&#x2713;' : '&#x25CF;';
    var warna = s.ok ? 'var(--sg)' : 'var(--dg)';
    html += '<div style="font-size:11px;color:'+warna+';display:flex;align-items:center;gap:5px;">';
    html += '<span>'+ic+'</span><span>'+s.txt+'</span></div>';
  });
  html += '</div>';
  return html;
}

function cekMatch() {
  var b = document.getElementById('pwBaru').value;
  var u = document.getElementById('pwUlang').value;
  var lbl = document.getElementById('matchLabel');
  if (!u) { lbl.textContent=''; return; }
  if (b===u) { lbl.textContent='✓ Password cocok'; lbl.style.color='var(--sg)'; }
  else        { lbl.textContent='✗ Password tidak cocok'; lbl.style.color='var(--dg)'; }
}
</script>
</body>
</html>