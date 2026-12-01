<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['POST']);

$me = require_login();
$id = int_in(body()['id'] ?? null, 1, 4294967295);
if ($id === null) fail('Invalid enrollment id', 400);

// "AND user_id = ?" means nobody can cancel somebody else's enrollment (even by guessing ids).
$stmt = q('UPDATE enrollments SET status = "cancelled" WHERE id = ? AND user_id = ? AND status IN ' . ACTIVE_STATUSES, [$id, $me['id']]);
if ($stmt->rowCount() === 0) {
    fail('Enrollment not found or already closed.', 404);
}
audit((int) $me['id'], 'cancel', 'enrollment', $id);
json_out(['ok' => true]);
