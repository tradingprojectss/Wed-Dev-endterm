<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['GET', 'POST']);

$me = require_login();

/* ------------------------------------------------ GET: my enrollments */
if (method() === 'GET') {
    // Ownership: the query always filters by the logged-in user's id, so users only see their own rows.
    $sql = "SELECT e.id, e.course_id, e.group_label, e.format, e.comment, e.status, e.created_at,
                   c.code, c.title, c.credits, s.name AS semester
              FROM enrollments e
              JOIN courses c ON c.id = e.course_id
              JOIN semesters s ON s.id = c.semester_id
             WHERE " . (isset($_GET['id']) ? 'e.id = ? AND ' : '') . "e.user_id = ?
             ORDER BY e.id DESC";
    $params = isset($_GET['id']) ? [(int) $_GET['id'], $me['id']] : [$me['id']];
    $rows = q($sql, $params)->fetchAll();
    if (isset($_GET['id']) && !$rows) fail('Enrollment not found', 404);
    foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['course_id'] = (int) $r['course_id']; $r['credits'] = (int) $r['credits']; }
    json_out(['ok' => true, 'enrollments' => $rows]);
}

/* ------------------------------------------- POST: create enrollment */
$in = body();
$courseId = int_in($in['course_id'] ?? null, 1, 4294967295);
$group  = clean_line($in['group_label'] ?? '');
$format = clean_line($in['format'] ?? '');
$phone  = clean_line($in['phone'] ?? '');
$comment = clean_text($in['comment'] ?? '');
$agree  = ($in['agree'] ?? false) === true;

$e = [];
if ($courseId === null) fail('Invalid course', 400);
if ($phone === '') $e['phone'] = 'Phone number is required';
elseif (!is_valid_phone($phone)) $e['phone'] = 'Invalid phone number (10–15 digits)';
if (!in_array($group, ['A', 'B', 'C'], true)) $e['group_label'] = 'Please choose a seminar group';
if (!in_array($format, ['On campus', 'Online', 'Hybrid'], true)) $e['format'] = 'Please choose a study format';
if (len($comment) > 300) $e['comment'] = 'Comment is too long (max 300 characters)';
if (!$agree) $e['agree'] = 'You must accept the enrollment rules';
if ($e) fail('Please fix the highlighted fields.', 422, $e);

/*
 * TRANSACTION: check seats + duplicates + schedule conflicts, then insert.
 * SELECT ... FOR UPDATE locks the course row, so two students cannot take the last seat at the same time.
 */
$pdo = db();
$pdo->beginTransaction();
try {
    $course = q('SELECT id, capacity, semester_id, title FROM courses WHERE id = ? FOR UPDATE', [$courseId])->fetch();
    if (!$course) {
        $pdo->rollBack();
        fail('Course not found', 404);
    }

    if (q('SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ? AND status IN ' . ACTIVE_STATUSES, [$me['id'], $courseId])->fetchColumn()) {
        $pdo->rollBack();
        fail('You are already enrolled in this course.', 409);
    }

    $taken = (int) q('SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND status IN ' . ACTIVE_STATUSES, [$courseId])->fetchColumn();
    if ($taken >= (int) $course['capacity']) {
        $pdo->rollBack();
        fail('Sorry, this course is full.', 409);
    }

    // Schedule conflict: another active course of this user on the same weekday with overlapping time (self-join on course_schedule)
    $clash = q(
        "SELECT c2.code, c2.title
           FROM course_schedule new_s
           JOIN course_schedule s2 ON s2.weekday = new_s.weekday
                                  AND new_s.start_time < s2.end_time AND s2.start_time < new_s.end_time
           JOIN courses c2     ON c2.id = s2.course_id AND c2.semester_id = ? AND c2.id <> ?
           JOIN enrollments e  ON e.course_id = c2.id AND e.user_id = ? AND e.status IN " . ACTIVE_STATUSES . "
          WHERE new_s.course_id = ?
          LIMIT 1",
        [$course['semester_id'], $courseId, $me['id'], $courseId]
    )->fetch();
    if ($clash) {
        $pdo->rollBack();
        fail("Schedule conflict: this course overlaps with {$clash['code']} {$clash['title']}.", 409);
    }

    q('INSERT INTO enrollments (user_id, course_id, group_label, format, phone, comment, status) VALUES (?, ?, ?, ?, ?, ?, "pending")',
      [$me['id'], $courseId, $group, $format, $phone, $comment]);
    $id = (int) $pdo->lastInsertId();
    audit((int) $me['id'], 'enroll', 'enrollment', $id);
    if (!$me['phone']) {
        q('UPDATE users SET phone = ? WHERE id = ?', [$phone, $me['id']]);
    }
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $ex;
}
json_out(['ok' => true, 'id' => $id, 'message' => 'Enrollment request submitted.'], 201);
