<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['GET', 'PUT', 'DELETE']);
$me = require_admin();

if (method() === 'GET') {
    [$page, $size, $offset] = paging(10, 50);
    $where = ''; $params = [];
    $s = clean_line($_GET['q'] ?? '');
    if ($s !== '') {
        $like = '%' . like_escape($s) . '%';
        $where = 'WHERE u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?';
        $params = [$like, $like, $like];
    }
    $total = (int) q("SELECT COUNT(*) FROM users u $where", $params)->fetchColumn();
    $rows = q("SELECT u.id, u.first_name, u.last_name, u.email, r.name AS role, u.created_at, COUNT(e.id) AS enrollments
                 FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN enrollments e ON e.user_id = u.id
                $where GROUP BY u.id, r.name ORDER BY u.id LIMIT $size OFFSET $offset", $params)->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['enrollments'] = (int) $r['enrollments']; }
    json_out(['ok' => true, 'users' => $rows, 'me' => (int) $me['id']] + pagination_meta($total, $page, $size));
}

$in = body();
$id = int_in($in['id'] ?? null, 1, 4294967295);
if ($id === null) fail('Invalid user id', 400);
if ($id === (int) $me['id']) fail('You cannot change or delete your own account here.', 409);
$target = q('SELECT id FROM users WHERE id = ?', [$id])->fetch();
if (!$target) fail('User not found', 404);

if (method() === 'PUT') {
    $role = $in['role'] ?? '';
    if (!in_array($role, ['student', 'admin'], true)) fail('Invalid role', 422, ['role' => 'Invalid role']);
    q('UPDATE users SET role_id = (SELECT id FROM roles WHERE name = ?) WHERE id = ?', [$role, $id]);
    audit((int) $me['id'], 'set_role', 'user', $id);
    json_out(['ok' => true]);
}

q('DELETE FROM users WHERE id = ?', [$id]);      // enrollments and reviews are removed by ON DELETE CASCADE
audit((int) $me['id'], 'delete', 'user', $id);
json_out(['ok' => true]);
