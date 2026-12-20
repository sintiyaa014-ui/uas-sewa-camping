<?php
declare(strict_types=1);
// Jalankan: php tests/test_logika.php   (tanpa database)
require __DIR__ . '/../lib/logika.php';

$gagal = 0;
function cek(string $nama, $aktual, $harapan): void
{
    global $gagal;
    $ok = $aktual === $harapan;
    echo ($ok ? "PASS  " : "FAIL  ") . $nama . "\n";
    if (!$ok) {
        $gagal++;
        echo "      harapan: " . json_encode($harapan) . "\n      aktual : " . json_encode($aktual) . "\n";
    }
}

// --- nomor HP
cek('hp +62', normalisasi_hp('+62 812-3456-7890'), '081234567890');
cek('hp 62', normalisasi_hp('6281234567890'), '081234567890');
cek('hp salah', normalisasi_hp('abc'), null);

// --- tanggal
cek('tanggal ok', tanggal_valid('2026-12-20'), true);
cek('tanggal 30 feb', tanggal_valid('2026-02-30'), false);

// --- stok: kasus dari rekaman (tenda cuma 5, pernah terima pesanan 7)
$p = [['tanggal_ambil' => '2026-12-24', 'tanggal_kembali' => '2026-12-26', 'status' => 'dipesan', 'jumlah' => 3]];
cek('sisa 2 dari 5', hitung_tersedia(5, '2026-12-25', '2026-12-27', $p, '2026-12-20'), 2);
cek('minta 7 dari 5 ditolak (sisa 5)', hitung_tersedia(5, '2026-12-28', '2026-12-30', $p, '2026-12-20'), 5);
// pesanan berurutan tidak saling mengganggu
$p2 = [
    ['tanggal_ambil' => '2026-12-24', 'tanggal_kembali' => '2026-12-25', 'status' => 'dipesan', 'jumlah' => 3],
    ['tanggal_ambil' => '2026-12-26', 'tanggal_kembali' => '2026-12-27', 'status' => 'dipesan', 'jumlah' => 3],
];
cek('puncak, bukan jumlah total', hitung_tersedia(5, '2026-12-24', '2026-12-27', $p2, '2026-12-20'), 2);
// hari yang sama dianggap bentrok (ambil sore, kembali pagi: aman dihitung bentrok)
cek('hari kembali ikut dihitung', hitung_tersedia(5, '2026-12-25', '2026-12-25', $p, '2026-12-20'), 2);
// barang yang telat belum kembali tetap menahan stok sampai hari ini
$telat = [['tanggal_ambil' => '2026-12-15', 'tanggal_kembali' => '2026-12-18', 'status' => 'diambil', 'jumlah' => 2]];
cek('telat masih dibawa', hitung_tersedia(5, '2026-12-20', '2026-12-21', $telat, '2026-12-20'), 3);
cek('telat dipesan tidak menahan', hitung_tersedia(5, '2026-12-20', '2026-12-21',
    [['tanggal_ambil' => '2026-12-15', 'tanggal_kembali' => '2026-12-18', 'status' => 'dipesan', 'jumlah' => 2]], '2026-12-20'), 5);

// --- status
cek('dipesan->batal', status_boleh_pindah('dipesan', 'batal'), true);
cek('diambil->batal ditolak', status_boleh_pindah('diambil', 'batal'), false);
cek('batal->dipesan ditolak', status_boleh_pindah('batal', 'dipesan'), false);
cek('kembali final', status_boleh_pindah('kembali', 'diambil'), false);

// --- telat
cek('telat: masih dibawa', hitung_telat(['status' => 'diambil', 'tanggal_kembali' => '2026-12-18'], '2026-12-20'), true);
cek('telat: kembali tepat waktu', hitung_telat(['status' => 'kembali', 'tanggal_kembali' => '2026-12-18', 'dikembalikan_pada' => '2026-12-18 17:00:00'], '2026-12-20'), false);
cek('telat: kembali lewat jadwal', hitung_telat(['status' => 'kembali', 'tanggal_kembali' => '2026-12-18', 'dikembalikan_pada' => '2026-12-19 09:00:00'], '2026-12-20'), true);

// --- urutan daftar harian
$rows = [
    ['id' => 1, 'status' => 'dipesan', 'tanggal_kembali' => '2026-12-22'],
    ['id' => 2, 'status' => 'diambil', 'tanggal_kembali' => '2026-12-21'],
    ['id' => 3, 'status' => 'diambil', 'tanggal_kembali' => '2026-12-19'],  // telat 1 hari
    ['id' => 4, 'status' => 'kembali', 'tanggal_kembali' => '2026-12-10'],  // tidak muncul
    ['id' => 5, 'status' => 'batal',   'tanggal_kembali' => '2026-12-10'],  // tidak muncul
    ['id' => 6, 'status' => 'diambil', 'tanggal_kembali' => '2026-12-15'],  // telat 5 hari
];
$u = urutkan_belum_kembali($rows, '2026-12-20');
cek('urutan daftar', array_column($u, 'id'), [6, 3, 2, 1]);
cek('hari terlambat', $u[0]['hari_terlambat'], 5);

// --- keluaran AI
$kat = [
    1 => ['id' => 1, 'nama' => 'Tenda 4', 'tersedia' => 2],
    5 => ['id' => 5, 'nama' => 'Kompor', 'tersedia' => 3],
];
$aman = ekstrak_json("Ini sarannya:\n```json\n{\"saran\":[{\"alat_id\":1,\"jumlah\":1,\"alasan\":\"Cukup untuk 3 orang\"}]}\n```");
cek('ekstrak json berpagar', is_array($aman), true);
$h = validasi_saran_ai([
    'saran' => [
        ['alat_id' => 1, 'jumlah' => 9, 'alasan' => 'Tenda untuk 3 orang'],
        ['alat_id' => 5, 'jumlah' => 1, 'alasan' => 'Jalur ini aman untuk pemula'],
        ['alat_id' => 99, 'jumlah' => 1, 'alasan' => 'alat fiktif'],
        ['alat_id' => 5, 'jumlah' => 0],
    ],
], $kat);
cek('alat fiktif dibuang, jumlah dibatasi', array_map(fn($s) => [$s['alat_id'], $s['jumlah']], $h['saran']), [[1, 2], [5, 1]]);
cek('alasan soal keamanan dikosongkan', $h['saran'][1]['alasan'], '');
cek('alasan wajar dipertahankan', $h['saran'][0]['alasan'], 'Tenda untuk 3 orang');
cek('sampah -> kosong', validasi_saran_ai(ekstrak_json('maaf saya tidak bisa'), $kat)['saran'], []);
cek('json tanpa saran -> kosong', validasi_saran_ai(['x' => 1], $kat)['saran'], []);

echo $gagal === 0 ? "\nSemua tes lulus.\n" : "\n$gagal tes gagal.\n";
exit($gagal === 0 ? 0 : 1);
