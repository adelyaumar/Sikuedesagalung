<?php
// api/merek.php
// Endpoint: GET /api/merek.php
// Mengembalikan daftar semua merek yang sudah terverifikasi

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/database.php';

// Palet warna avatar — bergantian berdasarkan urutan
$palet = [
    ['bg' => '#FAEEDA', 'fg' => '#633806'],
    ['bg' => '#E1F5EE', 'fg' => '#085041'],
    ['bg' => '#EEEDFE', 'fg' => '#3C3489'],
    ['bg' => '#FAECE7', 'fg' => '#712B13'],
    ['bg' => '#EAF3DE', 'fg' => '#27500A'],
    ['bg' => '#E6F1FB', 'fg' => '#0C447C'],
    ['bg' => '#FBEAF0', 'fg' => '#72243E'],
    ['bg' => '#F1EFE8', 'fg' => '#444441'],
];

try {
    $db   = getDB();
    $stmt = $db->query('
        SELECT id, nama_merek, kota
        FROM pelaku_usaha
        WHERE is_verified = 1
        ORDER BY nama_merek ASC
    ');

    $list = [];
    $i    = 0;

    while ($row = $stmt->fetch()) {
        $kata    = explode(' ', trim($row['nama_merek']));
        $inisial = strtoupper(
            count($kata) >= 2
                ? substr($kata[0], 0, 1) . substr($kata[1], 0, 1)
                : substr($kata[0], 0, 2)
        );

        $warna  = $palet[$i % count($palet)];
        $list[] = [
            'id'         => (int) $row['id'],
            'nama_merek' => $row['nama_merek'],
            'kota'       => $row['kota'],
            'inisial'    => $inisial,
            'bg'         => $warna['bg'],
            'fg'         => $warna['fg'],
        ];
        $i++;
    }

    echo json_encode(['success' => true, 'data' => $list]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memuat daftar merek.']);
    error_log('[SiKue Merek] ' . $e->getMessage());
}
