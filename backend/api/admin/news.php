<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['GET', 'POST', 'PUT', 'DELETE']);
$me = require_admin();

if (method() === 'GET') {
    [$page, $size, $offset] = paging(10, 50);
    $total = (int) q('SELECT COUNT(*) FROM news')->fetchColumn();
    $rows = q("SELECT id, tag, title, summary, body, published_at FROM news ORDER BY published_at DESC LIMIT $size OFFSET $offset")->fetchAll();
    foreach ($rows as &$r) $r['id'] = (int) $r['id'];
    json_out(['ok' => true, 'news' => $rows] + pagination_meta($total, $page, $size));
}

$in = body();
$id = method() === 'POST' ? null : int_in($in['id'] ?? null, 1, 4294967295);
if (method() !== 'POST' && $id === null) fail('Invalid news id', 400);
if ($id !== null && !q('SELECT 1 FROM news WHERE id = ?', [$id])->fetchColumn()) fail('News item not found', 404);

if (method() === 'DELETE') {
    q('DELETE FROM news WHERE id = ?', [$id]);
    audit((int) $me['id'], 'delete', 'news', $id);
    json_out(['ok' => true]);
}

$tag = $in['tag'] ?? '';
$title = clean_line($in['title'] ?? '');
$summary = clean_line($in['summary'] ?? '');
$bodyText = clean_text($in['body'] ?? '');

$e = [];
if (!in_array($tag, ['Admissions', 'Research', 'Campus', 'Events'], true)) $e['tag'] = 'Choose a topic';
if (len($title) < 5 || len($title) > 160) $e['title'] = 'Title must be 5–160 characters';
if (len($summary) < 10 || len($summary) > 255) $e['summary'] = 'Summary must be 10–255 characters';
if (len($bodyText) < 20) $e['body'] = 'Text must be at least 20 characters';
elseif (len($bodyText) > 10000) $e['body'] = 'Text is too long';
if ($e) fail('Please fix the highlighted fields.', 422, $e);

if (method() === 'POST') {
    q('INSERT INTO news (author_id, tag, title, summary, body) VALUES (?,?,?,?,?)', [$me['id'], $tag, $title, $summary, $bodyText]);
    $id = (int) db()->lastInsertId();
    audit((int) $me['id'], 'create', 'news', $id);
    json_out(['ok' => true, 'id' => $id], 201);
}
q('UPDATE news SET tag=?, title=?, summary=?, body=? WHERE id=?', [$tag, $title, $summary, $bodyText, $id]);
audit((int) $me['id'], 'update', 'news', $id);
json_out(['ok' => true, 'id' => $id]);
