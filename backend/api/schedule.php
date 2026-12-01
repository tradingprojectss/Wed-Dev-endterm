<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/serializers.php';
allow(['GET']);

$me = require_login();
$rows = q(
    "SELECT c.id AS course_id, c.code, c.title, e.status, cs.weekday,
            TIME_FORMAT(cs.start_time, '%H:%i') AS start, TIME_FORMAT(cs.end_time, '%H:%i') AS end, r.name AS room
       FROM enrollments e
       JOIN courses c          ON c.id = e.course_id
       JOIN course_schedule cs ON cs.course_id = c.id
       JOIN rooms r            ON r.id = cs.room_id
      WHERE e.user_id = ? AND e.status IN " . ACTIVE_STATUSES . "
      ORDER BY cs.weekday, cs.start_time",
    [$me['id']]
)->fetchAll();
foreach ($rows as &$r) { $r['course_id'] = (int) $r['course_id']; $r['weekday'] = (int) $r['weekday']; $r['day'] = WEEKDAYS[$r['weekday']]; }

$credits = (int) q("SELECT COALESCE(SUM(c.credits), 0) FROM enrollments e JOIN courses c ON c.id = e.course_id
                     WHERE e.user_id = ? AND e.status IN " . ACTIVE_STATUSES, [$me['id']])->fetchColumn();
json_out(['ok' => true, 'lessons' => $rows, 'credits' => $credits]);
