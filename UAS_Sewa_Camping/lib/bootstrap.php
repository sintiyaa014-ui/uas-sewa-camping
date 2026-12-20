<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/logika.php';

class ApiError extends Exception
{
    public function __construct(public int $status, string $pesan, public array $detail = [])
    {
        parent::__construct($pesan);
    }
}

function cfg(): array
{
    static $c;
    return $c ??= require __DIR__ . '/../config.php';
}

function hari_ini(): string
{
    return date('Y-m-d');
}

function db(): PDO
{
    static $pdo;
    if ($pdo === null) {
        $c = cfg()['db'];
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ok($data = null, int $status = 200): never
{
    json_out(['ok' => true, 'data' => $data], $status);
}

set_exception_handler(function (Throwable $e) {
    if ($e instanceof ApiError) {
        json_out(['ok' => false, 'pesan' => $e->getMessage(), 'detail' => $e->detail], $e->status);
    }
    // Detail teknis hanya ke log server, tidak pernah ke penyewa/petugas.
    error_log('[sewa-camping] ' . get_class($e) . ': ' . $e->getMessage());
    json_out(['ok' => false, 'pesan' => 'Terjadi kesalahan di server. Coba lagi.'], 500);
});

/** Awal setiap endpoint: sesi, metode yang diizinkan, dan (opsional) wajib login. */
function mulai(array $metode_boleh, bool $wajib_login = true): string
{
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();

    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $metode_boleh, true)) {
        header('Allow: ' . implode(', ', $metode_boleh));
        throw new ApiError(405, 'Metode ' . $m . ' tidak didukung di alamat ini.');
    }
    // Perlindungan CSRF sederhana: permintaan yang mengubah data harus berupa JSON.
    if ($m !== 'GET' && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
        throw new ApiError(415, 'Gunakan Content-Type: application/json.');
    }
    if ($wajib_login && empty($_SESSION['uid'])) {
        throw new ApiError(401, 'Silakan masuk dulu.');
    }
    return $m;
}

function body(): array
{
    $mentah = file_get_contents('php://input') ?: '';
    if (trim($mentah) === '') {
        return [];
    }
    $data = json_decode($mentah, true);
    if (!is_array($data)) {
        throw new ApiError(400, 'Isi permintaan bukan JSON yang valid.');
    }
    return $data;
}

function param_id(): int
{
    $id = $_GET['id'] ?? '';
    if (!is_string($id) || !ctype_digit($id) || (int) $id < 1) {
        throw new ApiError(422, 'Parameter id wajib berupa angka.');
    }
    return (int) $id;
}

/** Ambil string wajib dengan batas panjang. */
function teks(array $in, string $k, int $min, int $maks, string $label): string
{
    $v = $in[$k] ?? null;
    if (!is_string($v)) {
        throw new ApiError(422, "$label wajib diisi.", [$k => 'wajib']);
    }
    $v = trim(preg_replace('/\s+/', ' ', $v) ?? '');
    $len = mb_strlen($v);
    if ($len < $min || $len > $maks) {
        throw new ApiError(422, "$label harus $min-$maks karakter.", [$k => 'panjang tidak sesuai']);
    }
    return $v;
}

function angka(array $in, string $k, int $min, int $maks, string $label): int
{
    $v = $in[$k] ?? null;
    if (is_string($v) && preg_match('/^\d+$/', $v)) {
        $v = (int) $v;
    }
    if (!is_int($v) || $v < $min || $v > $maks) {
        throw new ApiError(422, "$label harus bilangan bulat $min-$maks.", [$k => 'tidak valid']);
    }
    return $v;
}

function tanggal(array $in, string $k, string $label): string
{
    $v = $in[$k] ?? null;
    if (!is_string($v) || !tanggal_valid($v)) {
        throw new ApiError(422, "$label harus berformat YYYY-MM-DD.", [$k => 'tanggal tidak valid']);
    }
    return $v;
}

/** Validasi pasangan tanggal sewa. */
function rentang(string $ambil, string $kembali): void
{
    if ($kembali < $ambil) {
        throw new ApiError(422, 'Tanggal kembali tidak boleh sebelum tanggal ambil.');
    }
    $selisih = (new DateTimeImmutable($ambil))->diff(new DateTimeImmutable($kembali))->days;
    if ($selisih + 1 > MAKS_HARI_SEWA) {
        throw new ApiError(422, 'Lama sewa maksimal ' . MAKS_HARI_SEWA . ' hari.');
    }
}

function satuan_kapasitas(string $jenis): ?string
{
    return SATUAN_KAPASITAS[$jenis] ?? null;
}

function bentuk_alat(array $a): array
{
    return [
        'id'        => (int) $a['id'],
        'nama'      => $a['nama'],
        'jenis'     => $a['jenis'],
        'jumlah'    => (int) $a['jumlah'],
        'kapasitas' => $a['kapasitas'] === null ? null : (int) $a['kapasitas'],
        'satuan'    => satuan_kapasitas($a['jenis']),
        'aktif'     => (bool) $a['aktif'],
    ];
}

/** Baris sewa aktif (dipesan/diambil) yang beririsan dengan rentang, per alat. */
function pemakaian_per_alat(PDO $pdo, array $alat_ids, string $ambil, string $kembali): array
{
    if (!$alat_ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($alat_ids), '?'));
    $sql = "SELECT si.alat_id, si.jumlah, s.status, s.tanggal_ambil, s.tanggal_kembali
              FROM sewa_item si
              JOIN sewa s ON s.id = si.sewa_id
             WHERE si.alat_id IN ($in)
               AND s.status IN ('dipesan','diambil')
               AND s.tanggal_ambil <= ?
               AND (CASE WHEN s.status = 'diambil' AND s.tanggal_kembali < ?
                         THEN ? ELSE s.tanggal_kembali END) >= ?";
    $st = $pdo->prepare($sql);
    $st->execute([...$alat_ids, $kembali, hari_ini(), hari_ini(), $ambil]);
    $peta = array_fill_keys($alat_ids, []);
    foreach ($st->fetchAll() as $r) {
        $peta[(int) $r['alat_id']][] = $r;
    }
    return $peta;
}

/** Item-item untuk beberapa sewa sekaligus: [sewa_id => [item,...]]. */
function item_per_sewa(PDO $pdo, array $sewa_ids): array
{
    if (!$sewa_ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($sewa_ids), '?'));
    $st = $pdo->prepare("SELECT si.sewa_id, si.alat_id, si.jumlah, a.nama, a.jenis
                           FROM sewa_item si JOIN alat a ON a.id = si.alat_id
                          WHERE si.sewa_id IN ($in) ORDER BY a.nama");
    $st->execute($sewa_ids);
    $peta = [];
    foreach ($st->fetchAll() as $r) {
        $peta[(int) $r['sewa_id']][] = [
            'alat_id' => (int) $r['alat_id'],
            'nama'    => $r['nama'],
            'jenis'   => $r['jenis'],
            'jumlah'  => (int) $r['jumlah'],
        ];
    }
    return $peta;
}

function bentuk_sewa(array $r, array $items, string $hari_ini): array
{
    return [
        'id'                => (int) $r['id'],
        'penyewa_id'        => (int) $r['penyewa_id'],
        'nama_penyewa'      => $r['nama_penyewa'],
        'no_hp'             => $r['no_hp'],
        'tanggal_ambil'     => $r['tanggal_ambil'],
        'tanggal_kembali'   => $r['tanggal_kembali'],
        'status'            => $r['status'],
        'catatan'           => $r['catatan'],
        'dikembalikan_pada' => $r['dikembalikan_pada'],
        'terlambat'         => hitung_telat($r, $hari_ini) && $r['status'] === 'diambil',
        'items'             => $items,
    ];
}

const SQL_SEWA = "SELECT s.*, p.nama AS nama_penyewa, p.no_hp
                    FROM sewa s JOIN penyewa p ON p.id = s.penyewa_id";
