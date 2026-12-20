<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';

mulai(['POST'], false);
$_SESSION = [];
session_destroy();
ok(['pesan' => 'Sudah keluar.']);
