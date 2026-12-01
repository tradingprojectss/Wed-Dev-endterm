<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require __DIR__ . '/../../lib/serializers.php';
allow(['GET', 'POST', 'PUT', 'DELETE']);
$me = require_admin();

/* ------------------------------------------------------------------ READ */
if (method() === 'GET') {
    if (isset($_GET['id'])) {                         // one course, for the edit form
        $id = int_in($_GET['id'], 1, 4294967295);
        $c = $id ? q('SELECT id, code, title, faculty_id, teacher_id, semester_id, level, credits, capacity, description FROM courses WHERE id = ?', [$id])->fetch() : null;
        if (!$c) fail('Course not found', 404);
        $c['features'] = q('SELECT text FROM course_features WHERE course_id = ? ORDER BY id', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $sched = q('SELECT weekday, TIME_FORMAT(start_time, "%H:%i") AS start, TIME_FORMAT(end_time, "%H:%i") AS end, room_id FROM course_schedule WHERE course_id = ? ORDER BY weekday', [$id])->fetchAll();
        $c['days'] = array_map(fn($r) => (int) $r['weekday'], $sched);
        $c['start'] = $sched[0]['start'] ?? '09:00';
        $c['end'] = $sched[0]['end'] ?? '10:30';
        $c['room_id'] = (int) ($sched[0]['room_id'] ?? 0);
        json_out(['ok' => true, 'course' => $c]);
    }
    [$page, $size, $offset] = paging(10, 50);
    $where = ''; $params = [];
    $s = clean_line($_GET['q'] ?? '');
    if ($s !== '') {
        $like = '%' . like_escape($s) . '%';
        $where = 'WHERE c.code LIKE ? OR c.title LIKE ? OR t.full_name LIKE ?';
        $params = [$like, $like, $like];
    }
    $total = (int) q("SELECT COUNT(*) FROM courses c JOIN teachers t ON t.id = c.teacher_id $where", $params)->fetchColumn();
    $rows = q("SELECT c.id, c.code, c.title, c.level, c.credits, c.capacity, f.name AS faculty, t.full_name AS teacher,
                      (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.status IN " . ACTIVE_STATUSES . ") AS taken,
                      (SELECT GROUP_CONCAT(DISTINCT SUBSTRING('MonTueWedThuFriSat', (cs.weekday - 1) * 3 + 1, 3) ORDER BY cs.weekday SEPARATOR ', ')
                         FROM course_schedule cs WHERE cs.course_id = c.id) AS days
                 FROM courses c JOIN faculties f ON f.id = c.faculty_id JOIN teachers t ON t.id = c.teacher_id
                $where ORDER BY c.code LIMIT $size OFFSET $offset", $params)->fetchAll();
    foreach ($rows as &$r) { foreach (['id', 'credits', 'capacity', 'taken'] as $k) $r[$k] = (int) $r[$k]; }
    json_out(['ok' => true, 'courses' => $rows] + pagination_meta($total, $page, $size));
}

/* ---------------------------------------------------------------- DELETE */
if (method() === 'DELETE') {
    $id = int_in(body()['id'] ?? null, 1, 4294967295);
    if ($id === null) fail('Invalid course id', 400);
    if (!q('SELECT 1 FROM courses WHERE id = ?', [$id])->fetchColumn()) fail('Course not found', 404);
    $n = (int) q('SELECT COUNT(*) FROM enrollments WHERE course_id = ?', [$id])->fetchColumn();
    if ($n > 0) {
        fail("This course has $n enrollment(s) and cannot be deleted. Reject or cancel them first.", 409);
    }
    q('DELETE FROM courses WHERE id = ?', [$id]);   // features and schedule are removed by ON DELETE CASCADE
    audit((int) $me['id'], 'delete', 'course', $id);
    json_out(['ok' => true]);
}

/* ------------------------------------------------------- CREATE / UPDATE */
$in = body();
$isUpdate = method() === 'PUT';
$id = $isUpdate ? int_in($in['id'] ?? null, 1, 4294967295) : null;
if ($isUpdate && $id === null) fail('Invalid course id', 400);

$code  = strtoupper(clean_line($in['code'] ?? ''));
$title = clean_line($in['title'] ?? '');
$level = $in['level'] ?? '';
$desc  = clean_text($in['description'] ?? '');
$start = clean_line($in['start'] ?? '');
$end   = clean_line($in['end'] ?? '');
$feats = $in['features'] ?? [];
if (is_string($feats)) $feats = explode("\n", $feats);
$feats = array_values(array_filter(array_map('clean_line', is_array($feats) ? $feats : []), fn($s) => $s !== ''));
$days  = array_values(array_unique(array_filter(array_map(fn($d) => int_in($d, 1, 6), is_array($in['days'] ?? null) ? $in['days'] : []), fn($d) => $d !== null)));
sort($days);

$faculty = int_in($in['faculty_id'] ?? null, 1, 255);
$teacher = int_in($in['teacher_id'] ?? null, 1, 4294967295);
$semester = int_in($in['semester_id'] ?? null, 1, 255);
$room = int_in($in['room_id'] ?? null, 1, 65535);
$credits = int_in($in['credits'] ?? null, 1, 10);
$capacity = int_in($in['capacity'] ?? null, 1, 500);

$e = [];
if ($code === '') $e['code'] = 'Course code is required';
elseif (!preg_match('/^[A-Z]{2,5}\d{2,4}$/', $code)) $e['code'] = 'Use a code like CS101 (letters + digits)';
if ($title === '') $e['title'] = 'Title is required'; elseif (len($title) < 3 || len($title) > 150) $e['title'] = 'Title must be 3–150 characters';
if (!in_array($level, ['Beginner', 'Intermediate', 'Advanced'], true)) $e['level'] = 'Choose a level';
if ($credits === null) $e['credits'] = 'Credits must be a whole number from 1 to 10';
if ($capacity === null) $e['capacity'] = 'Capacity must be a whole number from 1 to 500';
if (len($desc) < 20) $e['description'] = 'Description must be at least 20 characters';
elseif (len($desc) > 5000) $e['description'] = 'Description is too long';
if (!$feats) $e['features'] = 'Add at least one feature (one per line)';
elseif (count($feats) > 10 || max(array_map('len', $feats)) > 200) $e['features'] = 'Up to 10 features, 200 characters each';
if (!$days) $e['days'] = 'Choose at least one day';
if (!valid_time($start)) $e['start'] = 'Start time is required';
if (!valid_time($end)) $e['end'] = 'End time is required';
elseif (valid_time($start) && $end <= $start) $e['end'] = 'End time must be after start time';

// Foreign keys must point to existing rows
$exists = fn(string $t, ?int $v) => $v !== null && q("SELECT 1 FROM $t WHERE id = ?", [$v])->fetchColumn();
if (!$exists('faculties', $faculty)) $e['faculty_id'] = 'Choose a faculty';
if (!$exists('teachers', $teacher)) $e['teacher_id'] = 'Choose a teacher';
if (!$exists('semesters', $semester)) $e['semester_id'] = 'Choose a semester';
if (!$exists('rooms', $room)) $e['room_id'] = 'Choose a room';

if (!isset($e['code'])) {
    $dup = q('SELECT id FROM courses WHERE code = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$code, $id] : [$code])->fetchColumn();
    if ($dup) $e['code'] = 'This code is already used';
}
if ($isUpdate) {
    $cur = q('SELECT id FROM courses WHERE id = ?', [$id])->fetchColumn();
    if (!$cur) fail('Course not found', 404);
    if ($capacity !== null) {
        $used = (int) q('SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND status IN ' . ACTIVE_STATUSES, [$id])->fetchColumn();
        if ($capacity < $used) $e['capacity'] = "Capacity cannot be below the $used seats already taken";
    }
}
// Business rule: a room cannot host two courses at the same time
if (!$e) {
    $in_days = implode(',', array_fill(0, count($days), '?'));
    $busy = q("SELECT c.code FROM course_schedule cs JOIN courses c ON c.id = cs.course_id
                WHERE cs.room_id = ? AND cs.weekday IN ($in_days) AND cs.start_time < ? AND ? < cs.end_time" . ($id ? ' AND c.id <> ?' : '') . ' LIMIT 1',
              array_merge([$room], $days, [$end, $start], $id ? [$id] : []))->fetchColumn();
    if ($busy) $e['room_id'] = "This room is already booked at that time by $busy";
}
if ($e) fail('Please fix the highlighted fields.', 422, $e);

$pdo = db();
$pdo->beginTransaction();
try {
    if ($isUpdate) {
        q('UPDATE courses SET code=?, title=?, faculty_id=?, teacher_id=?, semester_id=?, level=?, credits=?, capacity=?, description=? WHERE id=?',
          [$code, $title, $faculty, $teacher, $semester, $level, $credits, $capacity, $desc, $id]);
        q('DELETE FROM course_features WHERE course_id = ?', [$id]);
        q('DELETE FROM course_schedule WHERE course_id = ?', [$id]);
    } else {
        q('INSERT INTO courses (code, title, faculty_id, teacher_id, semester_id, level, credits, capacity, description) VALUES (?,?,?,?,?,?,?,?,?)',
          [$code, $title, $faculty, $teacher, $semester, $level, $credits, $capacity, $desc]);
        $id = (int) $pdo->lastInsertId();
    }
    foreach ($feats as $f) q('INSERT INTO course_features (course_id, text) VALUES (?, ?)', [$id, $f]);
    foreach ($days as $d) q('INSERT INTO course_schedule (course_id, room_id, weekday, start_time, end_time) VALUES (?,?,?,?,?)', [$id, $room, $d, $start, $end]);
    audit((int) $me['id'], $isUpdate ? 'update' : 'create', 'course', $id);
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $ex;
}
json_out(['ok' => true, 'id' => $id], $isUpdate ? 200 : 201);
