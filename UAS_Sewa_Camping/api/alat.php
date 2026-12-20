<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

$m = mulai(['GET', 'POST', 'PUT']);
$pdo = db();

/** Validasi isian alat (dipakai POST dan PUT). */
function isian_alat(array $in): array
{
    $nama = teks($in, 'nama', 2, 80, 'Nama alat');
    $jenis = $in['jenis'] ?? null;
    if (!is_string($jenis) || !in_array($jenis, JENIS_ALAT, true)) {
        throw new ApiError(422, 'Jenis harus salah satu dari: ' . implode(', ', JENIS_ALAT) . '.', ['jenis' => 'tidak valid']);
    }
    $jumlah = angka($in, 'jumlah', 0, 1000, 'Jumlah');
    $kapasitas = null;
    if (isset(SATUAN_KAPASITAS[$jenis])) {
        $kapasitas = angka($in, 'kapasitas', 1, 500, 'Kapasitas (' . SATUAN_KAPASITAS[$jenis] . ')');
    } elseif (($in['kapasitas'] ?? null) !== null && ($in['kapasitas'] ?? '') !== '') {
        $kapasitas = angka($in, 'kapasitas', 1, 500, 'Kapasitas');
    }
    return [$nama, $jenis, $jumlah, $kapasitas];
}

if ($m === 'GET') {
    $sql = 'SELECT * FROM alat' . (isset($_GET['semua']) ? '' : ' WHERE aktif = 1') . ' ORDER BY jenis, nama';
    $rows = $pdo->query($sql)->fetchAll();
    $hasil = array_map('bentuk_alat', $rows);

    // Jika tanggal diberikan, tampilkan jumlah yang MASIH TERSEDIA pada rentang itu.
    $ada_ambil = isset($_GET['tanggal_ambil']);
    $ada_kembali = isset($_GET['tanggal_kembali']);
    if ($ada_ambil || $ada_kembali) {
        $ambil = tanggal($_GET, 'tanggal_ambil', 'Tanggal ambil');
        $kembali = tanggal($_GET, 'tanggal_kembali', 'Tanggal kembali');
        rentang($ambil, $kembali);
        $peta = pemakaian_per_alat($pdo, array_column($hasil, 'id'), $ambil, $kembali);
        foreach ($hasil as &$a) {
            $a['tersedia'] = hitung_tersedia($a['jumlah'], $ambil, $kembali, $peta[$a['id']] ?? [], hari_ini());
        }
        unset($a);
    }
    ok($hasil);
}

if ($m === 'POST') {
    [$nama, $jenis, $jumlah, $kapasitas] = isian_alat(body());
    $st = $pdo->prepare('INSERT INTO alat (nama, jenis, jumlah, kapasitas) VALUES (?,?,?,?)');
    $st->execute([$nama, $jenis, $jumlah, $kapasitas]);
    $baru = $pdo->prepare('SELECT * FROM alat WHERE id = ?');
    $baru->execute([(int) $pdo->lastInsertId()]);
    ok(bentuk_alat($baru->fetch()), 201);
}

// PUT ?id=  : ubah data alat (termasuk menonaktifkan, bukan menghapus)
$id = param_id();
$in = body();
[$nama, $jenis, $jumlah, $kapasitas] = isian_alat($in);
$aktif = array_key_exists('aktif', $in) ? (int) filter_var($in['aktif'], FILTER_VALIDATE_BOOLEAN) : 1;

$pdo->beginTransaction();
try {
    $st = $pdo->prepare('SELECT * FROM alat WHERE id = ? FOR UPDATE');
    $st->execute([$id]);
    if (!$st->fetch()) {
        throw new ApiError(404, 'Alat tidak ditemukan.');
    }

    // Jumlah tidak boleh diturunkan di bawah yang sudah dipesan/dibawa orang.
    $sampai = (new DateTimeImmutable(hari_ini()))->modify('+' . (MAKS_HARI_SEWA * 3) . ' days')->format('Y-m-d');
    $peta = pemakaian_per_alat($pdo, [$id], hari_ini(), $sampai);
    $puncak = puncak_pemakaian(hari_ini(), $sampai, $peta[$id] ?? [], hari_ini());
    if ($jumlah < $puncak) {
        throw new ApiError(409, "Jumlah tidak bisa kurang dari $puncak karena sebanyak itu sudah dipesan/dibawa penyewa.", ['dipakai' => $puncak]);
    }

    $pdo->prepare('UPDATE alat SET nama=?, jenis=?, jumlah=?, kapasitas=?, aktif=? WHERE id=?')
        ->execute([$nama, $jenis, $jumlah, $kapasitas, $aktif, $id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$st = $pdo->prepare('SELECT * FROM alat WHERE id = ?');
$st->execute([$id]);
ok(bentuk_alat($st->fetch()));
