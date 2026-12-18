<?php
$config = [
    'db' => [
        'host'    => getenv('UNIHUB_DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('UNIHUB_DB_PORT') ?: '3306',
        'name'    => getenv('UNIHUB_DB_NAME') ?: 'unihub',
        'user'    => getenv('UNIHUB_DB_USER') ?: 'root',
        'pass'    => getenv('UNIHUB_DB_PASS') !== false ? getenv('UNIHUB_DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
    'debug'       => (bool) getenv('UNIHUB_DEBUG'),
    'upload_dir'  => __DIR__ . '/../uploads/avatars',
    'max_upload'  => 2 * 1024 * 1024,
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
