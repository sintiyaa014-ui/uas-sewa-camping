<?php
declare(strict_types=1);

/*
 * Logika murni (tanpa database, tanpa session) supaya mudah diuji
 * dan mudah dijelaskan saat tanya jawab.
 */

const JENIS_ALAT = ['tenda', 'tas', 'kompor', 'lainnya'];
const SATUAN_KAPASITAS = ['tenda' => 'orang', 'tas' => 'liter'];
const MAKS_HARI_SEWA = 60;

/** Nomor HP dibuat seragam: 0812..., supaya pencarian riwayat konsisten. */
function normalisasi_hp(string $hp): ?string
{
    $hp = preg_replace('/[\s\-().]/', '', trim($hp)) ?? '';
    if (str_starts_with($hp, '+62')) {
        $hp = '0' . substr($hp, 3);
    } elseif (str_starts_with($hp, '62')) {
        $hp = '0' . substr($hp, 2);
    }
    return preg_match('/^0[0-9]{8,13}$/', $hp) === 1 ? $hp : null;
}

function tanggal_valid(string $t): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $t);
    return $d !== false && $d->format('Y-m-d') === $t;
}

/** Semua tanggal dari $ambil sampai $kembali (keduanya ikut dihitung). */
function daftar_hari(string $ambil, string $kembali): array
{
    $hari = [];
    $d = new DateTimeImmutable($ambil);
    $akhir = new DateTimeImmutable($kembali);
    while ($d <= $akhir && count($hari) <= 366) {
        $hari[] = $d->format('Y-m-d');
        $d = $d->modify('+1 day');
    }
    return $hari;
}

/**
 * Pemakaian tertinggi sebuah alat pada rentang tanggal.
 * $pemakaian: baris sewa lain (status dipesan/diambil) untuk alat tersebut:
 *   ['tanggal_ambil','tanggal_kembali','status','jumlah']
 * Barang berstatus 'diambil' yang sudah lewat tanggal kembali TETAP dianggap
 * dibawa orang (belum kembali), jadi masa pakainya diperpanjang sampai hari ini.
 */
function puncak_pemakaian(string $ambil, string $kembali, array $pemakaian, string $hari_ini): int
{
    $maks = 0;
    foreach (daftar_hari($ambil, $kembali) as $h) {
        $pakai = 0;
        foreach ($pemakaian as $p) {
            $akhir = $p['tanggal_kembali'];
            if ($p['status'] === 'diambil' && $akhir < $hari_ini) {
                $akhir = $hari_ini;
            }
            if ($p['tanggal_ambil'] <= $h && $h <= $akhir) {
                $pakai += (int) $p['jumlah'];
            }
        }
        $maks = max($maks, $pakai);
    }
    return $maks;
}

function hitung_tersedia(int $total, string $ambil, string $kembali, array $pemakaian, string $hari_ini): int
{
    return max(0, $total - puncak_pemakaian($ambil, $kembali, $pemakaian, $hari_ini));
}

/** Perpindahan status yang diizinkan. Batal TIDAK menghapus data. */
function status_boleh_pindah(string $dari, string $ke): bool
{
    $boleh = [
        'dipesan' => ['diambil', 'batal'],
        'diambil' => ['kembali'],
        'kembali' => [],
        'batal'   => [],
    ];
    return in_array($ke, $boleh[$dari] ?? [], true);
}

/** Pernah/sedang telat: sudah kembali tapi lewat jadwal, atau masih dibawa lewat jadwal. */
function hitung_telat(array $sewa, string $hari_ini): bool
{
    if ($sewa['status'] === 'diambil') {
        return $sewa['tanggal_kembali'] < $hari_ini;
    }
    if ($sewa['status'] === 'kembali' && !empty($sewa['dikembalikan_pada'])) {
        return substr((string) $sewa['dikembalikan_pada'], 0, 10) > $sewa['tanggal_kembali'];
    }
    return false;
}

/**
 * Daftar harian "belum kembali": yang terlambat paling atas (yang paling lama
 * telat di atas), sisanya urut tanggal kembali terdekat.
 * Status kembali / batal tidak ikut.
 */
function urutkan_belum_kembali(array $rows, string $hari_ini): array
{
    $hasil = [];
    foreach ($rows as $r) {
        if (!in_array($r['status'], ['dipesan', 'diambil'], true)) {
            continue;
        }
        $r['terlambat'] = $r['status'] === 'diambil' && $r['tanggal_kembali'] < $hari_ini;
        $r['hari_terlambat'] = $r['terlambat']
            ? (int) (new DateTimeImmutable($r['tanggal_kembali']))->diff(new DateTimeImmutable($hari_ini))->days
            : 0;
        $hasil[] = $r;
    }
    usort($hasil, function ($a, $b) {
        if ($a['terlambat'] !== $b['terlambat']) {
            return $a['terlambat'] ? -1 : 1;
        }
        $c = strcmp($a['tanggal_kembali'], $b['tanggal_kembali']);
        return $c !== 0 ? $c : ($a['id'] <=> $b['id']);
    });
    return $hasil;
}

/** Ambil objek JSON dari teks balasan AI (boleh dibungkus ```json ... ```). */
function ekstrak_json(string $teks): ?array
{
    $teks = trim($teks);
    $teks = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $teks) ?? $teks;
    $a = strpos($teks, '{');
    $b = strrpos($teks, '}');
    if ($a === false || $b === false || $b <= $a) {
        return null;
    }
    $data = json_decode(substr($teks, $a, $b - $a + 1), true);
    return is_array($data) ? $data : null;
}

/**
 * Pemeriksaan keluaran AI SEBELUM dikirim ke petugas.
 * - hanya alat yang ada di katalog (alat kita sendiri, masih tersedia pada tanggalnya)
 * - jumlah bilangan bulat >= 1 dan tidak melebihi yang tersedia
 * - alasan dibersihkan; kalimat soal keamanan jalur dibuang (itu urusan pemandu)
 *
 * $katalog: [alat_id => ['id','nama','tersedia', ...]]
 * @return array{saran: array, catatan: array}
 */
function validasi_saran_ai(?array $parsed, array $katalog): array
{
    $saran = [];
    $catatan = [];
    $daftar = is_array($parsed['saran'] ?? null) ? $parsed['saran'] : [];

    foreach (array_slice($daftar, 0, 20) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = $item['alat_id'] ?? null;
        $jml = $item['jumlah'] ?? null;
        if (is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }
        if (is_string($jml) && ctype_digit($jml)) {
            $jml = (int) $jml;
        }
        if (!is_int($id) || !isset($katalog[$id])) {
            $catatan[] = 'Satu usulan AI dibuang karena alatnya tidak ada di daftar kita.';
            continue;
        }
        if (!is_int($jml) || $jml < 1) {
            $catatan[] = 'Usulan ' . $katalog[$id]['nama'] . ' dibuang karena jumlahnya tidak valid.';
            continue;
        }
        $saran[$id] = ($saran[$id] ?? 0) + $jml;
    }

    $hasil = [];
    foreach ($saran as $id => $jml) {
        $maks = (int) $katalog[$id]['tersedia'];
        if ($jml > $maks) {
            $catatan[] = $katalog[$id]['nama'] . ': jumlah dikurangi dari ' . $jml . ' menjadi ' . $maks . ' (stok tersedia).';
            $jml = $maks;
        }
        if ($jml < 1) {
            continue;
        }
        $alasan = '';
        foreach ($daftar as $item) {
            if (is_array($item) && (int) ($item['alat_id'] ?? 0) === $id && is_string($item['alasan'] ?? null)) {
                $alasan = bersihkan_alasan($item['alasan']);
                break;
            }
        }
        $hasil[] = ['alat_id' => $id, 'nama' => $katalog[$id]['nama'], 'jumlah' => $jml, 'alasan' => $alasan];
        if (count($hasil) >= 10) {
            break;
        }
    }
    return ['saran' => $hasil, 'catatan' => array_values(array_unique($catatan))];
}

function bersihkan_alasan(string $s): string
{
    $s = trim(preg_replace('/\s+/', ' ', strip_tags($s)) ?? '');
    $s = mb_substr($s, 0, 150);
    // AI dilarang menilai keamanan jalur/cuaca; kalau menyinggung, alasan dikosongkan.
    if (preg_match('/\b(tidak\s+aman|aman|bahaya|berbahaya|rawan|longsor|jalur|rute)\b/iu', $s)) {
        return '';
    }
    return $s;
}
