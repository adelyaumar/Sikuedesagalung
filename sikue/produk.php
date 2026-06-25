<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$nama_merek = getNamaMerek();
$pu_id      = getPelakuUsahaId();
$pesan      = '';
$tipe_pesan = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $db   = getDB();

    if ($aksi === 'tambah') {
        $nama      = trim($_POST['nama_produk']  ?? '');
        $deskripsi = trim($_POST['deskripsi']    ?? '');
        $satuan    = trim($_POST['satuan']        ?? 'Mika 1A');
        $harga     = (float)str_replace(['.', ','], ['', '.'], $_POST['harga_jual'] ?? 0);
        $stok_awal = (int)($_POST['stok_saat_ini'] ?? 0);
        $stok_min  = (int)($_POST['stok_minimum']  ?? 5);
        if (empty($nama)) {
            $pesan = 'Nama produk tidak boleh kosong.'; $tipe_pesan = 'err';
        } else {
            $stmt = $db->prepare('INSERT INTO produk (pelaku_usaha_id, nama_produk, deskripsi, satuan, harga_jual, stok_saat_ini, stok_minimum, is_aktif) VALUES (?,?,?,?,?,?,?,1)');
            $stmt->execute([$pu_id, $nama, $deskripsi ?: null, $satuan, $harga, $stok_awal, $stok_min]);
            if ($stok_awal > 0) {
                $pid = $db->lastInsertId();
                $db->prepare('INSERT INTO stok (produk_id, pelaku_usaha_id, jenis, jumlah, stok_sebelum, stok_sesudah, keterangan, tanggal) VALUES (?,?,\'masuk\',?,0,?,\'Stok awal produk\',CURDATE())')
                   ->execute([$pid, $pu_id, $stok_awal, $stok_awal]);
            }
            $pesan = 'Produk "' . htmlspecialchars($nama) . '" berhasil ditambahkan.'; $tipe_pesan = 'ok';
        }
    }

    if ($aksi === 'edit') {
        $pid       = (int)($_POST['produk_id']  ?? 0);
        $nama      = trim($_POST['nama_produk'] ?? '');
        $deskripsi = trim($_POST['deskripsi']   ?? '');
        $satuan    = trim($_POST['satuan']       ?? 'Mika 1A');
        $harga     = (float)str_replace(['.', ','], ['', '.'], $_POST['harga_jual'] ?? 0);
        $stok_min  = (int)($_POST['stok_minimum'] ?? 5);
        if (empty($nama) || $pid <= 0) {
            $pesan = 'Data tidak lengkap.'; $tipe_pesan = 'err';
        } else {
            $db->prepare('UPDATE produk SET nama_produk=?, deskripsi=?, satuan=?, harga_jual=?, stok_minimum=? WHERE id=? AND pelaku_usaha_id=?')
               ->execute([$nama, $deskripsi ?: null, $satuan, $harga, $stok_min, $pid, $pu_id]);
            $pesan = 'Produk berhasil diperbarui.'; $tipe_pesan = 'ok';
        }
    }

    if ($aksi === 'update_stok') {
        $pid        = (int)($_POST['produk_id']   ?? 0);
        $jenis      = in_array($_POST['jenis_stok'] ?? '', ['masuk','keluar','koreksi']) ? $_POST['jenis_stok'] : 'masuk';
        $jumlah     = (int)($_POST['jumlah_stok'] ?? 0);
        $keterangan = trim($_POST['keterangan']   ?? '');
        if ($pid <= 0 || $jumlah <= 0) {
            $pesan = 'Jumlah stok harus lebih dari 0.'; $tipe_pesan = 'err';
        } else {
            $s = $db->prepare('SELECT stok_saat_ini FROM produk WHERE id=? AND pelaku_usaha_id=?');
            $s->execute([$pid, $pu_id]);
            $stok_lama = (int)$s->fetchColumn();
            if ($jenis === 'masuk')        $stok_baru = $stok_lama + $jumlah;
            elseif ($jenis === 'keluar')   $stok_baru = max(0, $stok_lama - $jumlah);
            else                           $stok_baru = $jumlah;
            $db->prepare('UPDATE produk SET stok_saat_ini=? WHERE id=? AND pelaku_usaha_id=?')
               ->execute([$stok_baru, $pid, $pu_id]);
            $db->prepare('INSERT INTO stok (produk_id, pelaku_usaha_id, jenis, jumlah, stok_sebelum, stok_sesudah, keterangan, tanggal) VALUES (?,?,?,?,?,?,?,CURDATE())')
               ->execute([$pid, $pu_id, $jenis, $jumlah, $stok_lama, $stok_baru, $keterangan ?: null]);
            $pesan = 'Stok berhasil diperbarui: ' . $stok_lama . ' → ' . $stok_baru . ' ' . $jenis . '.'; $tipe_pesan = 'ok';
        }
    }

    if ($aksi === 'toggle_aktif') {
        $pid    = (int)($_POST['produk_id'] ?? 0);
        $status = (int)($_POST['status']    ?? 0);
        if ($pid > 0) {
            $db->prepare('UPDATE produk SET is_aktif=? WHERE id=? AND pelaku_usaha_id=?')->execute([$status, $pid, $pu_id]);
            $pesan = $status ? 'Produk diaktifkan kembali.' : 'Produk dinonaktifkan.'; $tipe_pesan = 'ok';
        }
    }

    if ($aksi === 'hapus') {
        $pid = (int)($_POST['produk_id'] ?? 0);
        if ($pid > 0) {
            $db->prepare('DELETE FROM produk WHERE id=? AND pelaku_usaha_id=?')->execute([$pid, $pu_id]);
            $pesan = 'Produk berhasil dihapus.'; $tipe_pesan = 'ok';
        }
    }
}

$db     = getDB();
$filter = $_GET['filter'] ?? 'semua';
$cari   = trim($_GET['cari'] ?? '');
$where  = 'WHERE pelaku_usaha_id = ?';
$param  = [$pu_id];
if ($filter === 'aktif')    { $where .= ' AND is_aktif = 1'; }
if ($filter === 'nonaktif') { $where .= ' AND is_aktif = 0'; }
if ($filter === 'menipis')  { $where .= ' AND is_aktif = 1 AND stok_saat_ini <= stok_minimum'; }
if ($cari !== '')           { $where .= ' AND nama_produk LIKE ?'; $param[] = '%'.$cari.'%'; }
$stmt = $db->prepare("SELECT * FROM produk $where ORDER BY is_aktif DESC, nama_produk ASC");
$stmt->execute($param);
$produk_list = $stmt->fetchAll();

$stmt = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1'); $stmt->execute([$pu_id]); $jml_aktif   = (int)$stmt->fetchColumn();
$stmt = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=?');                $stmt->execute([$pu_id]); $jml_total   = (int)$stmt->fetchColumn();
$stmt = $db->prepare('SELECT COUNT(*) FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 AND stok_saat_ini<=stok_minimum'); $stmt->execute([$pu_id]); $jml_menipis = (int)$stmt->fetchColumn();

$kata    = explode(' ', $nama_merek);
$inisial = strtoupper(count($kata) >= 2 ? substr($kata[0],0,1).substr($kata[1],0,1) : substr($kata[0],0,2));
function rp($n) { return 'Rp ' . number_format($n, 0, ',', '.'); }
$satuan_list = ['Mika 1A', 'Mika 2A', 'Mika 3A', 'Toples 500 gr'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>SiKue - Data Produk</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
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
      --success:#11664E;--success-bg:#E2F3EE;
      --danger:#8F1D1D;--danger-bg:#FCEBEB;
      --warning:#8A540B;--warning-bg:#FDF3E5;
    }
    html,body{height:100%;font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--text-dark);-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;}
    .app{display:flex;min-height:100vh;}
    .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:90;pointer-events:none;}
    .sidebar-overlay.show{display:block;pointer-events:auto;}
    .sidebar{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100;overflow:hidden;transition:transform .3s ease;box-shadow:2px 0 12px rgba(75,58,47,0.15);}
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
    .flash{border-radius:10px;padding:11px 16px;font-size:13px;margin-bottom:1.25rem;display:flex;align-items:center;gap:8px;line-height:1.5;font-weight:600;}
    .flash-ok{background:var(--success-bg);border:1px solid #7EC8A0;color:#085041;}
    .flash-err{background:var(--danger-bg);border:1px solid #F09595;color:var(--danger);}
    .summary-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;margin-bottom:1.25rem;}
    .sum-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1.1rem 1rem;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(75,58,47,0.02);transition:transform .15s,border-color .15s;}
    .sum-card:hover{border-color:var(--amber);transform:translateY(-2px);}
    .sum-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .sum-val{font-size:22px;font-weight:700;color:var(--text-dark);line-height:1.1;}
    .sum-label{font-size:11px;color:var(--text-muted);margin-top:2px;font-weight:600;}
    .toolbar{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:1rem;flex-wrap:wrap;}
    .toolbar-left{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;}
    .search-wrap{position:relative;}
    .search-icon{position:absolute;left:11px;top:50%;transform:translateY(-50%);font-size:13px;pointer-events:none;}
    .search-input{height:38px;background:var(--white);border:1.5px solid var(--border);border-radius:9px;padding:0 12px 0 34px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--text-dark);outline:none;width:200px;transition:border-color .2s;}
    .search-input:focus{border-color:var(--amber-dark);}
    .search-input::placeholder{color:var(--text-pale);}
    .filter-select{height:38px;background:var(--white);border:1.5px solid var(--border);border-radius:9px;padding:0 12px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:600;color:var(--text-dark);outline:none;cursor:pointer;}
    .btn{display:inline-flex;align-items:center;gap:7px;height:38px;padding:0 16px;border-radius:9px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:600;cursor:pointer;border:none;transition:background .15s,transform .1s;text-decoration:none;white-space:nowrap;}
    .btn:active{transform:scale(0.98);}
    .btn-primary{background:var(--amber-dark);color:var(--white);}
    .btn-primary:hover{background:var(--text-dark);}
    .btn-sm{height:32px;padding:0 12px;font-size:12px;border-radius:7px;}
    .btn-outline{background:transparent;color:var(--text-mid);border:1.5px solid var(--border);}
    .btn-outline:hover{border-color:var(--amber-dark);color:var(--amber-dark);}
    .btn-danger{background:var(--danger-bg);color:var(--danger);border:1px solid #F09595;}
    .btn-danger:hover{background:#F09595;color:var(--white);}
    .btn-amber{background:var(--amber-dark);color:var(--white);}
    .btn-amber:hover{background:var(--text-dark);}
    .table-wrap{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .table-scroll{overflow-x:auto;}
    table{width:100%;border-collapse:collapse;min-width:640px;}
    thead tr{background:var(--cream);border-bottom:1px solid var(--border);}
    th{padding:11px 14px;text-align:left;font-size:11px;font-weight:700;color:var(--text-muted);letter-spacing:.5px;text-transform:uppercase;white-space:nowrap;}
    td{padding:13px 14px;font-size:13px;color:var(--text-dark);border-bottom:1px solid var(--border);vertical-align:middle;font-weight:500;}
    tr:last-child td{border-bottom:none;}
    tr:hover td{background:rgba(243,233,220,0.5);}
    .produk-nama{font-weight:700;color:var(--text-dark);margin-bottom:2px;}
    .produk-desc{font-size:11px;color:var(--text-pale);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .badge{display:inline-flex;align-items:center;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;}
    .badge-aktif{background:var(--success-bg);color:var(--success);}
    .badge-nonaktif{background:#F1EFE8;color:#888780;}
    .badge-menipis{background:var(--warning-bg);color:var(--warning);}
    .badge-habis{background:var(--danger-bg);color:var(--danger);}
    .aksi-wrap{display:flex;gap:6px;align-items:center;flex-wrap:wrap;}
    .empty-table{padding:3rem 1rem;text-align:center;color:var(--text-pale);font-size:13px;line-height:1.8;font-weight:600;}
    .card-list{display:none;flex-direction:column;gap:.75rem;}
    .produk-card{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
    .pc-top{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:.75rem;}
    .pc-nama{font-size:14px;font-weight:700;color:var(--text-dark);}
    .pc-desc{font-size:12px;color:var(--text-pale);margin-top:2px;font-weight:500;}
    .pc-row{display:flex;justify-content:space-between;align-items:center;padding:.5rem 0;border-top:1px solid var(--border);}
    .pc-key{font-size:11px;color:var(--text-pale);font-weight:600;}
    .pc-val{font-size:13px;font-weight:700;color:var(--text-dark);}
    .pc-aksi{display:flex;gap:6px;margin-top:.75rem;flex-wrap:wrap;}
    .modal-bg{display:none;position:fixed;inset:0;background:rgba(75,58,47,.55);z-index:200;align-items:center;justify-content:center;padding:1rem;pointer-events:none;}
    .modal-bg.show{display:flex;pointer-events:auto;}
    .modal{background:var(--white);border-radius:16px;width:100%;max-width:500px;max-height:92vh;overflow-y:auto;}
    .modal-header{padding:1.25rem 1.5rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:var(--white);z-index:1;}
    .modal-title{font-family:'Playfair Display',serif;font-size:17px;font-weight:700;color:var(--text-dark);}
    .modal-close{width:32px;height:32px;border-radius:50%;background:var(--cream);border:none;font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);}
    .modal-close:hover{background:var(--border);}
    .modal-body{padding:1.25rem 1.5rem;}
    .modal-footer{padding:1rem 1.5rem;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:8px;}
    .form-group{margin-bottom:1rem;}
    .form-label{display:block;font-size:11px;font-weight:700;color:var(--text-mid);letter-spacing:.5px;text-transform:uppercase;margin-bottom:6px;}
    .form-input,.form-select,.form-textarea{width:100%;background:var(--white);border:1.5px solid var(--border);border-radius:10px;font-size:14px;font-family:'DM Sans',sans-serif;font-weight:500;color:var(--text-dark);outline:none;transition:border-color .2s,box-shadow .2s;}
    .form-input,.form-select{height:46px;padding:0 12px;}
    .form-textarea{padding:10px 12px;resize:vertical;min-height:70px;}
    .form-input:focus,.form-select:focus,.form-textarea:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.12);}
    .form-input::placeholder,.form-textarea::placeholder{color:var(--text-pale);}
    .form-input:disabled{background:var(--cream);color:var(--text-pale);cursor:not-allowed;}
    .form-row{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;}
    .form-hint{font-size:11px;color:var(--text-pale);margin-top:4px;font-weight:600;}
    .tab-nav{display:flex;gap:4px;background:var(--cream);border-radius:9px;padding:4px;margin-bottom:1.25rem;border:1px solid var(--border);}
    .tab-btn{flex:1;height:36px;border:none;border-radius:7px;font-size:13px;font-family:'DM Sans',sans-serif;font-weight:600;cursor:pointer;transition:background .15s,color .15s;background:transparent;color:var(--text-pale);}
    .tab-btn.active{background:var(--white);color:var(--text-dark);box-shadow:0 1px 3px rgba(0,0,0,.08);}
    .radio-group{display:flex;gap:8px;flex-wrap:wrap;}
    .radio-label{flex:1;min-width:120px;display:flex;align-items:center;gap:8px;padding:10px 14px;border:1.5px solid var(--border);border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;color:var(--text-mid);transition:border-color .15s,background .15s;}
    .radio-label.masuk{border-color:var(--success);background:var(--success-bg);color:#085041;}
    .radio-label.keluar{border-color:var(--danger);background:var(--danger-bg);color:var(--danger);}
    .radio-label.koreksi{border-color:var(--amber-dark);background:var(--amber-light);color:var(--amber-dark);}
    .stok-info-bar{background:var(--amber-light);border-radius:9px;padding:10px 14px;font-size:13px;color:var(--amber-dark);line-height:1.7;margin-bottom:1rem;font-weight:600;}
    .confirm-body{text-align:center;padding:2rem 1.5rem;}
    .confirm-icon{font-size:36px;margin-bottom:.75rem;}
    .confirm-title{font-family:'Playfair Display',serif;font-size:18px;font-weight:700;color:var(--text-dark);margin-bottom:6px;}
    .confirm-msg{font-size:13px;color:var(--text-muted);line-height:1.6;font-weight:500;}
    .fade-in{animation:fadeIn .25s ease;}
    @keyframes fadeIn{from{opacity:0;transform:scale(.97);}to{opacity:1;transform:scale(1);}}
    @media(max-width:768px){
      .sidebar{transform:translateX(-100%);}
      .sidebar.open{transform:translateX(0);}
      .sidebar-close{display:flex;pointer-events:auto;}
      .main{margin-left:0;}
      .hamburger{display:flex;}
      .content{padding:1rem;}
      .topbar{padding:0 1rem;}
      .summary-row{grid-template-columns:1fr 1fr;}
      .toolbar{flex-direction:column;align-items:stretch;}
      .toolbar-left{width:100%;}
      .search-input{width:100%;}
      .search-wrap{flex:1;}
      .table-wrap{display:none;}
      .card-list{display:flex;}
      .btn-desktop{display:none!important;}
      .btn-mobile{display:flex!important;}
    }
    @media(max-width:480px){
      .summary-row{grid-template-columns:1fr;}
      .form-row{grid-template-columns:1fr;}
    }
  </style>
</head>
<body>

<!-- MODAL TAMBAH/EDIT -->
<div class="modal-bg" id="modalProduk">
  <div class="modal fade-in">
    <div class="modal-header">
      <div class="modal-title" id="modalJudul">Tambah Produk Baru</div>
      <button class="modal-close" type="button" onclick="tutupModal('modalProduk')">✕</button>
    </div>
    <form method="POST" id="formProduk">
      <input type="hidden" name="aksi"      id="formAksi"     value="tambah"/>
      <input type="hidden" name="produk_id" id="formProdukId" value=""/>
      <div class="modal-body">

        <!-- Tab (hanya muncul saat edit) -->
        <div class="tab-nav" id="tabNav" style="display:none;">
          <button class="tab-btn active" type="button" id="tabInfo" onclick="gantiTab('info')">Info Produk</button>
          <button class="tab-btn"        type="button" id="tabStok" onclick="gantiTab('stok')">Update Stok</button>
        </div>

        <!-- PANEL INFO -->
        <div id="panelInfo">
          <div class="form-group">
            <label class="form-label">Nama Produk *</label>
            <input class="form-input" type="text" name="nama_produk" id="formNama" placeholder="contoh: Nastar Keju, Kastengel" required/>
          </div>
          <div class="form-group">
            <label class="form-label">Deskripsi</label>
            <textarea class="form-textarea" name="deskripsi" id="formDeskripsi" placeholder="Keterangan singkat tentang produk..."></textarea>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Satuan</label>
              <select class="form-select" name="satuan" id="formSatuan">
                <?php foreach ($satuan_list as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Harga Jual (Rp)</label>
              <input class="form-input" type="text" name="harga_jual" id="formHarga" placeholder="contoh: 40000" inputmode="numeric"/>
            </div>
          </div>
          <!-- Stok awal (hanya tambah) -->
          <div class="form-row" id="rowStokAwal">
            <div class="form-group">
              <label class="form-label">Stok Awal</label>
              <input class="form-input" type="number" name="stok_saat_ini" id="formStokAwal" placeholder="0" min="0"/>
              <div class="form-hint">Diisi saat tambah produk baru</div>
            </div>
            <div class="form-group">
              <label class="form-label">Stok Minimum</label>
              <input class="form-input" type="number" name="stok_minimum" id="formStokMin" placeholder="5" min="0" value="5"/>
              <div class="form-hint">Peringatan jika stok kurang dari ini</div>
            </div>
          </div>
          <!-- Stok info (hanya edit) -->
          <div class="form-row" id="rowStokEdit" style="display:none;">
            <div class="form-group">
              <label class="form-label">Stok Minimum</label>
              <input class="form-input" type="number" name="stok_minimum" id="formStokMinEdit" placeholder="5" min="0"/>
              <div class="form-hint">Peringatan jika stok kurang dari ini</div>
            </div>
            <div class="form-group">
              <label class="form-label">Stok Saat Ini</label>
              <input class="form-input" type="text" id="formStokSaatIni" disabled/>
              <div class="form-hint">Ubah stok lewat tab Update Stok</div>
            </div>
          </div>
        </div>

        <!-- PANEL UPDATE STOK -->
        <div id="panelStok" style="display:none;">
          <div class="stok-info-bar">
            Produk: <strong id="infoNama">-</strong><br>
            Stok saat ini: <strong id="infoStok">-</strong>
          </div>
          <div class="form-group">
            <label class="form-label">Jenis Perubahan</label>
            <div class="radio-group">
              <label class="radio-label masuk" id="lblMasuk">
                <input type="radio" name="jenis_stok" value="masuk" checked onchange="perbaruiJenis()"/> Stok Masuk
              </label>
              <label class="radio-label" id="lblKeluar">
                <input type="radio" name="jenis_stok" value="keluar" onchange="perbaruiJenis()"/> Stok Keluar
              </label>
              <label class="radio-label" id="lblKoreksi">
                <input type="radio" name="jenis_stok" value="koreksi" onchange="perbaruiJenis()"/> Koreksi Stok
              </label>
            </div>
            <div class="form-hint" id="hintJenis">Tambahkan jumlah ke stok yang ada</div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label" id="labelJumlah">Jumlah Masuk</label>
              <input class="form-input" type="number" name="jumlah_stok" id="formJumlah" placeholder="0" min="1" oninput="hitungPreview()"/>
            </div>
            <div class="form-group">
              <label class="form-label">Stok Setelah</label>
              <input class="form-input" type="text" id="formStokSetelah" disabled/>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Keterangan</label>
            <input class="form-input" type="text" name="keterangan" id="formKet" placeholder="contoh: produksi batch ke-2, retur..."/>
          </div>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="tutupModal('modalProduk')">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpan">Simpan Produk</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL HAPUS -->
<div class="modal-bg" id="modalHapus">
  <div class="modal fade-in" style="max-width:360px;">
    <div class="confirm-body">
      <div class="confirm-icon">🗑️</div>
      <div class="confirm-title">Hapus Produk?</div>
      <div class="confirm-msg" id="msgHapus">Produk ini akan dihapus permanen.</div>
    </div>
    <form method="POST">
      <input type="hidden" name="aksi"      value="hapus"/>
      <input type="hidden" name="produk_id" id="hapusId"/>
      <div class="modal-footer" style="justify-content:center;gap:10px;">
        <button type="button" class="btn btn-outline" onclick="tutupModal('modalHapus')">Batal</button>
        <button type="submit" class="btn btn-danger">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupSidebar()"></div>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <button class="sidebar-close" onclick="tutupSidebar()">✕</button>
    <div class="sidebar-logo">
      <div class="logo-icon">🍪</div>
      <div><div class="logo-name">SiKue</div><div class="logo-sub">Manajemen UMKM</div></div>
    </div>
    <a href="profil.php" class="sidebar-user" style="text-decoration:none;cursor:pointer;" title="Edit Profil">
      <div class="user-avatar"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;"><div class="user-name"><?= htmlspecialchars($nama_merek) ?></div><div class="user-badge">✏️ Edit Profil</div></div>
    </a>
        <nav class="sidebar-nav">
      <div class="nav-label">Menu Utama</div>
      <a class="nav-item" href="dashboard.php"><span class="nav-icon">&#x1F3E0;</span>Beranda</a>
      <a class="nav-item active" href="produk.php"><span class="nav-icon">&#x1F36A;</span>Data Produk</a>
      <a class="nav-item" href="transaksi.php"><span class="nav-icon">&#x1F6D2;</span>Transaksi</a>
      <a class="nav-item" href="pelanggan.php"><span class="nav-icon">&#x1F465;</span>Buku Pelanggan</a>
      <a class="nav-item" href="stok.php"><span class="nav-icon">&#x1F4E6;</span>Stok</a>
      <div class="nav-label">Analisis</div>
      <a class="nav-item" href="laporan.php"><span class="nav-icon">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sidebar-footer">
      <form action="api/logout.php" method="post">
        <button class="logout-btn" type="submit"><span class="nav-icon">🚪</span>Keluar</button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="hamburger" onclick="bukaSidebar()">☰</button>
        <div><div class="page-title">Data Produk</div><div class="page-sub"><?= $jml_total ?> produk terdaftar</div></div>
      </div>
      <div class="topbar-right">
        <button class="btn btn-primary btn-desktop" type="button" onclick="bukaModalTambah()">+ Tambah Produk</button>
        <div class="topbar-avatar"><?= htmlspecialchars($inisial) ?></div>
      </div>
    </header>

    <div class="content">
      <?php if ($pesan): ?>
      <div class="flash flash-<?= $tipe_pesan ?>"><?= $tipe_pesan==='ok'?'✓':'⚠' ?> <?= htmlspecialchars($pesan) ?></div>
      <?php endif; ?>

      <div class="summary-row">
        <div class="sum-card">
          <div class="sum-icon" style="background:#FAEEDA;">🍪</div>
          <div><div class="sum-val"><?= $jml_aktif ?></div><div class="sum-label">Produk aktif</div></div>
        </div>
        <div class="sum-card">
          <div class="sum-icon" style="background:<?= $jml_menipis>0?'var(--warning-bg)':'var(--success-bg)' ?>;"><?= $jml_menipis>0?'⚠️':'✅' ?></div>
          <div><div class="sum-val" style="color:<?= $jml_menipis>0?'var(--warning)':'var(--success)' ?>"><?= $jml_menipis ?></div><div class="sum-label">Stok menipis</div></div>
        </div>
        <div class="sum-card">
          <div class="sum-icon" style="background:#F1EFE8;">📦</div>
          <div><div class="sum-val"><?= $jml_total-$jml_aktif ?></div><div class="sum-label">Nonaktif</div></div>
        </div>
      </div>

      <form method="GET" id="filterForm">
        <div class="toolbar">
          <div class="toolbar-left">
            <div class="search-wrap">
              <span class="search-icon">🔍</span>
              <input class="search-input" type="text" name="cari" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari nama produk..." oninput="autoSubmit()"/>
            </div>
            <select class="filter-select" name="filter" onchange="this.form.submit()">
              <option value="semua"    <?= $filter==='semua'   ?'selected':''?>>Semua</option>
              <option value="aktif"    <?= $filter==='aktif'   ?'selected':''?>>Aktif</option>
              <option value="nonaktif" <?= $filter==='nonaktif'?'selected':''?>>Nonaktif</option>
              <option value="menipis"  <?= $filter==='menipis' ?'selected':''?>>Stok Menipis</option>
            </select>
          </div>
          <button class="btn btn-amber btn-mobile" type="button" onclick="bukaModalTambah()" style="display:none;">+ Tambah Produk</button>
        </div>
      </form>

      <!-- TABEL DESKTOP -->
      <div class="table-wrap">
        <div class="table-scroll">
          <table>
            <thead><tr><th>Produk</th><th>Satuan</th><th>Harga Jual</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php if (empty($produk_list)): ?>
              <tr><td colspan="6" class="empty-table">
                <?= $cari ? 'Tidak ada produk cocok dengan "'.htmlspecialchars($cari).'".' : 'Belum ada produk.' ?>
                <?php if (!$cari): ?> <a href="#" onclick="bukaModalTambah();return false;" style="color:var(--amber);font-weight:500;">Tambah sekarang</a><?php endif; ?>
              </td></tr>
              <?php else: foreach ($produk_list as $p):
                $stok=$p['stok_saat_ini'];$min=$p['stok_minimum'];
                if(!$p['is_aktif'])   $b=['nonaktif','Nonaktif'];
                elseif($stok==0)      $b=['habis','Habis'];
                elseif($stok<=$min)   $b=['menipis','Menipis'];
                else                  $b=['aktif','Aktif'];
              ?>
              <tr>
                <td><div class="produk-nama"><?= htmlspecialchars($p['nama_produk']) ?></div><div class="produk-desc"><?= htmlspecialchars($p['deskripsi']??'-') ?></div></td>
                <td><?= htmlspecialchars($p['satuan']) ?></td>
                <td><?= rp($p['harga_jual']) ?></td>
                <td><span style="font-weight:500;"><?= $stok ?></span><span style="color:var(--text-pale);font-size:11px;"> / min.<?= $min ?></span></td>
                <td><span class="badge badge-<?= $b[0] ?>"><?= $b[1] ?></span></td>
                <td>
                  <div class="aksi-wrap">
                    <button class="btn btn-sm btn-outline" type="button" onclick="bukaModalEdit(<?= htmlspecialchars(json_encode($p)) ?>)">✏️ Edit</button>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="aksi" value="toggle_aktif"/>
                      <input type="hidden" name="produk_id" value="<?= $p['id'] ?>"/>
                      <input type="hidden" name="status" value="<?= $p['is_aktif']?0:1 ?>"/>
                      <button class="btn btn-sm btn-outline" type="submit"><?= $p['is_aktif']?'Nonaktif':'Aktifkan' ?></button>
                    </form>
                    <button class="btn btn-sm btn-danger" type="button" onclick="konfirmasiHapus(<?= $p['id'] ?>,'<?= htmlspecialchars($p['nama_produk'],ENT_QUOTES) ?>')">🗑️ Hapus</button>
                  </div>
                </td>
              </tr>
              <?php endforeach;endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- CARD LIST HP -->
      <div class="card-list">
        <?php if (empty($produk_list)): ?>
        <div class="empty-table" style="background:var(--white);border-radius:12px;border:.5px solid var(--border);">
          <?= $cari?'Tidak ada produk cocok dengan "'.htmlspecialchars($cari).'".':'Belum ada produk.' ?>
        </div>
        <?php else: foreach ($produk_list as $p):
          $stok=$p['stok_saat_ini'];$min=$p['stok_minimum'];
          if(!$p['is_aktif'])   $b=['nonaktif','Nonaktif'];
          elseif($stok==0)      $b=['habis','Habis'];
          elseif($stok<=$min)   $b=['menipis','Menipis'];
          else                  $b=['aktif','Aktif'];
        ?>
        <div class="produk-card">
          <div class="pc-top">
            <div><div class="pc-nama"><?= htmlspecialchars($p['nama_produk']) ?></div><div class="pc-desc"><?= htmlspecialchars($p['deskripsi']??'') ?></div></div>
            <span class="badge badge-<?= $b[0] ?>"><?= $b[1] ?></span>
          </div>
          <div class="pc-row"><span class="pc-key">Satuan</span><span class="pc-val"><?= htmlspecialchars($p['satuan']) ?></span></div>
          <div class="pc-row"><span class="pc-key">Harga jual</span><span class="pc-val"><?= rp($p['harga_jual']) ?></span></div>
          <div class="pc-row"><span class="pc-key">Stok</span><span class="pc-val"><?= $stok ?> <span style="font-size:11px;color:var(--text-pale);font-weight:400;">/ min.<?= $min ?></span></span></div>
          <div class="pc-aksi">
            <button class="btn btn-sm btn-outline" type="button" onclick="bukaModalEdit(<?= htmlspecialchars(json_encode($p)) ?>)" style="flex:1;">✏️ Edit</button>
            <form method="POST" style="flex:1;">
              <input type="hidden" name="aksi" value="toggle_aktif"/>
              <input type="hidden" name="produk_id" value="<?= $p['id'] ?>"/>
              <input type="hidden" name="status" value="<?= $p['is_aktif']?0:1 ?>"/>
              <button class="btn btn-sm btn-outline" type="submit" style="width:100%;"><?= $p['is_aktif']?'Nonaktif':'Aktifkan' ?></button>
            </form>
            <button class="btn btn-sm btn-danger" type="button" onclick="konfirmasiHapus(<?= $p['id'] ?>,'<?= htmlspecialchars($p['nama_produk'],ENT_QUOTES) ?>')">🗑️ Hapus</button>
          </div>
        </div>
        <?php endforeach;endif; ?>
      </div>

    </div>
  </div>
</div>

<script>
  var stokSaatIni=0, satuanSaatIni='';

  function bukaSidebar(){document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('show');document.body.style.overflow='hidden';}
  function tutupSidebar(){document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('show');document.body.style.overflow='';}
  function bukaModal(id){document.getElementById(id).classList.add('show');}
  function tutupModal(id){document.getElementById(id).classList.remove('show');}

  document.querySelectorAll('.modal-bg').forEach(function(bg){
    bg.addEventListener('click',function(e){if(e.target===bg)bg.classList.remove('show');});
  });

  function bukaModalTambah(){
    document.getElementById('modalJudul').textContent='Tambah Produk Baru';
    document.getElementById('formAksi').value='tambah';
    document.getElementById('formProdukId').value='';
    document.getElementById('formNama').value='';
    document.getElementById('formDeskripsi').value='';
    document.getElementById('formSatuan').value='<?= htmlspecialchars($satuan_list[0]) ?>';
    document.getElementById('formHarga').value='';
    document.getElementById('formStokAwal').value='';
    document.getElementById('formStokMin').value='5';
    document.getElementById('tabNav').style.display='none';
    document.getElementById('rowStokAwal').style.display='grid';
    document.getElementById('rowStokEdit').style.display='none';
    document.getElementById('panelInfo').style.display='block';
    document.getElementById('panelStok').style.display='none';
    document.getElementById('btnSimpan').textContent='Simpan Produk';
    bukaModal('modalProduk');
    setTimeout(function(){document.getElementById('formNama').focus();},100);
  }

  function bukaModalEdit(p){
    stokSaatIni=parseInt(p.stok_saat_ini)||0;
    satuanSaatIni=p.satuan||'';
    document.getElementById('modalJudul').textContent='Edit Produk';
    document.getElementById('formAksi').value='edit';
    document.getElementById('formProdukId').value=p.id;
    document.getElementById('formNama').value=p.nama_produk;
    document.getElementById('formDeskripsi').value=p.deskripsi||'';
    document.getElementById('formSatuan').value=p.satuan;
    document.getElementById('formHarga').value=p.harga_jual;
    document.getElementById('formStokMinEdit').value=p.stok_minimum;
    document.getElementById('formStokSaatIni').value=stokSaatIni+' '+satuanSaatIni;
    document.getElementById('infoNama').textContent=p.nama_produk;
    document.getElementById('infoStok').textContent=stokSaatIni+' '+satuanSaatIni;
    document.getElementById('formStokSetelah').value=stokSaatIni+' '+satuanSaatIni;
    document.getElementById('tabNav').style.display='flex';
    document.getElementById('rowStokAwal').style.display='none';
    document.getElementById('rowStokEdit').style.display='grid';
    document.getElementById('formJumlah').value='';
    document.getElementById('formKet').value='';
    document.querySelector('input[name="jenis_stok"][value="masuk"]').checked=true;
    perbaruiJenis();
    gantiTab('info');
    bukaModal('modalProduk');
    setTimeout(function(){document.getElementById('formNama').focus();},100);
  }

  function gantiTab(tab){
    var isStok=tab==='stok';
    document.getElementById('panelInfo').style.display=isStok?'none':'block';
    document.getElementById('panelStok').style.display=isStok?'block':'none';
    document.getElementById('tabInfo').classList.toggle('active',!isStok);
    document.getElementById('tabStok').classList.toggle('active',isStok);
    document.getElementById('formAksi').value=isStok?'update_stok':'edit';
    document.getElementById('btnSimpan').textContent=isStok?'Simpan Perubahan Stok':'Perbarui Produk';
    if(isStok)hitungPreview();
  }

  function perbaruiJenis(){
    var jenis=document.querySelector('input[name="jenis_stok"]:checked').value;
    var hints={masuk:'Tambahkan jumlah ke stok yang ada',keluar:'Kurangi jumlah dari stok yang ada',koreksi:'Set stok langsung ke angka yang dimasukkan'};
    var labels={masuk:'Jumlah Masuk',keluar:'Jumlah Keluar',koreksi:'Set Stok Menjadi'};
    document.getElementById('hintJenis').textContent=hints[jenis];
    document.getElementById('labelJumlah').textContent=labels[jenis];
    document.getElementById('lblMasuk').className='radio-label'+(jenis==='masuk'?' masuk':'');
    document.getElementById('lblKeluar').className='radio-label'+(jenis==='keluar'?' keluar':'');
    document.getElementById('lblKoreksi').className='radio-label'+(jenis==='koreksi'?' koreksi':'');
    hitungPreview();
  }

  function hitungPreview(){
    var jenis=document.querySelector('input[name="jenis_stok"]:checked')?document.querySelector('input[name="jenis_stok"]:checked').value:'masuk';
    var jumlah=parseInt(document.getElementById('formJumlah').value)||0;
    var hasil;
    if(jenis==='masuk')hasil=stokSaatIni+jumlah;
    else if(jenis==='keluar')hasil=Math.max(0,stokSaatIni-jumlah);
    else hasil=jumlah;
    document.getElementById('formStokSetelah').value=hasil+' '+satuanSaatIni;
  }

  function konfirmasiHapus(id,nama){
    document.getElementById('hapusId').value=id;
    document.getElementById('msgHapus').textContent='Produk "'+nama+'" akan dihapus permanen dan tidak bisa dikembalikan.';
    bukaModal('modalHapus');
  }

  var searchTimer;
  function autoSubmit(){clearTimeout(searchTimer);searchTimer=setTimeout(function(){document.getElementById('filterForm').submit();},600);}

  if(window.innerWidth<=768){
    var mobileBtn=document.querySelector('.btn-mobile');
    if(mobileBtn)mobileBtn.style.display='flex';
  }

  document.addEventListener('keydown',function(e){
    if(e.key==='Escape')document.querySelectorAll('.modal-bg.show').forEach(function(m){m.classList.remove('show');});
  });
</script>
</body>
</html>