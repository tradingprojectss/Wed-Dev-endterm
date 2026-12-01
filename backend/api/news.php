<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['GET']);

[$page, $size, $offset] = paging(9, 30);
$tag = $_GET['tag'] ?? '';
$where = in_array($tag, ['Admissions', 'Research', 'Campus', 'Events'], true) ? 'WHERE n.tag = ?' : '';
$params = $where ? [$tag] : [];

$total = (int) q("SELECT COUNT(*) FROM news n $where", $params)->fetchColumn();
$rows = q("SELECT n.id, n.tag, n.title, n.summary, n.body, n.published_at, CONCAT(u.first_name, ' ', u.last_name) AS author
             FROM news n LEFT JOIN users u ON u.id = n.author_id
             $where ORDER BY n.published_at DESC LIMIT $size OFFSET $offset", $params)->fetchAll();
foreach ($rows as &$r) $r['id'] = (int) $r['id'];
json_out(['ok' => true, 'news' => $rows] + pagination_meta($total, $page, $size));
