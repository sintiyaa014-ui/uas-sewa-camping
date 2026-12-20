<?php
// Salin menjadi config.local.php. Jangan pernah mengisi API key di file yang di-commit.
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'sewa_camping',
        'user' => 'root',
        'pass' => '',
    ],
    'ai' => [
        'key' => '',
        'model' => '',
    ],
];
