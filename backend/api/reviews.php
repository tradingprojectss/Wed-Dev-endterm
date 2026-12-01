<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['POST']);

$me = require_login();
$in = body();
$courseId = int_in($in['course_id'] ?? null, 1, 4294967295);
$rating = int_in($in['rating'] ?? null, 1, 5);
$comment = clean_text($in['comment'] ?? '');

$e = [];
if ($courseId === null) fail('Invalid course', 400);
if ($rating === null) $e['rating'] = 'Rating must be from 1 to 5';
if (len($comment) > 500) $e['comment'] = 'Comment is too long (max 500 characters)';
if ($e) fail('Please fix the highlighted fields.', 422, $e);

// Business rule: only students with a confirmed enrollment can review the course.
if (!q('SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ? AND status = "confirmed"', [$me['id'], $courseId])->fetchColumn()) {
    fail('Only students with a confirmed enrollment can review this course.', 403);
}
q('INSERT INTO reviews (user_id, course_id, rating, comment) VALUES (?, ?, ?, ?)
   ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = NOW()',
  [$me['id'], $courseId, $rating, $comment]);
json_out(['ok' => true, 'message' => 'Thank you for your review!'], 201);
