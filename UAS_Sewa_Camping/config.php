<?php
declare(strict_types=1);

/*
 * Konfigurasi dasar. Rahasia (API key AI, password DB) JANGAN ditulis di sini.
 * Isi di config.local.php (sudah masuk .gitignore) atau lewat environment variable.
 */
$config = [
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'sewa_camping',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ],
    'ai' => [
        'url'     => 'https://omni.ib-center.com/v1/chat/completions',
        'key'     => getenv('OMNIROUTE_API_KEY') ?: '',
        'model'   => getenv('OMNIROUTE_MODEL') ?: '',
        'timeout' => 25,
    ],
];

$lokal = __DIR__ . '/config.local.php';
if (is_file($lokal)) {
    $config = array_replace_recursive($config, require $lokal);
}

return $config;
