<?php
/**
 * Application configuration.
 * Values can be overridden with environment variables, or by creating
 * backend/config/config.local.php that returns an array (see README).
 *
 * MAMP (macOS) default MySQL credentials are root / root, XAMPP uses root / (empty).
 */
$config = [
    'db' => [
        'host'    => getenv('UNIHUB_DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('UNIHUB_DB_PORT') ?: '3306',
        'name'    => getenv('UNIHUB_DB_NAME') ?: 'unihub',
        'user'    => getenv('UNIHUB_DB_USER') ?: 'root',
        'pass'    => getenv('UNIHUB_DB_PASS') !== false ? getenv('UNIHUB_DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
    'debug'       => (bool) getenv('UNIHUB_DEBUG'),   // never enable in production
    'upload_dir'  => __DIR__ . '/../uploads/avatars',
    'max_upload'  => 2 * 1024 * 1024,                  // 2 MB
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
