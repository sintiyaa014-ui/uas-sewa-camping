<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

mulai(['GET']);
$pdo = db();

// Riwayat satu penyewa, dicari lewat nomor HP.
$hp = normalisasi_hp(is_string($_GET['no_hp'] ?? null) ? $_GET['no_hp'] : '');
if ($hp === null) {
    throw new ApiError(422, 'Nomor HP tidak valid (contoh: 081234567890).');
}

$st = $pdo->prepare('SELECT id, nama, no_hp FROM penyewa WHERE no_hp = ?');
$st->execute([$hp]);
$p = $st->fetch();
if (!$p) {
    throw new ApiError(404, 'Belum ada penyewa dengan nomor itu.');
}

$st = $pdo->prepare(SQL_SEWA . ' WHERE s.penyewa_id = ? ORDER BY s.tanggal_ambil DESC, s.id DESC');
$st->execute([(int) $p['id']]);
$rows = $st->fetchAll();
$items = item_per_sewa($pdo, array_map(fn($r) => (int) $r['id'], $rows));

$riwayat = [];
$telat = 0;
$batal = 0;
foreach ($rows as $r) {
    $b = bentuk_sewa($r, $items[(int) $r['id']] ?? [], hari_ini());
    $b['pernah_telat'] = hitung_telat($r, hari_ini());
    $telat += $b['pernah_telat'] ? 1 : 0;
    $batal += $r['status'] === 'batal' ? 1 : 0;
    $riwayat[] = $b;
}

ok([
    'penyewa' => ['id' => (int) $p['id'], 'nama' => $p['nama'], 'no_hp' => $p['no_hp']],
    'ringkasan' => [
        'total_sewa' => count($riwayat),
        'kali_telat' => $telat,
        'kali_batal' => $batal,
    ],
    'riwayat' => $riwayat,
]);
