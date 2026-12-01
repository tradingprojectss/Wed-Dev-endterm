<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['POST']);

$in = body();
$first = clean_line($in['first_name'] ?? '');
$last  = clean_line($in['last_name'] ?? '');
$email = strtolower(clean_line($in['email'] ?? ''));
$pass  = is_string($in['password'] ?? null) ? $in['password'] : '';
$conf  = is_string($in['confirm'] ?? null) ? $in['confirm'] : '';
$phone = clean_line($in['phone'] ?? '');
$dob   = clean_line($in['dob'] ?? '');

$e = [];
if ($first === '')                 $e['first_name'] = 'First name is required';
elseif (!is_valid_name($first))    $e['first_name'] = 'Use letters only (2–60 characters)';
if ($last === '')                  $e['last_name'] = 'Last name is required';
elseif (!is_valid_name($last))     $e['last_name'] = 'Use letters only (2–60 characters)';
if ($email === '')                 $e['email'] = 'Email is required';
elseif (!is_valid_email($email))   $e['email'] = 'Please enter a valid email';
if ($pass === '')                  $e['password'] = 'Password is required';
elseif ($p = password_problem($pass)) $e['password'] = $p;
if ($conf === '')                  $e['confirm'] = 'Please confirm your password';
elseif ($conf !== $pass)           $e['confirm'] = 'Passwords do not match';
if ($phone !== '' && !is_valid_phone($phone)) $e['phone'] = 'Invalid phone number (10–15 digits)';
if ($p = dob_problem($dob))        $e['dob'] = $p;

if (!$e && q('SELECT 1 FROM users WHERE email = ?', [$email])->fetchColumn()) {
    $e['email'] = 'This email is already registered';
}
if ($e) {
    fail('Please fix the highlighted fields.', 422, $e);
}

try {
    q(
        'INSERT INTO users (role_id, first_name, last_name, email, password_hash, phone, dob)
         VALUES ((SELECT id FROM roles WHERE name = ?), ?, ?, ?, ?, ?, ?)',
        ['student', $first, $last, $email, password_hash($pass, PASSWORD_DEFAULT), $phone ?: null, $dob ?: null]
    );
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {            // race: same email registered a moment ago (UNIQUE key)
        fail('Please fix the highlighted fields.', 422, ['email' => 'This email is already registered']);
    }
    throw $ex;
}
json_out(['ok' => true, 'message' => 'Account created. Please log in.'], 201);
