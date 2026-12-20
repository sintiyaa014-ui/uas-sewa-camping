<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

mulai(['GET']);
$pdo = db();

// Daftar harian: sewa yang belum kembali (dipesan / diambil). Kembali & batal tidak muncul.
$rows = $pdo->query(SQL_SEWA . " WHERE s.status IN ('dipesan','diambil')")->fetchAll();
$urut = urutkan_belum_kembali($rows, hari_ini());
$items = item_per_sewa($pdo, array_map(fn($r) => (int) $r['id'], $urut));

$hasil = [];
foreach ($urut as $r) {
    $b = bentuk_sewa($r, $items[(int) $r['id']] ?? [], hari_ini());
    $b['hari_terlambat'] = $r['hari_terlambat'];
    $hasil[] = $b;
}
ok([
    'hari_ini'  => hari_ini(),
    'terlambat' => count(array_filter($hasil, fn($x) => $x['terlambat'])),
    'daftar'    => $hasil,
]);
