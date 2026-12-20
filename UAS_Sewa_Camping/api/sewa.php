<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

$m = mulai(['GET', 'POST', 'PATCH']);
$pdo = db();

function ambil_sewa_lengkap(PDO $pdo, int $id): array
{
    $st = $pdo->prepare(SQL_SEWA . ' WHERE s.id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        throw new ApiError(404, 'Data sewa tidak ditemukan.');
    }
    return bentuk_sewa($r, item_per_sewa($pdo, [$id])[$id] ?? [], hari_ini());
}

if ($m === 'GET') {
    if (isset($_GET['id'])) {
        ok(ambil_sewa_lengkap($pdo, param_id()));
    }
    $sql = SQL_SEWA;
    $args = [];
    if (isset($_GET['status'])) {
        if (!in_array($_GET['status'], ['dipesan', 'diambil', 'kembali', 'batal'], true)) {
            throw new ApiError(422, 'Status tidak dikenal.');
        }
        $sql .= ' WHERE s.status = ?';
        $args[] = $_GET['status'];
    }
    $st = $pdo->prepare($sql . ' ORDER BY s.id DESC LIMIT 100');
    $st->execute($args);
    $rows = $st->fetchAll();
    $items = item_per_sewa($pdo, array_map(fn($r) => (int) $r['id'], $rows));
    ok(array_map(fn($r) => bentuk_sewa($r, $items[(int) $r['id']] ?? [], hari_ini()), $rows));
}

if ($m === 'PATCH') {
    // Ubah status: dipesan -> diambil | batal ; diambil -> kembali. Tidak ada penghapusan.
    $id = param_id();
    $ke = body()['status'] ?? null;
    if (!is_string($ke) || !in_array($ke, ['diambil', 'kembali', 'batal'], true)) {
        throw new ApiError(422, 'Status baru harus diambil, kembali, atau batal.');
    }
    $st = $pdo->prepare('SELECT status FROM sewa WHERE id = ?');
    $st->execute([$id]);
    $lama = $st->fetchColumn();
    if ($lama === false) {
        throw new ApiError(404, 'Data sewa tidak ditemukan.');
    }
    if (!status_boleh_pindah($lama, $ke)) {
        throw new ApiError(409, "Status '$lama' tidak bisa diubah menjadi '$ke'.");
    }
    $kembali_pada = $ke === 'kembali' ? date('Y-m-d H:i:s') : null;
    // WHERE status = lama: kalau petugas lain sudah mengubahnya lebih dulu, update ini tidak berlaku.
    $up = $pdo->prepare('UPDATE sewa SET status = ?, dikembalikan_pada = COALESCE(?, dikembalikan_pada)
                          WHERE id = ? AND status = ?');
    $up->execute([$ke, $kembali_pada, $id, $lama]);
    if ($up->rowCount() === 0) {
        throw new ApiError(409, 'Status sewa ini baru saja diubah petugas lain. Muat ulang daftar.');
    }
    ok(ambil_sewa_lengkap($pdo, $id));
}

// ---- POST: sewa baru -------------------------------------------------------
$in = body();
$nama = teks($in, 'nama_penyewa', 2, 80, 'Nama penyewa');
$hp = normalisasi_hp(is_string($in['no_hp'] ?? null) ? $in['no_hp'] : '');
if ($hp === null) {
    throw new ApiError(422, 'Nomor HP tidak valid (contoh: 081234567890).', ['no_hp' => 'tidak valid']);
}
$ambil = tanggal($in, 'tanggal_ambil', 'Tanggal ambil');
$kembali = tanggal($in, 'tanggal_kembali', 'Tanggal kembali');
rentang($ambil, $kembali);

$catatan = null;
if (isset($in['catatan']) && $in['catatan'] !== '') {
    $catatan = teks($in, 'catatan', 1, 255, 'Catatan');
}
$dari_ai = !empty($in['dari_ai']) ? 1 : 0;

$items = $in['items'] ?? null;
if (!is_array($items) || count($items) < 1 || count($items) > 20) {
    throw new ApiError(422, 'Pilih minimal satu alat (maksimal 20 jenis).', ['items' => 'kosong']);
}
$diminta = [];
foreach ($items as $it) {
    if (!is_array($it)) {
        throw new ApiError(422, 'Format items tidak valid.');
    }
    $alat_id = angka($it, 'alat_id', 1, PHP_INT_MAX, 'Alat');
    $jml = angka($it, 'jumlah', 1, 1000, 'Jumlah alat');
    if (isset($diminta[$alat_id])) {
        throw new ApiError(422, 'Alat yang sama muncul dua kali. Gabungkan jumlahnya.');
    }
    $diminta[$alat_id] = $jml;
}
ksort($diminta); // urutan kunci tetap -> tidak saling kunci (deadlock) antar petugas

$pdo->beginTransaction();
try {
    // Kunci baris alat. Petugas lain yang memesan alat sama menunggu di sini,
    // sehingga dua orang tidak bisa sama-sama "melihat sisa 1" lalu keduanya berhasil.
    $ids = array_keys($diminta);
    $in_sql = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM alat WHERE id IN ($in_sql) AND aktif = 1 ORDER BY id FOR UPDATE");
    $st->execute($ids);
    $alat = [];
    foreach ($st->fetchAll() as $a) {
        $alat[(int) $a['id']] = $a;
    }
    foreach ($ids as $id) {
        if (!isset($alat[$id])) {
            throw new ApiError(422, "Alat dengan id $id tidak ada atau sudah tidak aktif.");
        }
    }

    $peta = pemakaian_per_alat($pdo, $ids, $ambil, $kembali);
    $bentrok = [];
    foreach ($diminta as $id => $jml) {
        $sisa = hitung_tersedia((int) $alat[$id]['jumlah'], $ambil, $kembali, $peta[$id] ?? [], hari_ini());
        if ($jml > $sisa) {
            $bentrok[] = ['alat_id' => $id, 'nama' => $alat[$id]['nama'], 'diminta' => $jml, 'tersedia' => $sisa];
        }
    }
    if ($bentrok) {
        $teks_bentrok = implode('; ', array_map(
            fn($b) => "{$b['nama']}: diminta {$b['diminta']}, tersedia {$b['tersedia']}",
            $bentrok
        ));
        throw new ApiError(409, "Stok tidak cukup pada tanggal tersebut ($teks_bentrok).", ['bentrok' => $bentrok]);
    }

    // Penyewa dikenali dari nomor HP (satu orang = satu baris riwayat).
    $st = $pdo->prepare('SELECT id FROM penyewa WHERE no_hp = ? FOR UPDATE');
    $st->execute([$hp]);
    $penyewa_id = $st->fetchColumn();
    if ($penyewa_id === false) {
        $pdo->prepare('INSERT INTO penyewa (nama, no_hp) VALUES (?, ?)')->execute([$nama, $hp]);
        $penyewa_id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare('UPDATE penyewa SET nama = ? WHERE id = ?')->execute([$nama, $penyewa_id]);
    }

    $pdo->prepare("INSERT INTO sewa (penyewa_id, tanggal_ambil, tanggal_kembali, status, catatan, dari_ai, dibuat_oleh)
                   VALUES (?, ?, ?, 'dipesan', ?, ?, ?)")
        ->execute([$penyewa_id, $ambil, $kembali, $catatan, $dari_ai, $_SESSION['uid']]);
    $sewa_id = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare('INSERT INTO sewa_item (sewa_id, alat_id, jumlah) VALUES (?, ?, ?)');
    foreach ($diminta as $id => $jml) {
        $ins->execute([$sewa_id, $id, $jml]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

ok(ambil_sewa_lengkap($pdo, $sewa_id), 201);
