<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['GET']);

// Public numbers for the home page (aggregate queries).
$row = q(
    "SELECT (SELECT COUNT(*) FROM courses) AS courses,
            (SELECT COUNT(*) FROM faculties) AS faculties,
            (SELECT COUNT(*) FROM users) AS users,
            (SELECT COUNT(*) FROM enrollments WHERE status IN " . ACTIVE_STATUSES . ") AS enrollments"
)->fetch();
json_out(['ok' => true, 'stats' => array_map('intval', $row)]);
