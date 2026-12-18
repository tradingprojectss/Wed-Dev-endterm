<?php
// Imports schema.sql + seed.sql into the configured database when it is still empty.
// On Railway this is the database of the MySQL service (UNIHUB_DB_NAME), so the
// DROP/CREATE DATABASE and USE lines of schema.sql are skipped here.
// "php init-db.php --reset" drops our tables and loads the test data again.

$db = (require '/var/www/html/backend/config/config.php')['db'];
$dir = '/var/www/html/backend/sql';
$name = $db['name'];
$reset = in_array('--reset', $argv, true);

// on the first deploy mysql may still be starting
for ($try = 1; ; $try++) {
    try {
        $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {
        if ($try >= 30) {
            fwrite(STDERR, "init-db: cannot connect to mysql: {$e->getMessage()}\n");
            exit(1);
        }
        echo "init-db: waiting for mysql...\n";
        sleep(2);
    }
}

$pdo->exec("CREATE DATABASE IF NOT EXISTS `$name`");
$pdo->exec("USE `$name`");

try {
    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (PDOException $e) {
    $users = 0; // no tables yet
}
if ($users > 0 && !$reset) {
    echo "init-db: database $name already filled, skipping\n";
    exit(0);
}

// every statement in our sql files ends with ";" at the end of a line
function statements(string $file): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    $list = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)));
    // the database is already chosen above
    return array_filter($list, fn($s) => !preg_match('/^(DROP DATABASE|CREATE DATABASE|USE)\b/i', $s));
}

$schema = statements("$dir/schema.sql");

// same charset as in schema.sql; remove our tables left from a failed import (or --reset)
$pdo->exec("ALTER DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($schema as $s) {
    if (preg_match('/^CREATE TABLE (\w+)/i', $s, $m)) {
        $pdo->exec("DROP TABLE IF EXISTS `{$m[1]}`");
    }
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

foreach ($schema as $s) {
    $pdo->exec($s);
}
// seed in one transaction: if it fails, nothing is saved and the next start tries again
$pdo->beginTransaction();
foreach (statements("$dir/seed.sql") as $s) {
    $pdo->exec($s);
}
$pdo->commit();

echo "init-db: imported schema.sql and seed.sql into $name\n";
