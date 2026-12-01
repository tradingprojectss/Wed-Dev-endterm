<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['POST']);

$in = body();
$name = clean_line($in['full_name'] ?? '');
$email = strtolower(clean_line($in['email'] ?? ''));
$subject = clean_line($in['subject'] ?? '');
$message = clean_text($in['message'] ?? '');

$e = [];
if ($name === '') $e['full_name'] = 'Name is required'; elseif (len($name) < 2 || len($name) > 120) $e['full_name'] = 'Name must be 2–120 characters';
if ($email === '') $e['email'] = 'Email is required'; elseif (!is_valid_email($email)) $e['email'] = 'Please enter a valid email';
if (!in_array($subject, ['Admissions', 'Courses and schedule', 'Technical problem', 'Other'], true)) $e['subject'] = 'Please choose a subject';
if (len($message) < 10) $e['message'] = 'Message must be at least 10 characters';
elseif (len($message) > 2000) $e['message'] = 'Message is too long (max 2000 characters)';
if ($e) fail('Please fix the highlighted fields.', 422, $e);

$me = current_user();
q('INSERT INTO messages (user_id, name, email, subject, message) VALUES (?, ?, ?, ?, ?)', [$me['id'] ?? null, $name, $email, $subject, $message]);
json_out(['ok' => true, 'message' => 'Thank you! Your message has been sent.'], 201);
