<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require __DIR__ . '/../../lib/serializers.php';
allow(['POST']);

$in = body();
$email = strtolower(clean_line($in['email'] ?? ''));
$pass  = is_string($in['password'] ?? null) ? $in['password'] : '';

$e = [];
if ($email === '') $e['email'] = 'Email is required';
elseif (!is_valid_email($email)) $e['email'] = 'Please enter a valid email';
if ($pass === '') $e['password'] = 'Password is required';
if ($e) fail('Please fix the highlighted fields.', 422, $e);

// Simple brute-force protection: 5 failed attempts lock this session for 30 seconds.
if (($_SESSION['lock_until'] ?? 0) > time()) {
    fail('Too many failed attempts. Try again in a few seconds.', 429);
}

$row = q('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?', [$email])->fetch();

// Same message for "no such user" and "wrong password" so attackers cannot find out which emails exist.
if (!$row || !password_verify($pass, $row['password_hash'])) {
    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
    if ($_SESSION['fails'] >= 5) {
        $_SESSION['lock_until'] = time() + 30;
        $_SESSION['fails'] = 0;
    }
    fail('Invalid email or password.', 401);
}

if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $row['id']]);
}

session_regenerate_id(true);                      // prevents session fixation
$_SESSION['user_id'] = (int) $row['id'];
$_SESSION['fails'] = 0;
unset($_SESSION['lock_until']);
audit((int) $row['id'], 'login', 'user', (int) $row['id']);

json_out(['ok' => true, 'user' => public_user($row), 'csrf' => csrf_token()]);
