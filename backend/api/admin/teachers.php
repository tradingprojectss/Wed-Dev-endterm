<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['GET', 'POST', 'PUT', 'DELETE']);
$me = require_admin();

if (method() === 'GET') {
    [$page, $size, $offset] = paging(10, 50);
    $total = (int) q('SELECT COUNT(*) FROM teachers')->fetchColumn();
    $rows = q("SELECT t.id, t.full_name, t.email, t.bio, t.faculty_id, f.name AS faculty, COUNT(c.id) AS courses
                 FROM teachers t JOIN faculties f ON f.id = t.faculty_id LEFT JOIN courses c ON c.teacher_id = t.id
                GROUP BY t.id, f.name ORDER BY t.full_name LIMIT $size OFFSET $offset")->fetchAll();
    foreach ($rows as &$r) { foreach (['id', 'faculty_id', 'courses'] as $k) $r[$k] = (int) $r[$k]; }
    json_out(['ok' => true, 'teachers' => $rows] + pagination_meta($total, $page, $size));
}

$in = body();
$id = method() === 'POST' ? null : int_in($in['id'] ?? null, 1, 4294967295);
if (method() !== 'POST' && $id === null) fail('Invalid teacher id', 400);

if (method() === 'DELETE') {
    if (!q('SELECT 1 FROM teachers WHERE id = ?', [$id])->fetchColumn()) fail('Teacher not found', 404);
    try {
        q('DELETE FROM teachers WHERE id = ?', [$id]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') fail('This teacher still has courses and cannot be deleted.', 409);   // foreign key
        throw $ex;
    }
    audit((int) $me['id'], 'delete', 'teacher', $id);
    json_out(['ok' => true]);
}

$name = clean_line($in['full_name'] ?? '');
$email = strtolower(clean_line($in['email'] ?? ''));
$bio = clean_text($in['bio'] ?? '');
$faculty = int_in($in['faculty_id'] ?? null, 1, 255);

$e = [];
if ($name === '') $e['full_name'] = 'Name is required'; elseif (len($name) < 3 || len($name) > 120) $e['full_name'] = 'Name must be 3–120 characters';
if ($email === '') $e['email'] = 'Email is required'; elseif (!is_valid_email($email)) $e['email'] = 'Please enter a valid email';
else {
    $dup = q('SELECT id FROM teachers WHERE email = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$email, $id] : [$email])->fetchColumn();
    if ($dup) $e['email'] = 'This email is already used';
}
if (len($bio) > 500) $e['bio'] = 'Bio is too long (max 500 characters)';
if ($faculty === null || !q('SELECT 1 FROM faculties WHERE id = ?', [$faculty])->fetchColumn()) $e['faculty_id'] = 'Choose a faculty';
if (method() === 'PUT' && !q('SELECT 1 FROM teachers WHERE id = ?', [$id])->fetchColumn()) fail('Teacher not found', 404);
if ($e) fail('Please fix the highlighted fields.', 422, $e);

if (method() === 'POST') {
    q('INSERT INTO teachers (faculty_id, full_name, email, bio) VALUES (?,?,?,?)', [$faculty, $name, $email, $bio]);
    $id = (int) db()->lastInsertId();
    audit((int) $me['id'], 'create', 'teacher', $id);
    json_out(['ok' => true, 'id' => $id], 201);
}
q('UPDATE teachers SET faculty_id=?, full_name=?, email=?, bio=? WHERE id=?', [$faculty, $name, $email, $bio, $id]);
audit((int) $me['id'], 'update', 'teacher', $id);
json_out(['ok' => true, 'id' => $id]);
