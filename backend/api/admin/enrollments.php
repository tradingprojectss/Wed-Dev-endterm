<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['GET', 'PUT']);
$me = require_admin();

if (method() === 'GET') {
    [$page, $size, $offset] = paging(10, 50);
    $where = []; $params = [];
    if (in_array($_GET['status'] ?? '', ['pending', 'confirmed', 'rejected', 'cancelled'], true)) {
        $where[] = 'e.status = ?'; $params[] = $_GET['status'];
    }
    $s = clean_line($_GET['q'] ?? '');
    if ($s !== '') {
        $like = '%' . like_escape($s) . '%';
        $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR c.code LIKE ? OR c.title LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $from = "FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id $w";
    $total = (int) q("SELECT COUNT(*) $from", $params)->fetchColumn();
    $rows = q("SELECT e.id, e.status, e.group_label, e.format, e.created_at, c.code, c.title,
                      CONCAT(u.first_name, ' ', u.last_name) AS student, u.email
               $from ORDER BY e.id DESC LIMIT $size OFFSET $offset", $params)->fetchAll();
    foreach ($rows as &$r) $r['id'] = (int) $r['id'];
    json_out(['ok' => true, 'enrollments' => $rows] + pagination_meta($total, $page, $size));
}

// PUT: change status (with a consistency check when a closed enrollment is re-opened)
$in = body();
$id = int_in($in['id'] ?? null, 1, 4294967295);
$status = $in['status'] ?? '';
if ($id === null) fail('Invalid enrollment id', 400);
if (!in_array($status, ['pending', 'confirmed', 'rejected', 'cancelled'], true)) fail('Invalid status', 422, ['status' => 'Invalid status']);

$pdo = db();
$pdo->beginTransaction();
try {
    $en = q('SELECT e.id, e.status, e.course_id, c.capacity FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.id = ? FOR UPDATE', [$id])->fetch();
    if (!$en) { $pdo->rollBack(); fail('Enrollment not found', 404); }

    $wasActive = in_array($en['status'], ['pending', 'confirmed'], true);
    $willBeActive = in_array($status, ['pending', 'confirmed'], true);
    if ($willBeActive && !$wasActive) {
        $taken = (int) q('SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND status IN ' . ACTIVE_STATUSES, [$en['course_id']])->fetchColumn();
        if ($taken >= (int) $en['capacity']) {
            $pdo->rollBack();
            fail('The course is full, so this enrollment cannot be re-opened.', 409);
        }
    }
    q('UPDATE enrollments SET status = ? WHERE id = ?', [$status, $id]);
    audit((int) $me['id'], 'set_status_' . $status, 'enrollment', $id);
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $ex;
}
json_out(['ok' => true]);
