<?php
require_once 'config/database.php';
require_once 'config/auth.php';
requireLogin();

$nama_merek = getNamaMerek();
$pu_id      = getPelakuUsahaId();
$pesan      = '';
$tipe_pesan = '';
$db         = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan') {
        $nama_pembeli = trim($_POST['nama_pembeli'] ?? '');
        $metode       = $_POST['metode_bayar'] ?? 'tunai';
        $status_bayar = $_POST['status_bayar']  ?? 'lunas';
        $jumlah_bayar = (float)($_POST['jumlah_bayar'] ?? 0);
        $items        = json_decode($_POST['items'] ?? '[]', true);

        if (empty($items)) {
            $pesan = 'Tambahkan minimal satu produk.';
            $tipe_pesan = 'err';
        } else {
            $total = 0;
            foreach ($items as $it) $total += (float)$it['subtotal'];
            if ($status_bayar === 'lunas')       $jumlah_bayar = $total;
            if ($status_bayar === 'belum_bayar') $jumlah_bayar = 0;
            $jumlah_bayar = min($jumlah_bayar, $total);
            $sisa_bayar   = $total - $jumlah_bayar;

            $tgl     = date('Ymd');
            $s       = $db->prepare('SELECT COUNT(*)+1 FROM transaksi WHERE pelaku_usaha_id=? AND DATE(tanggal)=CURDATE()');
            $s->execute([$pu_id]);
            $urut    = (int)$s->fetchColumn();
            $no_nota = 'TRX-' . $tgl . '-' . str_pad($urut, 3, '0', STR_PAD_LEFT);

            try {
                $db->beginTransaction();
                $db->prepare('INSERT INTO transaksi (pelaku_usaha_id,no_nota,nama_pembeli,total,jumlah_bayar,sisa_bayar,status_bayar,metode_bayar,status,tanggal) VALUES (?,?,?,?,?,?,?,?,\'selesai\',NOW())')
                   ->execute([$pu_id,$no_nota,$nama_pembeli?:null,$total,$jumlah_bayar,$sisa_bayar,$status_bayar,$metode]);
                $trx_id = $db->lastInsertId();

                foreach ($items as $it) {
                    $pid=(int)$it['produk_id']; $jml=(int)$it['jumlah'];
                    $hrg=(float)$it['harga_satuan']; $sub=(float)$it['subtotal'];
                    $db->prepare('INSERT INTO detail_transaksi (transaksi_id,produk_id,nama_produk,harga_satuan,jumlah,subtotal) VALUES (?,?,?,?,?,?)')
                       ->execute([$trx_id,$pid,$it['nama_produk'],$hrg,$jml,$sub]);
                    $s2=$db->prepare('SELECT stok_saat_ini FROM produk WHERE id=? AND pelaku_usaha_id=?');
                    $s2->execute([$pid,$pu_id]); $sl=(int)$s2->fetchColumn(); $sb=max(0,$sl-$jml);
                    $db->prepare('UPDATE produk SET stok_saat_ini=? WHERE id=? AND pelaku_usaha_id=?')->execute([$sb,$pid,$pu_id]);
                    $db->prepare('INSERT INTO stok (produk_id,pelaku_usaha_id,jenis,jumlah,stok_sebelum,stok_sesudah,keterangan,tanggal) VALUES (?,?,\'keluar\',?,?,?,?,CURDATE())')
                       ->execute([$pid,$pu_id,$jml,$sl,$sb,'Penjualan '.$no_nota]);
                }

                // JIKA ADA PEMBAYARAN AWAL, MASUKKAN KE KRONOLOGI RIWAYAT
                if ($jumlah_bayar > 0) {
                    $db->prepare('INSERT INTO riwayat_pembayaran (transaksi_id, pelaku_usaha_id, nama_pelanggan, tanggal_bayar, jumlah_bayar, metode_bayar) VALUES (?, ?, ?, NOW(), ?, ?)')
                       ->execute([$trx_id, $pu_id, $nama_pembeli ?: 'Umum', $jumlah_bayar, $metode]);
                }

                $db->commit();
                $pesan = 'Transaksi '.$no_nota.' berhasil. Total: Rp '.number_format($total,0,',','.');
                if ($sisa_bayar > 0) $pesan .= ' | Sisa hutang: Rp '.number_format($sisa_bayar,0,',','.');
                $tipe_pesan = 'ok';
            } catch (Exception $e) {
                $db->rollBack();
                $pesan = 'Gagal menyimpan: '.$e->getMessage();
                $tipe_pesan = 'err';
            }
        }
    }

    if ($aksi === 'bayar') {
        $tid       = (int)($_POST['transaksi_id'] ?? 0);
        $jml_bayar = (float)str_replace(['.', ','], ['', '.'], $_POST['jumlah_tambah'] ?? 0);
        $metode    = $_POST['metode_tambah'] ?? 'tunai';
        if ($tid > 0 && $jml_bayar > 0) {
            $s = $db->prepare('SELECT total,jumlah_bayar,sisa_bayar,nama_pembeli FROM transaksi WHERE id=? AND pelaku_usaha_id=?');
            $s->execute([$tid,$pu_id]); $trx = $s->fetch();
            if ($trx) {
                $bayar_baru = min($jml_bayar, (float)$trx['sisa_bayar']);
                $jb_baru    = (float)$trx['jumlah_bayar'] + $bayar_baru;
                $sb_baru    = max(0, (float)$trx['total'] - $jb_baru);
                $st_baru    = $sb_baru <= 0 ? 'lunas' : 'cicilan';
                
                try {
                    $db->beginTransaction();
                    $db->prepare('UPDATE transaksi SET jumlah_bayar=?,sisa_bayar=?,status_bayar=? WHERE id=? AND pelaku_usaha_id=?')
                       ->execute([$jb_baru,$sb_baru,$st_baru,$tid,$pu_id]);
                    
                    // SIMPAN LOG KE TABEL BARU KITA
                    $db->prepare('INSERT INTO riwayat_pembayaran (transaksi_id, pelaku_usaha_id, nama_pelanggan, tanggal_bayar, jumlah_bayar, metode_bayar) VALUES (?, ?, ?, NOW(), ?, ?)')
                       ->execute([$tid, $pu_id, $trx['nama_pembeli'] ?: 'Umum', $bayar_baru, $metode]);
                    
                    $db->commit();
                    $pesan = 'Pembayaran Rp '.number_format($bayar_baru,0,',','.').' berhasil.';
                    if ($sb_baru <= 0) $pesan .= ' Lunas!';
                    $tipe_pesan = 'ok';
                } catch (Exception $e) {
                    $db->rollBack();
                    $pesan = 'Gagal mencatat cicilan.'; $tipe_pesan = 'err';
                }
            }
        }
    }

    if ($aksi === 'tambah_item') {
        $tid   = (int)($_POST['transaksi_id'] ?? 0);
        $items = json_decode($_POST['items'] ?? '[]', true);
        if ($tid > 0 && !empty($items)) {
            $s = $db->prepare('SELECT id,total,sisa_bayar,jumlah_bayar,status_bayar,no_nota FROM transaksi WHERE id=? AND pelaku_usaha_id=? AND status=\'selesai\'');
            $s->execute([$tid,$pu_id]); $trx = $s->fetch();
            if ($trx) {
                try {
                    $db->beginTransaction();
                    $tambah = 0;
                    foreach ($items as $it) {
                        $pid=(int)$it['produk_id']; $jml=(int)$it['jumlah'];
                        $hrg=(float)$it['harga_satuan']; $sub=(float)$it['subtotal'];
                        $tambah += $sub;
                        $db->prepare('INSERT INTO detail_transaksi (transaksi_id,produk_id,nama_produk,harga_satuan,jumlah,subtotal) VALUES (?,?,?,?,?,?)')
                           ->execute([$tid,$pid,$it['nama_produk'],$hrg,$jml,$sub]);
                        $s2=$db->prepare('SELECT stok_saat_ini FROM produk WHERE id=? AND pelaku_usaha_id=?');
                        $s2->execute([$pid,$pu_id]); $sl=(int)$s2->fetchColumn(); $sb=max(0,$sl-$jml);
                        $db->prepare('UPDATE produk SET stok_saat_ini=? WHERE id=? AND pelaku_usaha_id=?')->execute([$sb,$pid,$pu_id]);
                        $db->prepare('INSERT INTO stok (produk_id,pelaku_usaha_id,jenis,jumlah,stok_sebelum,stok_sesudah,keterangan,tanggal) VALUES (?,?,\'keluar\',?,?,?,?,CURDATE())')
                           ->execute([$pid,$pu_id,$jml,$sl,$sb,'Tambah item '.$trx['no_nota']]);
                    }
                    $total_baru = (float)$trx['total'] + $tambah;
                    $sisa_baru  = (float)$trx['sisa_bayar'] + $tambah;
                    $st_baru    = $sisa_baru <= 0 ? 'lunas' : ((float)$trx['jumlah_bayar'] > 0 ? 'cicilan' : 'belum_bayar');
                    $db->prepare('UPDATE transaksi SET total=?,sisa_bayar=?,status_bayar=? WHERE id=? AND pelaku_usaha_id=?')
                       ->execute([$total_baru,$sisa_baru,$st_baru,$tid,$pu_id]);
                    $db->commit();
                    $pesan = 'Tambahan pembelian +Rp '.number_format($tambah,0,',','.').' berhasil dicatat.';
                    $tipe_pesan = 'ok';
                } catch (Exception $e) {
                    $db->rollBack();
                    $pesan = 'Gagal menambah item.'; $tipe_pesan = 'err';
                }
            }
        }
    }

    if ($aksi === 'batal') {
        $tid = (int)($_POST['transaksi_id'] ?? 0);
        if ($tid > 0) {
            $dt = $db->prepare('SELECT produk_id,jumlah FROM detail_transaksi WHERE transaksi_id=?');
            $dt->execute([$tid]);
            foreach ($dt->fetchAll() as $d) {
                $s=$db->prepare('SELECT stok_saat_ini FROM produk WHERE id=? AND pelaku_usaha_id=?');
                $s->execute([$d['produk_id'],$pu_id]); $sl=(int)$s->fetchColumn(); $sb=$sl+$d['jumlah'];
                $db->prepare('UPDATE produk SET stok_saat_ini=? WHERE id=? AND pelaku_usaha_id=?')->execute([$sb,$d['produk_id'],$pu_id]);
            }
            $db->prepare('UPDATE transaksi SET status=\'batal\' WHERE id=? AND pelaku_usaha_id=?')->execute([$tid,$pu_id]);
            $pesan = 'Transaksi dibatalkan dan stok dikembalikan.'; $tipe_pesan = 'ok';
        }
    }
}

// Data
$tgl_dari   = $_GET['dari']   ?? date('Y-m-01');
$tgl_sampai = $_GET['sampai'] ?? date('Y-m-d');
$cari       = trim($_GET['cari'] ?? '');
$sf         = $_GET['status'] ?? 'semua';
$sbf        = $_GET['sbayar'] ?? 'semua';
$tab        = $_GET['tab']    ?? 'catat';

$where = 'WHERE t.pelaku_usaha_id=? AND DATE(t.tanggal) BETWEEN ? AND ?';
$param = [$pu_id,$tgl_dari,$tgl_sampai];
if ($sf!=='semua')  {$where.=' AND t.status=?';       $param[]=$sf;}
if ($sbf!=='semua') {$where.=' AND t.status_bayar=?'; $param[]=$sbf;}
if ($cari!=='')     {$where.=' AND (t.no_nota LIKE ? OR t.nama_pembeli LIKE ?)'; $param[]='%'.$cari.'%'; $param[]='%'.$cari.'%';}

// QUERY UTAMA DAFTAR TRANSAKSI
$stmt = $db->prepare("SELECT t.*,(SELECT COUNT(*) FROM detail_transaksi WHERE transaksi_id=t.id) AS jml FROM transaksi t $where ORDER BY t.tanggal DESC");
$stmt->execute($param); $trx_list = $stmt->fetchAll();

$s=$db->prepare('SELECT COUNT(*),COALESCE(SUM(total),0),COALESCE(SUM(jumlah_bayar),0) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND DATE(tanggal)=CURDATE()');
$s->execute([$pu_id]); [$th,$oh,$terbayar_h]=$s->fetch(PDO::FETCH_NUM);

$s=$db->prepare('SELECT COALESCE(SUM(sisa_bayar),0) FROM transaksi WHERE pelaku_usaha_id=? AND status=\'selesai\' AND status_bayar!=\'lunas\'');
$s->execute([$pu_id]); $total_hutang=(float)$s->fetchColumn();

$tb=$db->prepare("SELECT t.id,t.no_nota,t.nama_pembeli,t.total,t.sisa_bayar,t.jumlah_bayar,t.status_bayar,t.tanggal,(SELECT COUNT(*) FROM detail_transaksi WHERE transaksi_id=t.id) AS jml FROM transaksi t WHERE t.pelaku_usaha_id=? AND t.status='selesai' AND t.status_bayar!='lunas' ORDER BY t.tanggal DESC LIMIT 50");
$tb->execute([$pu_id]); $trx_hutang=$tb->fetchAll();

$pa=$db->prepare('SELECT id,nama_produk,harga_jual,stok_saat_ini,satuan FROM produk WHERE pelaku_usaha_id=? AND is_aktif=1 AND stok_saat_ini>0 ORDER BY nama_produk');
$pa->execute([$pu_id]); $produk_list=$pa->fetchAll();

$kata=explode(' ',$nama_merek);
$inisial=strtoupper(count($kata)>=2?substr($kata[0],0,1).substr($kata[1],0,1):substr($kata[0],0,2));
function rp($n){return 'Rp '.number_format($n,0,',','.');}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>SiKue &mdash; Transaksi</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
  /* Warna utama — selaras dengan dashboard.php */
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

  /* Alias agar kode lama tetap berjalan */
  --br:var(--brown-dark);--bm:var(--brown-mid);--bf:var(--brown-faint);--bp:var(--brown-pale);
  --cr:var(--cream);--am:var(--amber);--al:var(--amber-light);--ad:var(--amber-dark);
  --td:var(--text-dark);--tm:var(--text-mid);--tu:var(--text-muted);--tp:var(--text-pale);
  --bo:var(--border);--wh:var(--white);--sw:var(--sidebar-w);
  --sg:var(--success);--sb:var(--success-bg);
  --dg:var(--danger);--db:var(--danger-bg);
  --wg:var(--warning);--wb:var(--warning-bg);
}
html,body{min-height:100%;font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--text-dark);-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;}
.app{display:flex;min-height:100vh;}

/* SIDEBAR */
.ov{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:89;pointer-events:none;}
.ov.on{display:block;pointer-events:auto;}
.sb{width:var(--sidebar-w);background:var(--brown-dark);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:90;overflow:hidden;transition:transform .3s;box-shadow:2px 0 12px rgba(75,58,47,0.15);}
.sb::before{content:'';position:absolute;top:-80px;right:-80px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,.15);pointer-events:none;}
.sb.open{transform:none;}
.sb-x{display:none;position:absolute;top:.875rem;right:.875rem;width:30px;height:30px;border-radius:50%;background:rgba(0,0,0,.1);border:none;color:var(--text-dark);font-size:17px;cursor:pointer;z-index:1;pointer-events:none;}
.sb-logo{padding:1.5rem 1.25rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;}
.sb-li{width:36px;height:36px;background:var(--amber-dark);border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.sb-ln{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);line-height:1.2;}
.sb-ls{font-size:9px;color:var(--text-dark);letter-spacing:1.5px;text-transform:uppercase;font-weight:700;}
.sb-user{padding:1rem 1.25rem;border-bottom:1px solid rgba(75,58,47,0.1);display:flex;align-items:center;gap:10px;flex-shrink:0;transition:background .15s;cursor:pointer;}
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
.tb{background:var(--white);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:40;}
.tb-l{display:flex;align-items:center;gap:12px;}
.hbg{display:none;width:40px;height:40px;border-radius:9px;border:1px solid var(--border);background:var(--white);font-size:18px;cursor:pointer;align-items:center;justify-content:center;flex-shrink:0;}
.pt{font-family:'Playfair Display',serif;font-size:19px;font-weight:700;color:var(--text-dark);}
.ps{font-size:11px;color:var(--text-mid);margin-top:1px;font-weight:600;}
.tb-av{width:36px;height:36px;border-radius:9px;background:var(--cream);color:var(--text-dark);font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);}
.ct{padding:1.5rem;flex:1;}

/* FLASH */
.flash{border-radius:9px;padding:10px 14px;font-size:13px;margin-bottom:1rem;line-height:1.5;font-weight:600;}
.flash-ok{background:var(--success-bg);border:1px solid #7EC8A0;color:#085041;}
.flash-err{background:var(--danger-bg);border:1px solid #F09595;color:var(--danger);}

/* BUTTONS */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:none;border-radius:9px;font-family:'DM Sans',sans-serif;font-weight:600;cursor:pointer;text-decoration:none;transition:background .15s,opacity .15s;white-space:nowrap;}
.btn:active{opacity:.8;}
.btn-lg{height:44px;padding:0 18px;font-size:14px;}
.btn-md{height:38px;padding:0 16px;font-size:13px;}
.btn-sm{height:32px;padding:0 12px;font-size:12px;border-radius:7px;}
.btn-dark{background:var(--amber-dark);color:var(--white);}
.btn-dark:hover{background:var(--text-dark);}
.btn-amber{background:var(--amber);color:var(--white);}
.btn-amber:hover{background:var(--amber-dark);}
.btn-ghost{background:transparent;color:var(--text-mid);border:1.5px solid var(--border);}
.btn-ghost:hover{border-color:var(--amber-dark);color:var(--amber-dark);}
.btn-green{background:var(--success-bg);color:var(--success);border:1px solid #7EC8A0;}
.btn-green:hover{background:var(--success);color:var(--white);}
.btn-red{background:var(--danger-bg);color:var(--danger);border:1px solid #F09595;}
.btn-red:hover{background:#F09595;color:var(--white);}
.btn-blk{background:var(--text-dark);color:var(--white);}
.btn-blk:hover{background:var(--amber-dark);}

/* BADGE */
.bdg{display:inline-flex;align-items:center;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;}
.bdg-ok{background:var(--success-bg);color:var(--success);}
.bdg-warn{background:var(--warning-bg);color:var(--warning);}
.bdg-err{background:var(--danger-bg);color:var(--danger);}
.bdg-gray{background:#F1EFE8;color:#666;}

/* SUMMARY */
.sum-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;margin-bottom:1.125rem;}
.sum-c{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:1.1rem;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(75,58,47,0.02);transition:transform .15s,border-color .15s;}
.sum-c:hover{border-color:var(--amber);transform:translateY(-2px);}
.sum-ic{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.sum-v{font-size:16px;font-weight:700;color:var(--text-dark);line-height:1.1;}
.sum-lb{font-size:11px;color:var(--text-muted);margin-top:2px;font-weight:600;}

/* TABS */
.tab-wrap{display:flex;gap:3px;background:var(--cream);border-radius:9px;padding:3px;margin-bottom:1.125rem;border:1px solid var(--border);}
.tab-btn{flex:1;height:36px;border:none;border-radius:7px;font-size:12px;font-weight:600;font-family:'DM Sans',sans-serif;cursor:pointer;background:transparent;color:var(--text-pale);transition:all .15s;}
.tab-btn.on{background:var(--white);color:var(--text-dark);box-shadow:0 1px 3px rgba(0,0,0,.08);}

/* PANELS */
.panel-wrap{display:none;}
.panel-wrap.on{display:block;}
.two{display:grid;grid-template-columns:1fr 1.5fr;gap:1rem;align-items:start;}
.card{background:var(--brown-faint);border:1px solid var(--border);border-radius:14px;overflow:hidden;margin-bottom:.875rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
.ch{padding:1.1rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;background:var(--white);}
.ct2{font-size:14px;font-weight:700;color:var(--text-dark);}
.cb{padding:1.125rem;}

/* FORM */
.fg{margin-bottom:.875rem;}
.fl{display:block;font-size:11px;font-weight:700;color:var(--text-mid);letter-spacing:.4px;text-transform:uppercase;margin-bottom:5px;}
.fi{width:100%;height:44px;background:var(--white);border:1.5px solid var(--border);border-radius:9px;padding:0 12px;font-size:14px;font-family:'DM Sans',sans-serif;color:var(--text-dark);outline:none;}
.fi:focus{border-color:var(--amber-dark);box-shadow:0 0 0 3px rgba(112,79,55,.12);}
.fi::placeholder{color:var(--text-pale);}

/* STATUS BAYAR */
.sb-opts{display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:.875rem;}
.sb-opt{padding:9px 6px;border:1.5px solid var(--border);border-radius:9px;cursor:pointer;font-size:12px;font-weight:600;color:var(--text-mid);text-align:center;transition:all .15s;user-select:none;}
.sb-opt.lunas  {border-color:var(--success);background:var(--success-bg);color:#085041;}
.sb-opt.cicilan{border-color:var(--warning);background:var(--warning-bg);color:var(--warning);}
.sb-opt.belum  {border-color:var(--danger);background:var(--danger-bg);color:var(--danger);}

/* KERANJANG */
.add-row{display:grid;grid-template-columns:1fr 70px auto;gap:8px;margin-bottom:.875rem;align-items:center;}
.krj{border:1px solid var(--border);border-radius:9px;overflow:hidden;margin-bottom:.875rem;background:var(--white);}
.krj-empty{padding:1.125rem;text-align:center;color:var(--text-pale);font-size:13px;font-weight:600;}
.ki{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid var(--border);font-size:13px;}
.ki:last-child{border-bottom:none;}
.ki-info{flex:1;}
.ki-nm{font-weight:700;color:var(--text-dark);}
.ki-sb{font-size:11px;color:var(--text-pale);font-weight:600;}
.ki-tot{font-weight:700;white-space:nowrap;}
.ki-del{background:none;border:none;color:var(--danger);cursor:pointer;font-size:17px;line-height:1;padding:0 2px;}
.kfoot{background:var(--cream);padding:10px 12px;border-top:1px solid var(--border);}
.kfoot-row{display:flex;justify-content:space-between;align-items:center;font-size:13px;margin-bottom:3px;}
.kfoot-row:last-child{margin-bottom:0;}
.kfoot-total{font-size:19px;font-weight:700;color:var(--text-dark);}

/* TABLE */
.tbl-wrap{overflow-x:auto;}
table{width:100%;border-collapse:collapse;min-width:560px;}
thead tr{background:var(--cream);border-bottom:1px solid var(--border);}
th{padding:10px 12px;text-align:left;font-size:11px;font-weight:700;color:var(--text-muted);letter-spacing:.4px;text-transform:uppercase;white-space:nowrap;}
td{padding:11px 12px;font-size:13px;border-bottom:1px solid var(--border);vertical-align:middle;font-weight:500;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(243,233,220,0.5);}
.empty-r{padding:2.5rem;text-align:center;color:var(--text-pale);font-size:13px;font-weight:600;}

/* FILTER BAR */
.fbar{padding:.875rem 1.125rem;border-bottom:1px solid var(--border);display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;background:var(--white);}
.ffi{height:36px;background:var(--white);border:1.5px solid var(--border);border-radius:8px;padding:0 10px;font-size:12px;font-family:'DM Sans',sans-serif;color:var(--text-dark);outline:none;font-weight:600;}
.ffi:focus{border-color:var(--amber-dark);}

/* MODAL */
.mdl-bg{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(75,58,47,.55);z-index:500;align-items:center;justify-content:center;padding:1rem;pointer-events:none;}
.mdl-bg.on{display:flex;pointer-events:auto;}
.mdl{background:var(--white);border-radius:14px;width:100%;max-width:440px;max-height:90vh;overflow-y:auto;position:relative;}
.mdl-hd{padding:1.125rem 1.25rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:var(--white);z-index:1;}
.mdl-ti{font-family:'Playfair Display',serif;font-size:17px;font-weight:700;color:var(--text-dark);}
.mdl-x{width:30px;height:30px;border-radius:50%;background:var(--cream);border:none;font-size:15px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);}
.mdl-bd{padding:1.125rem 1.25rem;}
.mdl-ft{padding:.875rem 1.25rem;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:8px;}
.nota-box{background:linear-gradient(135deg,var(--brown-dark),var(--brown-mid));border-radius:9px;padding:1rem;margin-bottom:1rem;text-align:center;}
.nota-nm{font-family:'Playfair Display',serif;font-size:15px;font-weight:700;color:var(--white);}
.nota-no{font-size:12px;color:var(--brown-faint);margin-top:2px;font-weight:600;}
.drow{display:flex;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid var(--border);font-size:13px;}
.drow:last-child{border-bottom:none;}

/* MOBILE CARDS */
.mob-list{display:none;flex-direction:column;gap:.625rem;padding:.875rem;}
.mc{background:var(--brown-faint);border:1px solid var(--border);border-radius:12px;padding:.875rem;box-shadow:0 2px 4px rgba(75,58,47,0.02);}
.mc-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.5rem;gap:6px;}
.mc-nm{font-size:13px;font-weight:700;color:var(--text-dark);}
.mc-tg{font-size:11px;color:var(--text-pale);font-weight:600;}
.mc-row{display:flex;justify-content:space-between;padding:.35rem 0;border-top:1px solid var(--border);font-size:12px;font-weight:600;}
.mc-act{display:flex;gap:5px;margin-top:.5rem;flex-wrap:wrap;}

/* HUTANG PROGRESS */
.prog{height:4px;background:var(--border);border-radius:2px;margin-top:5px;overflow:hidden;}
.prog-f{height:100%;background:var(--amber-dark);border-radius:2px;}

@media(max-width:900px){.two{grid-template-columns:1fr;}.sum-row{grid-template-columns:1fr 1fr;}}
@media(max-width:768px){
  .sb{transform:translateX(-100%);}
  .sb.open{transform:none;}
  .sb-x{display:flex;pointer-events:auto;}
  .main{margin-left:0;}
  .hbg{display:flex;}
  .ct{padding:1rem;}
  .tb{padding:0 1rem;}
  .sum-row{grid-template-columns:1fr 1fr;}
  .tbl-wrap table{display:none;}
  .mob-list{display:flex;}
  .tab-btn{font-size:11px;}
}
@media(max-width:480px){
  .sum-row{grid-template-columns:1fr 1fr;}
  .add-row{grid-template-columns:1fr 55px auto;}
  .sb-opts{grid-template-columns:1fr 1fr;}
}
</style>
</head>
<body>

<!-- MODAL DETAIL -->
<div class="mdl-bg" id="mdlDetail">
  <div class="mdl">
    <div class="mdl-hd">
      <div class="mdl-ti">Detail Transaksi</div>
      <button class="mdl-x" type="button" onclick="mdlClose('mdlDetail')">&#x2715;</button>
    </div>
    <div class="mdl-bd" id="mdlDetailBd"></div>
    <div class="mdl-ft" id="mdlDetailFt"></div>
  </div>
</div>

<!-- MODAL BAYAR HUTANG -->
<div class="mdl-bg" id="mdlBayar">
  <div class="mdl" style="max-width:380px;">
    <div class="mdl-hd">
      <div class="mdl-ti">Catat Pembayaran</div>
      <button class="mdl-x" type="button" onclick="mdlClose('mdlBayar')">&#x2715;</button>
    </div>
    <form method="POST">
      <input type="hidden" name="aksi" value="bayar"/>
      <input type="hidden" name="transaksi_id" id="bayarId"/>
      <div class="mdl-bd">
        <div style="background:var(--db);border-radius:8px;padding:10px 12px;font-size:13px;color:var(--dg);margin-bottom:.875rem;" id="bayarInfo"></div>
        <div class="fg">
          <label class="fl">Jumlah Bayar (Rp)</label>
          <input class="fi" type="text" name="jumlah_tambah" id="bayarJml" placeholder="contoh: 70000" inputmode="numeric"/>
        </div>
        <div class="fg">
          <label class="fl">Metode</label>
          <select class="fi" name="metode_tambah">
            <option value="tunai">Tunai</option>
            <option value="transfer">Transfer</option>
            <option value="qris">QRIS</option>
            <option value="lainnya">Lainnya</option>
          </select>
        </div>
        <button type="button" class="btn btn-ghost btn-md" style="width:100%;" onclick="bayarLunas()">Bayar Lunas Semua</button>
      </div>
      <div class="mdl-ft">
        <button type="button" class="btn btn-ghost btn-md" onclick="mdlClose('mdlBayar')">Batal</button>
        <button type="submit" class="btn btn-green btn-md">Simpan Pembayaran</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL TAMBAH ITEM -->
<div class="mdl-bg" id="mdlTambah">
  <div class="mdl">
    <div class="mdl-hd">
      <div class="mdl-ti">Tambah Pembelian</div>
      <button class="mdl-x" type="button" onclick="mdlClose('mdlTambah')">&#x2715;</button>
    </div>
    <div class="mdl-bd">
      <div style="background:var(--al);border-radius:8px;padding:10px 12px;font-size:13px;color:var(--ad);margin-bottom:.875rem;" id="tambahInfo"></div>
      <div class="fg">
        <label class="fl">Pilih Produk</label>
        <select class="fi" id="tiProduk">
          <option value="">-- Pilih produk --</option>
          <?php foreach($produk_list as $p): ?>
          <option value="<?= $p['id'] ?>"
            data-nama="<?= htmlspecialchars($p['nama_produk'],ENT_QUOTES) ?>"
            data-harga="<?= $p['harga_jual'] ?>"
            data-stok="<?= $p['stok_saat_ini'] ?>"
            data-satuan="<?= htmlspecialchars($p['satuan'],ENT_QUOTES) ?>">
            <?= htmlspecialchars($p['nama_produk']) ?> (stok: <?= $p['stok_saat_ini'] ?>)
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:grid;grid-template-columns:1fr auto;gap:8px;margin-bottom:.875rem;">
        <input class="fi" type="number" id="tiQty" value="1" min="1"/>
        <button type="button" class="btn btn-amber btn-md" onclick="tiTambah()">+ Tambah</button>
      </div>
      <div class="krj" id="tiKrj"><div class="krj-empty">Belum ada produk</div></div>
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:8px 0;">
        <span style="color:var(--tp);">Total Tambahan</span>
        <span style="font-weight:500;" id="tiTotal">Rp 0</span>
      </div>
    </div>
    <form method="POST" id="fTambah">
      <input type="hidden" name="aksi" value="tambah_item"/>
      <input type="hidden" name="transaksi_id" id="tiId"/>
      <input type="hidden" name="items" id="tiItems"/>
      <div class="mdl-ft">
        <button type="button" class="btn btn-ghost btn-md" onclick="mdlClose('mdlTambah')">Batal</button>
        <button type="button" class="btn btn-dark btn-md" onclick="tiSimpan()">Simpan Tambahan</button>
      </div>
    </form>
  </div>
</div>

<!-- SIDEBAR OVERLAY -->
<div class="ov" id="ov" onclick="sbClose()"></div>

<div class="app">
  <!-- SIDEBAR -->
  <aside class="sb" id="sb">
    <button type="button" class="sb-x" onclick="sbClose()">&#x2715;</button>
    <div class="sb-logo">
      <div class="sb-li">&#x1F36A;</div>
      <div><div class="sb-ln">SiKue</div><div class="sb-ls">Manajemen UMKM</div></div>
    </div>
    <a href="profil.php" class="sb-user" style="text-decoration:none;cursor:pointer;" title="Edit Profil">
      <div class="sb-av"><?= htmlspecialchars($inisial) ?></div>
      <div style="min-width:0;">
        <div class="sb-un"><?= htmlspecialchars($nama_merek) ?></div>
        <div class="sb-ub">✏️ Edit Profil</div>
      </div>
    </a>
        <nav class="sb-nav">
      <div class="nl">Menu Utama</div>
      <a class="ni" href="dashboard.php"><span class="ni-ic">&#x1F3E0;</span>Beranda</a>
      <a class="ni" href="produk.php"><span class="ni-ic">&#x1F36A;</span>Data Produk</a>
      <a class="ni on" href="transaksi.php"><span class="ni-ic">&#x1F6D2;</span>Transaksi</a>
      <a class="ni" href="pelanggan.php"><span class="ni-ic">&#x1F465;</span>Buku Pelanggan</a>
      <a class="ni" href="stok.php"><span class="ni-ic">&#x1F4E6;</span>Stok</a>
      <div class="nl">Analisis</div>
      <a class="ni" href="laporan.php"><span class="ni-ic">&#x1F4CA;</span>Laporan</a>
    </nav>
    <div class="sb-ft">
      <form action="api/logout.php" method="post">
        <button class="lo-btn" type="submit"><span class="ni-ic">&#x1F6AA;</span>Keluar</button>
      </form>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main">
    <header class="tb">
      <div class="tb-l">
        <button type="button" class="hbg" onclick="sbOpen()">&#9776;</button>
        <div>
          <div class="pt">Transaksi</div>
          <div class="ps">Catat penjualan &amp; kelola hutang</div>
        </div>
      </div>
      <div class="tb-av"><?= htmlspecialchars($inisial) ?></div>
    </header>

    <div class="ct">
      <?php if($pesan): ?>
      <div class="flash flash-<?= $tipe_pesan ?>"><?= $tipe_pesan==='ok'?'&#x2713;':'&#x26A0;' ?> <?= htmlspecialchars($pesan) ?></div>
      <?php endif; ?>

      <!-- RINGKASAN -->
      <div class="sum-row">
        <div class="sum-c">
          <div class="sum-ic" style="background:#FAEEDA;">&#x1F6D2;</div>
          <div><div class="sum-v"><?= $th ?></div><div class="sum-lb">Transaksi hari ini</div></div>
        </div>
        <div class="sum-c">
          <div class="sum-ic" style="background:var(--sb);">&#x1F4B0;</div>
          <div><div class="sum-v"><?= rp($oh) ?></div><div class="sum-lb">Omzet hari ini</div></div>
        </div>
        <div class="sum-c">
          <div class="sum-ic" style="background:var(--wb);">&#x1F4B3;</div>
          <div><div class="sum-v"><?= rp((float)$terbayar_h) ?></div><div class="sum-lb">Terbayar hari ini</div></div>
        </div>
        <div class="sum-c">
          <div class="sum-ic" style="background:var(--db);">&#x26A0;</div>
          <div><div class="sum-v" style="color:<?= $total_hutang>0?'var(--dg)':'var(--sg)' ?>"><?= rp($total_hutang) ?></div><div class="sum-lb">Total hutang aktif</div></div>
        </div>
      </div>

      <!-- TABS -->
      <div class="tab-wrap">
        <button type="button" class="tab-btn on" id="tbCatat"  onclick="tabGo('catat')">&#x2795; Catat</button>
        <button type="button" class="tab-btn"   id="tbHutang"  onclick="tabGo('hutang')">&#x1F4B8; Hutang<?php if(count($trx_hutang)>0): ?> (<?= count($trx_hutang) ?>)<?php endif; ?></button>
        <button type="button" class="tab-btn"   id="tbRiwayat" onclick="tabGo('riwayat')">&#x1F4CB; Riwayat</button>
      </div>

      <!-- ═══ PANEL CATAT ═══ -->
      <div class="panel-wrap on" id="pwCatat">
        <div class="two">
          <!-- FORM KIRI -->
          <div class="card">
            <div class="ch"><div class="ct2">Form Transaksi Baru</div></div>
            <div class="cb">
              <div class="fg">
                <label class="fl">Nama Pembeli (opsional)</label>
                <input class="fi" type="text" id="cNama" placeholder="Ibu Sari, Toko Berkah..."/>
              </div>
              <div class="fg">
                <label class="fl">Status Pembayaran</label>
                <div class="sb-opts">
                  <div class="sb-opt lunas" id="optL" onclick="pilihBayar('lunas')">&#x2705; Lunas</div>
                  <div class="sb-opt"       id="optC" onclick="pilihBayar('cicilan')">&#x1F4B5; Sebagian</div>
                  <div class="sb-opt"       id="optB" onclick="pilihBayar('belum_bayar')">&#x23F3; Belum</div>
                </div>
              </div>
              <div class="fg" id="rowJml" style="display:none;">
                <label class="fl">Jumlah Dibayar Sekarang (Rp)</label>
                <input class="fi" type="number" id="cJml" placeholder="0" min="0" oninput="updateRingkasan()"/>
              </div>
              <div class="fg">
                <label class="fl">Metode Pembayaran</label>
                <select class="fi" id="cMetode">
                  <option value="tunai">Tunai</option>
                  <option value="transfer">Transfer Bank</option>
                  <option value="qris">QRIS</option>
                  <option value="lainnya">Lainnya</option>
                </select>
              </div>
              <label class="fl" style="margin-bottom:5px;">Tambah Produk</label>
              <div class="add-row">
                <select class="fi" id="cProduk">
                  <option value="">-- Pilih produk --</option>
                  <?php foreach($produk_list as $p): ?>
                  <option value="<?= $p['id'] ?>"
                    data-nama="<?= htmlspecialchars($p['nama_produk'],ENT_QUOTES) ?>"
                    data-harga="<?= $p['harga_jual'] ?>"
                    data-stok="<?= $p['stok_saat_ini'] ?>"
                    data-satuan="<?= htmlspecialchars($p['satuan'],ENT_QUOTES) ?>">
                    <?= htmlspecialchars($p['nama_produk']) ?> (stok:<?= $p['stok_saat_ini'] ?>)
                  </option>
                  <?php endforeach; ?>
                </select>
                <input class="fi" type="number" id="cQty" value="1" min="1"/>
                <button type="button" class="btn btn-amber btn-md" onclick="krjTambah()">Tambah</button>
              </div>
              <label class="fl" style="margin-bottom:5px;">Keranjang</label>
              <div class="krj" id="krj">
                <div class="krj-empty">Belum ada produk</div>
              </div>
              <div class="kfoot">
                <div class="kfoot-row">
                  <span style="color:var(--tp);">Total Belanja</span>
                  <span class="kfoot-total" id="kTotal">Rp 0</span>
                </div>
                <div class="kfoot-row" id="rowBayar" style="display:none;">
                  <span style="color:var(--tp);">Dibayar</span>
                  <span style="font-weight:500;color:var(--sg);" id="kBayar">Rp 0</span>
                </div>
                <div class="kfoot-row" id="rowSisa" style="display:none;">
                  <span style="color:var(--dg);">Sisa Hutang</span>
                  <span style="font-weight:500;color:var(--dg);" id="kSisa">Rp 0</span>
                </div>
                <div style="margin-top:10px;">
                  <button type="button" class="btn btn-dark btn-lg" style="width:100%;" onclick="krjSimpan()">
                    &#x1F4BE; Simpan Transaksi
                  </button>
                </div>
              </div>
              <form method="POST" id="fSimpan" style="display:none;">
                <input type="hidden" name="aksi"         value="simpan"/>
                <input type="hidden" name="nama_pembeli" id="hNama"/>
                <input type="hidden" name="metode_bayar" id="hMetode"/>
                <input type="hidden" name="status_bayar" id="hStatus"/>
                <input type="hidden" name="jumlah_bayar" id="hBayar"/>
                <input type="hidden" name="items"        id="hItems"/>
              </form>
            </div>
          </div>
          <!-- INFO KANAN -->
          <div>
            <?php if(empty($produk_list)): ?>
            <div class="card">
              <div class="cb" style="text-align:center;padding:2rem;">
                <div style="font-size:30px;margin-bottom:.75rem;">&#x1F4E6;</div>
                <div style="font-weight:500;margin-bottom:6px;">Belum ada produk</div>
                <div style="font-size:13px;color:var(--tp);margin-bottom:1rem;">Tambah produk terlebih dahulu.</div>
                <a class="btn btn-amber btn-md" href="produk.php">Tambah Produk</a>
              </div>
            </div>
            <?php else: ?>
            <div class="card">
              <div class="ch"><div class="ct2">&#x1F4DD; Panduan Status Bayar</div></div>
              <div style="padding:.875rem 1.125rem;display:flex;flex-direction:column;gap:10px;">
                <div style="display:flex;gap:10px;font-size:13px;">
                  <span class="bdg bdg-ok" style="flex-shrink:0;margin-top:2px;">Lunas</span>
                  <span style="color:var(--tu);">Pembeli bayar penuh saat itu juga.</span>
                </div>
                <div style="display:flex;gap:10px;font-size:13px;">
                  <span class="bdg bdg-warn" style="flex-shrink:0;margin-top:2px;">Sebagian</span>
                  <span style="color:var(--tu);">Bayar DP atau cicilan. Isi jumlah yang dibayar sekarang.</span>
                </div>
                <div style="display:flex;gap:10px;font-size:13px;">
                  <span class="bdg bdg-err" style="flex-shrink:0;margin-top:2px;">Belum</span>
                  <span style="color:var(--tu);">Semua jadi hutang. Bisa tambah item &amp; bayar nanti.</span>
                </div>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- ═══ PANEL HUTANG ═══ -->
      <div class="panel-wrap" id="pwHutang">
        <div class="card">
          <div class="ch"><div class="ct2">&#x1F4B8; Transaksi Belum Lunas (<?= count($trx_hutang) ?>)</div></div>
          <?php if(empty($trx_hutang)): ?>
          <div class="empty-r">&#x2705; Semua transaksi sudah lunas!</div>
          <?php else: ?>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>Nota</th><th>Pembeli</th><th>Tgl</th><th>Total</th><th>Terbayar</th><th>Sisa</th><th>Status</th><th>Aksi</th></tr></thead>
              <tbody>
                <?php foreach($trx_hutang as $t): ?>
                <tr>
                  <td><strong style="font-size:12px;"><?= htmlspecialchars($t['no_nota']) ?></strong><br><span style="font-size:11px;color:var(--tp);"><?= $t['jml'] ?> item</span></td>
                  <td><?= htmlspecialchars($t['nama_pembeli']??'Umum') ?></td>
                  <td style="font-size:12px;"><?= date('d/m/Y',strtotime($t['tanggal'])) ?></td>
                  <td><?= rp($t['total']) ?></td>
                  <td style="color:var(--sg);font-weight:500;"><?= rp($t['jumlah_bayar']) ?></td>
                  <td style="color:var(--dg);font-weight:500;"><?= rp($t['sisa_bayar']) ?></td>
                  <td><span class="bdg <?= $t['status_bayar']==='cicilan'?'bdg-warn':'bdg-err' ?>"><?= $t['status_bayar']==='cicilan'?'Cicilan':'Belum Bayar' ?></span></td>
                  <td>
                    <div style="display:flex;gap:4px;flex-wrap:wrap;">
                      <button type="button" class="btn btn-green btn-sm" onclick="bkBayar(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>',<?= $t['sisa_bayar'] ?>,'<?= addslashes($t['nama_pembeli']??'') ?>')">Bayar</button>
                      <button type="button" class="btn btn-ghost btn-sm" onclick="bkTambah(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>','<?= addslashes($t['nama_pembeli']??'') ?>')">+ Item</button>
                      <button type="button" class="btn btn-ghost btn-sm" onclick="lihatDetail(<?= $t['id'] ?>)">Detail</button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <!-- Mobile -->
          <div class="mob-list">
            <?php foreach($trx_hutang as $t): $pct=round($t['jumlah_bayar']/$t['total']*100); ?>
            <div class="mc">
              <div class="mc-top">
                <div><div class="mc-nm"><?= htmlspecialchars($t['no_nota']) ?></div><div class="mc-tg"><?= date('d M Y',strtotime($t['tanggal'])) ?> &bull; <?= htmlspecialchars($t['nama_pembeli']??'Umum') ?></div></div>
                <span class="bdg <?= $t['status_bayar']==='cicilan'?'bdg-warn':'bdg-err' ?>"><?= $t['status_bayar']==='cicilan'?'Cicilan':'Belum' ?></span>
              </div>
              <div class="mc-row"><span style="color:var(--tp);">Total</span><span style="font-weight:500;"><?= rp($t['total']) ?></span></div>
              <div class="mc-row"><span style="color:var(--tp);">Terbayar</span><span style="color:var(--sg);font-weight:500;"><?= rp($t['jumlah_bayar']) ?></span></div>
              <div class="mc-row"><span style="color:var(--dg);">Sisa Hutang</span><span style="color:var(--dg);font-weight:500;"><?= rp($t['sisa_bayar']) ?></span></div>
              <div class="prog"><div class="prog-f" style="width:<?= $pct ?>%;"></div></div>
              <div class="mc-act">
                <button type="button" class="btn btn-green btn-sm" style="flex:1;" onclick="bkBayar(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>',<?= $t['sisa_bayar'] ?>,'<?= addslashes($t['nama_pembeli']??'') ?>')">Bayar</button>
                <button type="button" class="btn btn-ghost btn-sm" style="flex:1;" onclick="bkTambah(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>','<?= addslashes($t['nama_pembeli']??'') ?>')">+ Tambah Item</button>
                <button type="button" class="btn btn-ghost btn-sm" onclick="lihatDetail(<?= $t['id'] ?>)">Detail</button>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ═══ PANEL RIWAYAT ═══ -->
      <div class="panel-wrap" id="pwRiwayat">
        <div class="card">
          <div class="ch"><div class="ct2">&#x1F4CB; Riwayat Transaksi</div></div>
          <form method="GET">
            <input type="hidden" name="tab" value="riwayat"/>
            <div class="fbar">
              <input class="ffi" type="date" name="dari"   value="<?= $tgl_dari ?>" style="width:125px;"/>
              <span style="font-size:12px;color:var(--tp);">s/d</span>
              <input class="ffi" type="date" name="sampai" value="<?= $tgl_sampai ?>" style="width:125px;"/>
              <input class="ffi" type="text" name="cari" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari nota/pembeli..." style="flex:1;min-width:90px;"/>
              <select class="ffi" name="sbayar">
                <option value="semua"       <?= $sbf==='semua'      ?'selected':''?>>Semua bayar</option>
                <option value="lunas"       <?= $sbf==='lunas'      ?'selected':''?>>Lunas</option>
                <option value="cicilan"     <?= $sbf==='cicilan'    ?'selected':''?>>Cicilan</option>
                <option value="belum_bayar" <?= $sbf==='belum_bayar'?'selected':''?>>Belum Bayar</option>
              </select>
              <button type="submit" class="btn btn-dark btn-sm">Filter</button>
            </div>
          </form>
          <div class="tbl-wrap">
            <table>
              <thead><tr><th>Nota</th><th>Pembeli</th><th>Tgl</th><th>Total</th><th>Terbayar</th><th>Sisa</th><th>Status Bayar</th><th>Aksi</th></tr></thead>
              <tbody>
                <?php if(empty($trx_list)): ?><tr><td colspan="8" class="empty-r">Tidak ada transaksi ditemukan.</td></tr>
                <?php else: foreach($trx_list as $t):
                  $sbst = $t['status_bayar'] ?? 'lunas';
                  $sbcls = $sbst==='lunas'?'bdg-ok':($sbst==='cicilan'?'bdg-warn':'bdg-err');
                  $sblbl = $sbst==='belum_bayar'?'Belum Bayar':ucfirst($sbst);
                ?>
                <tr>
                  <td><strong style="font-size:12px;"><?= htmlspecialchars($t['no_nota']) ?></strong><br><span style="font-size:11px;color:var(--tp);"><?= $t['jml'] ?> item</span></td>
                  <td><?= htmlspecialchars($t['nama_pembeli']??'Umum') ?></td>
                  <td style="font-size:12px;"><?= date('d/m/y H:i',strtotime($t['tanggal'])) ?></td>
                  <td style="font-weight:500;"><?= rp($t['total']) ?></td>
                  <td style="color:var(--sg);"><?= rp($t['jumlah_bayar']??$t['total']) ?></td>
                  <td style="color:var(--dg);"><?= rp($t['sisa_bayar']??0) ?></td>
                  <td><span class="bdg <?= $sbcls ?>"><?= $sblbl ?></span></td>
                  <td>
                    <div style="display:flex;gap:4px;flex-wrap:wrap;">
                      <button type="button" class="btn btn-ghost btn-sm" onclick="lihatDetail(<?= $t['id'] ?>)">Detail</button>
                      <?php if($t['status']==='selesai' && $sbst!=='lunas'): ?>
                      <button type="button" class="btn btn-green btn-sm" onclick="bkBayar(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>',<?= $t['sisa_bayar'] ?>,'<?= addslashes($t['nama_pembeli']??'') ?>')">Bayar</button>
                      <?php endif; ?>
                      <?php if($t['status']==='selesai'): ?>
                      <form method="POST" style="display:inline;" onsubmit="return confirm('Batalkan transaksi ini?')">
                        <input type="hidden" name="aksi" value="batal"/>
                        <input type="hidden" name="transaksi_id" value="<?= $t['id'] ?>"/>
                        <button type="submit" class="btn btn-red btn-sm">Batal</button>
                      </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
          <!-- Mobile riwayat -->
          <div class="mob-list">
            <?php if(empty($trx_list)): ?><div class="empty-r">Tidak ada transaksi.</div>
            <?php else: foreach($trx_list as $t):
              $sbst=$t['status_bayar']??'lunas';
              $sbcls=$sbst==='lunas'?'bdg-ok':($sbst==='cicilan'?'bdg-warn':'bdg-err');
              $sblbl=$sbst==='belum_bayar'?'Belum Bayar':ucfirst($sbst);
            ?>
            <div class="mc">
              <div class="mc-top">
                <div><div class="mc-nm"><?= htmlspecialchars($t['no_nota']) ?></div><div class="mc-tg"><?= date('d M Y, H:i',strtotime($t['tanggal'])) ?></div></div>
                <span class="bdg <?= $sbcls ?>"><?= $sblbl ?></span>
              </div>
              <div class="mc-row"><span style="color:var(--tp);">Pembeli</span><span><?= htmlspecialchars($t['nama_pembeli']??'Umum') ?></span></div>
              <div class="mc-row"><span style="color:var(--tp);">Total</span><span style="font-weight:500;"><?= rp($t['total']) ?></span></div>
              <div class="mc-row"><span style="color:var(--tp);">Terbayar</span><span style="color:var(--sg);font-weight:500;"><?= rp($t['jumlah_bayar']??$t['total']) ?></span></div>
              <div class="mc-act">
                <button type="button" class="btn btn-ghost btn-sm" style="flex:1;" onclick="lihatDetail(<?= $t['id'] ?>)">Detail</button>
                <?php if($t['status']==='selesai' && $sbst!=='lunas'): ?><button type="button" class="btn btn-green btn-sm" style="flex:1;" onclick="bkBayar(<?= $t['id'] ?>,'<?= addslashes($t['no_nota']) ?>',<?= $t['sisa_bayar'] ?>,'<?= addslashes($t['nama_pembeli']??'') ?>')">Bayar</button><?php endif; ?>
                <?php if($t['status']==='selesai'): ?><form method="POST" onsubmit="return confirm('Batalkan?')"><input type="hidden" name="aksi" value="batal"/><input type="hidden" name="transaksi_id" value="<?= $t['id'] ?>"/><button type="submit" class="btn btn-red btn-sm">Batalkan</button></form><?php endif; ?>
              </div>
            </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </div>

    </div><!-- /ct -->
  </div><!-- /main -->
</div><!-- /app -->

<script>
// ── DATA PRODUK ─────────────────────────────────────────────
var PD = {};
<?php foreach($produk_list as $p): ?>
PD[<?= (int)$p['id'] ?>] = {id:<?= (int)$p['id'] ?>,nama:'<?= addslashes($p['nama_produk']) ?>',harga:<?= (float)$p['harga_jual'] ?>,stok:<?= (int)$p['stok_saat_ini'] ?>,satuan:'<?= addslashes($p['satuan']) ?>'};
<?php endforeach; ?>

// ── STATE ───────────────────────────────────────────────────
var KRJ      = [];   // keranjang transaksi baru
var TI_KRJ   = [];   // keranjang modal tambah item
var SB       = 'lunas'; // status bayar

// ── SIDEBAR ─────────────────────────────────────────────────
function sbOpen()  { document.getElementById('sb').classList.add('open'); document.getElementById('ov').classList.add('on'); document.body.style.overflow='hidden'; }
function sbClose() { document.getElementById('sb').classList.remove('open'); document.getElementById('ov').classList.remove('on'); document.body.style.overflow=''; }

// ── MODAL ───────────────────────────────────────────────────
function mdlOpen(id)  { document.getElementById(id).classList.add('on'); }
function mdlClose(id) { document.getElementById(id).classList.remove('on'); }

// Klik luar modal untuk tutup
document.querySelectorAll('.mdl-bg').forEach(function(el) {
  el.addEventListener('click', function(e) {
    if (e.target === el) el.classList.remove('on');
  });
});

// ESC tutup semua modal
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.querySelectorAll('.mdl-bg.on').forEach(function(el) { el.classList.remove('on'); });
  }
});

// ── TAB ─────────────────────────────────────────────────────
function tabGo(tab) {
  var map = { catat:'pwCatat', hutang:'pwHutang', riwayat:'pwRiwayat' };
  var btn = { catat:'tbCatat', hutang:'tbHutang', riwayat:'tbRiwayat' };
  Object.keys(map).forEach(function(k) {
    document.getElementById(map[k]).classList.toggle('on', k === tab);
    document.getElementById(btn[k]).classList.toggle('on', k === tab);
  });
}

// Aktifkan tab sesuai URL
(function() {
  var p = new URLSearchParams(location.search);
  var t = p.get('tab');
  if (t === 'hutang' || t === 'riwayat') tabGo(t);
})();

// ── STATUS BAYAR ────────────────────────────────────────────
function pilihBayar(v) {
  SB = v;
  document.getElementById('optL').className = 'sb-opt' + (v==='lunas'       ? ' lunas'   : '');
  document.getElementById('optC').className = 'sb-opt' + (v==='cicilan'     ? ' cicilan' : '');
  document.getElementById('optB').className = 'sb-opt' + (v==='belum_bayar' ? ' belum'   : '');
  document.getElementById('rowJml').style.display = v==='cicilan' ? 'block' : 'none';
  updateRingkasan();
}

function updateRingkasan() {
  var total  = KRJ.reduce(function(a,k){return a+k.subtotal;},0);
  var bayar  = 0;
  if (SB==='lunas')   bayar = total;
  else if (SB==='cicilan') {
    bayar = parseFloat(document.getElementById('cJml').value)||0;
    bayar = Math.min(bayar, total);
  }
  var sisa = total - bayar;
  document.getElementById('kTotal').textContent = 'Rp '+total.toLocaleString('id-ID');
  document.getElementById('rowBayar').style.display = SB!=='lunas' ? 'flex' : 'none';
  document.getElementById('rowSisa').style.display  = sisa>0       ? 'flex' : 'none';
  document.getElementById('kBayar').textContent = 'Rp '+bayar.toLocaleString('id-ID');
  document.getElementById('kSisa').textContent  = 'Rp '+sisa.toLocaleString('id-ID');
}

// ── KERANJANG UTAMA ─────────────────────────────────────────
function krjTambah() {
  var sel = document.getElementById('cProduk');
  var pid = parseInt(sel.value);
  var qty = parseInt(document.getElementById('cQty').value)||1;
  if (!pid) { alert('Pilih produk terlebih dahulu.'); return; }
  var p = PD[pid];
  if (!p) return;
  var terpakai = KRJ.reduce(function(a,k){return k.produk_id===pid?a+k.jumlah:a;},0);
  if (terpakai+qty > p.stok) { alert('Stok tidak cukup. Tersedia: '+(p.stok-terpakai)); return; }
  var idx = KRJ.findIndex(function(k){return k.produk_id===pid;});
  if (idx>=0) { KRJ[idx].jumlah+=qty; KRJ[idx].subtotal=KRJ[idx].jumlah*KRJ[idx].harga_satuan; }
  else KRJ.push({produk_id:pid,nama_produk:p.nama,harga_satuan:p.harga,jumlah:qty,subtotal:qty*p.harga,satuan:p.satuan});
  krjRender();
  document.getElementById('cQty').value=1;
}

function krjHapus(i) { KRJ.splice(i,1); krjRender(); }

function krjRender() {
  var el = document.getElementById('krj');
  if (!KRJ.length) { el.innerHTML='<div class="krj-empty">Belum ada produk</div>'; updateRingkasan(); return; }
  var h='';
  KRJ.forEach(function(k,i){
    h+='<div class="ki"><div class="ki-info"><div class="ki-nm">'+k.nama_produk+'</div><div class="ki-sb">'+k.jumlah+' '+k.satuan+' x Rp '+k.harga_satuan.toLocaleString('id-ID')+'</div></div>';
    h+='<div class="ki-tot">Rp '+k.subtotal.toLocaleString('id-ID')+'</div>';
    h+='<button type="button" class="ki-del" onclick="krjHapus('+i+')">&#x2715;</button></div>';
  });
  el.innerHTML = h;
  updateRingkasan();
}

function krjSimpan() {
  if (!KRJ.length) { alert('Tambahkan produk ke keranjang terlebih dahulu.'); return; }
  var total = KRJ.reduce(function(a,k){return a+k.subtotal;},0);
  var bayar = 0;
  if (SB==='lunas') bayar=total;
  else if (SB==='cicilan') {
    bayar = parseFloat(document.getElementById('cJml').value)||0;
    if (bayar<=0) { alert('Masukkan jumlah yang dibayarkan.'); return; }
  }
  document.getElementById('hNama').value   = document.getElementById('cNama').value;
  document.getElementById('hMetode').value = document.getElementById('cMetode').value;
  document.getElementById('hStatus').value = SB;
  document.getElementById('hBayar').value  = bayar;
  document.getElementById('hItems').value  = JSON.stringify(KRJ);
  document.getElementById('fSimpan').submit();
}

// ── MODAL BAYAR ─────────────────────────────────────────────
var curSisa = 0;
function bkBayar(id,nota,sisa,nama) {
  curSisa = sisa;
  document.getElementById('bayarId').value = id;
  document.getElementById('bayarJml').value = '';
  document.getElementById('bayarInfo').innerHTML =
    '<strong>'+nota+'</strong>'+(nama?' &bull; '+nama:'')+
    '<br>Sisa hutang: <strong>Rp '+parseFloat(sisa).toLocaleString('id-ID')+'</strong>';
  mdlOpen('mdlBayar');
  setTimeout(function(){ document.getElementById('bayarJml').focus(); },150);
}
function bayarLunas() { document.getElementById('bayarJml').value = curSisa; }

// ── MODAL TAMBAH ITEM ───────────────────────────────────────
function bkTambah(id,nota,nama) {
  TI_KRJ = [];
  document.getElementById('tiId').value = id;
  document.getElementById('tambahInfo').innerHTML = 'Tambah pembelian ke nota <strong>'+nota+'</strong>'+(nama?' &bull; <strong>'+nama+'</strong>':'');
  document.getElementById('tiProduk').value = '';
  document.getElementById('tiQty').value = 1;
  document.getElementById('tiKrj').innerHTML = '<div class="krj-empty">Belum ada produk</div>';
  document.getElementById('tiTotal').textContent = 'Rp 0';
  mdlOpen('mdlTambah');
}

function tiTambah() {
  var sel = document.getElementById('tiProduk');
  var pid = parseInt(sel.value);
  var qty = parseInt(document.getElementById('tiQty').value)||1;
  if (!pid) { alert('Pilih produk.'); return; }
  var p = PD[pid];
  var terpakai = TI_KRJ.reduce(function(a,k){return k.produk_id===pid?a+k.jumlah:a;},0);
  if (terpakai+qty>p.stok) { alert('Stok tidak cukup.'); return; }
  var idx = TI_KRJ.findIndex(function(k){return k.produk_id===pid;});
  if (idx>=0) { TI_KRJ[idx].jumlah+=qty; TI_KRJ[idx].subtotal=TI_KRJ[idx].jumlah*TI_KRJ[idx].harga_satuan; }
  else TI_KRJ.push({produk_id:pid,nama_produk:p.nama,harga_satuan:p.harga,jumlah:qty,subtotal:qty*p.harga,satuan:p.satuan});
  var h='';
  TI_KRJ.forEach(function(k,i){
    h+='<div class="ki"><div class="ki-info"><div class="ki-nm">'+k.nama_produk+'</div><div class="ki-sb">'+k.jumlah+' x Rp '+k.harga_satuan.toLocaleString('id-ID')+'</div></div>';
    h+='<div class="ki-tot">Rp '+k.subtotal.toLocaleString('id-ID')+'</div>';
    h+='<button type="button" class="ki-del" onclick="TI_KRJ.splice('+i+',1);tiTambah()">&#x2715;</button></div>';
  });
  document.getElementById('tiKrj').innerHTML = h||'<div class="krj-empty">Belum ada produk</div>';
  document.getElementById('tiTotal').textContent = 'Rp '+TI_KRJ.reduce(function(a,k){return a+k.subtotal;},0).toLocaleString('id-ID');
  document.getElementById('tiQty').value=1;
}

function tiSimpan() {
  if (!TI_KRJ.length) { alert('Tambahkan produk terlebih dahulu.'); return; }
  document.getElementById('tiItems').value = JSON.stringify(TI_KRJ);
  document.getElementById('fTambah').submit();
}

// ── DETAIL TRANSAKSI ────────────────────────────────────────
function lihatDetail(id) {
  document.getElementById('mdlDetailBd').innerHTML = '<div style="text-align:center;padding:2rem;color:var(--tp);">Memuat...</div>';
  document.getElementById('mdlDetailFt').innerHTML = '';
  mdlOpen('mdlDetail');
  fetch('api/get_transaksi.php?id='+id)
    .then(function(r){return r.json();})
    .then(function(d){
      if (!d.success) { document.getElementById('mdlDetailBd').innerHTML='<p style="color:red;">Gagal memuat.</p>'; return; }
      var t=d.data, items=d.items;
      var sbst=t.status_bayar||'lunas';
      var sbcls=sbst==='lunas'?'bdg-ok':(sbst==='cicilan'?'bdg-warn':'bdg-err');
      var sblbl=sbst==='belum_bayar'?'Belum Bayar':sbst.charAt(0).toUpperCase()+sbst.slice(1);
      var h='<div class="nota-box"><div class="nota-nm"><?= htmlspecialchars($nama_merek) ?></div><div class="nota-no">'+t.no_nota+'</div></div>';
      h+='<div class="drow"><span style="color:var(--tp);">Tanggal</span><span style="font-weight:500;">'+new Date(t.tanggal).toLocaleString("id-ID")+'</span></div>';
      h+='<div class="drow"><span style="color:var(--tp);">Pembeli</span><span style="font-weight:500;">'+(t.nama_pembeli||'Umum')+'</span></div>';
      h+='<div class="drow"><span style="color:var(--tp);">Metode</span><span style="font-weight:500;">'+t.metode_bayar+'</span></div>';
      h+='<div class="drow"><span style="color:var(--tp);">Status Bayar</span><span><span class="bdg '+sbcls+'">'+sblbl+'</span></span></div>';
      h+='<div style="margin:1rem 0 .5rem;font-size:11px;font-weight:500;color:var(--tp);letter-spacing:.4px;text-transform:uppercase;">Produk Dibeli</div>';
      items.forEach(function(it){
        h+='<div class="drow"><span style="color:var(--tp);">'+it.nama_produk+'<br><small>'+it.jumlah+' x Rp '+parseFloat(it.harga_satuan).toLocaleString("id-ID")+'</small></span>';
        h+='<span style="font-weight:500;">Rp '+parseFloat(it.subtotal).toLocaleString("id-ID")+'</span></div>';
      });
      h+='<div style="background:var(--cr);border-radius:8px;padding:10px 12px;margin-top:1rem;">';
      h+='<div style="display:flex;justify-content:space-between;margin-bottom:4px;"><span style="color:var(--tp);">Total</span><span style="font-size:17px;font-weight:500;">Rp '+parseFloat(t.total).toLocaleString("id-ID")+'</span></div>';
      if (parseFloat(t.sisa_bayar||0)>0) {
        h+='<div style="display:flex;justify-content:space-between;margin-bottom:3px;"><span style="color:var(--tp);">Terbayar</span><span style="color:var(--sg);font-weight:500;">Rp '+parseFloat(t.jumlah_bayar||0).toLocaleString("id-ID")+'</span></div>';
        h+='<div style="display:flex;justify-content:space-between;"><span style="color:var(--dg);">Sisa Hutang</span><span style="color:var(--dg);font-weight:500;">Rp '+parseFloat(t.sisa_bayar||0).toLocaleString("id-ID")+'</span></div>';
      }
      h+='</div>';
      document.getElementById('mdlDetailBd').innerHTML = h;
      var ft='';
      if (t.status==='selesai' && sbst!=='lunas') {
        ft+='<button type="button" class="btn btn-green btn-md" onclick="mdlClose(\'mdlDetail\');bkBayar('+t.id+',\''+t.no_nota+'\','+t.sisa_bayar+',\''+(t.nama_pembeli||'')+'\')">Catat Bayar</button>';
        ft+='<button type="button" class="btn btn-ghost btn-md" onclick="mdlClose(\'mdlDetail\');bkTambah('+t.id+',\''+t.no_nota+'\',\''+(t.nama_pembeli||'')+'\')">+ Item</button>';
      }
      document.getElementById('mdlDetailFt').innerHTML = ft;
    })
    .catch(function(){ document.getElementById('mdlDetailBd').innerHTML='<p>Gagal memuat data.</p>'; });
}
</script>
</body>
</html>