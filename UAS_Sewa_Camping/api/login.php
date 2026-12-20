<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

$m = mulai(['GET', 'POST'], false);

// GET: siapa yang sedang masuk? (dipakai frontend saat halaman dibuka)
if ($m === 'GET') {
    if (empty($_SESSION['uid'])) {
        throw new ApiError(401, 'Belum masuk.');
    }
    ok(['id' => $_SESSION['uid'], 'nama' => $_SESSION['nama']]);
}

// POST: masuk dengan username + kata sandi.
$in = body();
$username = teks($in, 'username', 1, 30, 'Nama pengguna');
$password = $in['password'] ?? null;
if (!is_string($password) || $password === '' || strlen($password) > 100) {
    throw new ApiError(422, 'Kata sandi wajib diisi.');
}

// Batasi tebak-tebakan: 5 kali salah, tunggu 60 detik.
if (($_SESSION['gagal'] ?? 0) >= 5 && time() < ($_SESSION['kunci_sampai'] ?? 0)) {
    throw new ApiError(429, 'Terlalu banyak percobaan. Tunggu semenit lalu coba lagi.');
}

$st = db()->prepare('SELECT id, nama, password_hash FROM pengguna WHERE username = ?');
$st->execute([$username]);
$u = $st->fetch();

if (!$u || !password_verify($password, $u['password_hash'])) {
    $_SESSION['gagal'] = ($_SESSION['gagal'] ?? 0) + 1;
    if ($_SESSION['gagal'] >= 5) {
        $_SESSION['kunci_sampai'] = time() + 60;
        $_SESSION['gagal'] = 5;
    }
    usleep(300000);
    throw new ApiError(401, 'Nama pengguna atau kata sandi salah.');
}

session_regenerate_id(true);
$_SESSION = ['uid' => (int) $u['id'], 'nama' => $u['nama']];
ok(['id' => (int) $u['id'], 'nama' => $u['nama']]);
