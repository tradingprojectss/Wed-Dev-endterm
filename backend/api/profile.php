<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/serializers.php';
allow(['PUT', 'POST']);

$me = require_login();
$in = body();

$first = clean_line($in['first_name'] ?? '');
$last  = clean_line($in['last_name'] ?? '');
$phone = clean_line($in['phone'] ?? '');
$dob   = clean_line($in['dob'] ?? '');
$cur   = is_string($in['current_password'] ?? null) ? $in['current_password'] : '';
$new   = is_string($in['new_password'] ?? null) ? $in['new_password'] : '';
$conf  = is_string($in['confirm'] ?? null) ? $in['confirm'] : '';

$e = [];
if ($first === '' || !is_valid_name($first)) $e['first_name'] = $first === '' ? 'First name is required' : 'Use letters only (2–60 characters)';
if ($last === ''  || !is_valid_name($last))  $e['last_name']  = $last === ''  ? 'Last name is required'  : 'Use letters only (2–60 characters)';
if ($phone !== '' && !is_valid_phone($phone)) $e['phone'] = 'Invalid phone number (10–15 digits)';
if ($p = dob_problem($dob)) $e['dob'] = $p;

$newHash = null;
if ($new !== '') {
    if ($p = password_problem($new)) $e['new_password'] = $p;
    if ($conf !== $new) $e['confirm'] = 'Passwords do not match';
    // The current password is required to change the password (protects a hijacked session).
    $hash = q('SELECT password_hash FROM users WHERE id = ?', [$me['id']])->fetchColumn();
    if ($cur === '') $e['current_password'] = 'Enter your current password';
    elseif (!password_verify($cur, (string) $hash)) $e['current_password'] = 'Current password is incorrect';
    if (!$e) $newHash = password_hash($new, PASSWORD_DEFAULT);
}
if ($e) fail('Please fix the highlighted fields.', 422, $e);

// Always updates the logged-in user's own row: the id comes from the session, never from the request.
if ($newHash) {
    q('UPDATE users SET first_name=?, last_name=?, phone=?, dob=?, password_hash=? WHERE id=?',
      [$first, $last, $phone ?: null, $dob ?: null, $newHash, $me['id']]);
} else {
    q('UPDATE users SET first_name=?, last_name=?, phone=?, dob=? WHERE id=?',
      [$first, $last, $phone ?: null, $dob ?: null, $me['id']]);
}
audit((int) $me['id'], 'update_profile', 'user', (int) $me['id']);

$fresh = q('SELECT u.id,u.first_name,u.last_name,u.email,u.phone,u.dob,u.avatar,u.created_at,r.name AS role
              FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$me['id']])->fetch();
json_out(['ok' => true, 'user' => public_user($fresh)]);
