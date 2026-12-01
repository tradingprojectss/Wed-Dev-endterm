<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/serializers.php';
allow(['GET']);

$id = int_in($_GET['id'] ?? '', 1, 4294967295);
if ($id === null) fail('Invalid course id', 400);

$c = q(
    "SELECT c.id, c.code, c.title, c.level, c.credits, c.capacity, c.description,
            f.id AS faculty_id, f.name AS faculty, f.slug AS faculty_slug,
            t.id AS teacher_id, t.full_name AS teacher, t.bio AS teacher_bio,
            s.name AS semester,
            ROUND(COALESCE(AVG(r.rating), 0), 1) AS avg_rating, COUNT(r.id) AS review_count,
            c.capacity - (SELECT COUNT(*) FROM enrollments e
                           WHERE e.course_id = c.id AND e.status IN " . ACTIVE_STATUSES . ") AS seats_left
       FROM courses c
       JOIN faculties f ON f.id = c.faculty_id
       JOIN teachers  t ON t.id = c.teacher_id
       JOIN semesters s ON s.id = c.semester_id
       LEFT JOIN reviews r ON r.course_id = c.id
      WHERE c.id = ?
      GROUP BY c.id, f.id, f.name, f.slug, t.id, t.full_name, t.bio, s.name",
    [$id]
)->fetch();
if (!$c) fail('Course not found', 404);

foreach (['id', 'credits', 'capacity', 'faculty_id', 'teacher_id', 'review_count', 'seats_left'] as $k) $c[$k] = (int) $c[$k];
$c['avg_rating'] = (float) $c['avg_rating'];

$c['features'] = q('SELECT text FROM course_features WHERE course_id = ? ORDER BY id', [$id])->fetchAll(PDO::FETCH_COLUMN);

$c['schedule'] = q(
    'SELECT cs.weekday, TIME_FORMAT(cs.start_time, "%H:%i") AS start, TIME_FORMAT(cs.end_time, "%H:%i") AS end, r.name AS room, r.building
       FROM course_schedule cs JOIN rooms r ON r.id = cs.room_id
      WHERE cs.course_id = ? ORDER BY cs.weekday',
    [$id]
)->fetchAll();
foreach ($c['schedule'] as &$row) { $row['day'] = WEEKDAYS[(int) $row['weekday']]; $row['weekday'] = (int) $row['weekday']; }

$c['reviews'] = q(
    'SELECT rv.rating, rv.comment, rv.created_at, CONCAT(u.first_name, " ", LEFT(u.last_name, 1), ".") AS author
       FROM reviews rv JOIN users u ON u.id = rv.user_id
      WHERE rv.course_id = ? ORDER BY rv.created_at DESC LIMIT 10',
    [$id]
)->fetchAll();
foreach ($c['reviews'] as &$rv) $rv['rating'] = (int) $rv['rating'];

// What the logged-in user can do with this course
$me = current_user();
$c['my_enrollment'] = null;
$c['can_review'] = false;
$c['my_review'] = null;
if ($me) {
    $mine = q('SELECT id, status FROM enrollments WHERE user_id = ? AND course_id = ? ORDER BY id DESC LIMIT 1', [$me['id'], $id])->fetch();
    if ($mine) {
        $mine['id'] = (int) $mine['id'];
        $c['my_enrollment'] = $mine;
        $c['can_review'] = $mine['status'] === 'confirmed';
    }
    $mr = q('SELECT rating, comment FROM reviews WHERE user_id = ? AND course_id = ?', [$me['id'], $id])->fetch();
    if ($mr) { $mr['rating'] = (int) $mr['rating']; $c['my_review'] = $mr; }
}
json_out(['ok' => true, 'course' => $c]);
