<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['GET']);

/*
 * Catalog: search + filters + sorting + pagination, all done in SQL.
 * Uses: 3 JOINs, LEFT JOIN (reviews), aggregate AVG/COUNT, GROUP BY, HAVING, correlated subquery.
 */
[$page, $size, $offset] = paging(6, 24);

$where = [];
$params = [];

$q = clean_line($_GET['q'] ?? '');
if ($q !== '') {
    $like = '%' . like_escape(mb_substr($q, 0, 80)) . '%';
    $where[] = '(c.title LIKE ? OR c.code LIKE ? OR t.full_name LIKE ? OR c.description LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if (($fid = int_in($_GET['faculty_id'] ?? '', 1, 255)) !== null) {
    $where[] = 'c.faculty_id = ?';
    $params[] = $fid;
}
$level = $_GET['level'] ?? '';
if (in_array($level, ['Beginner', 'Intermediate', 'Advanced'], true)) {
    $where[] = 'c.level = ?';
    $params[] = $level;
}
$minCredits = int_in($_GET['min_credits'] ?? '', 1, 10);
if ($minCredits !== null) {
    $where[] = 'c.credits >= ?';
    $params[] = $minCredits;
}
$having = ($_GET['available'] ?? '') === '1' ? 'HAVING seats_left > 0' : '';

// Whitelist for ORDER BY: user input never goes into SQL directly.
$sorts = [
    'title'   => 'c.title ASC',
    'rating'  => 'avg_rating DESC, c.title ASC',
    'credits' => 'c.credits DESC, c.title ASC',
    'seats'   => 'seats_left DESC, c.title ASC',
    'newest'  => 'c.created_at DESC, c.id DESC',
];
$sortKey = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'title';
$order = $sorts[$sortKey] ?? $sorts['title'];

$base = "
    SELECT c.id, c.code, c.title, c.level, c.credits, c.capacity,
           f.name AS faculty, f.slug AS faculty_slug, t.full_name AS teacher,
           ROUND(COALESCE(AVG(r.rating), 0), 1) AS avg_rating,
           COUNT(r.id) AS review_count,
           c.capacity - (SELECT COUNT(*) FROM enrollments e
                          WHERE e.course_id = c.id AND e.status IN " . ACTIVE_STATUSES . ") AS seats_left
      FROM courses c
      JOIN faculties f ON f.id = c.faculty_id
      JOIN teachers  t ON t.id = c.teacher_id
      LEFT JOIN reviews r ON r.course_id = c.id
     " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
     GROUP BY c.id, f.name, f.slug, t.full_name
     $having";

$total = (int) q("SELECT COUNT(*) FROM ($base) x", $params)->fetchColumn();
$rows = q("$base ORDER BY $order LIMIT $size OFFSET $offset", $params)->fetchAll();   // $size/$offset are ints from paging()

foreach ($rows as &$r) {
    foreach (['id', 'credits', 'capacity', 'review_count', 'seats_left'] as $k) $r[$k] = (int) $r[$k];
    $r['avg_rating'] = (float) $r['avg_rating'];
}
json_out(['ok' => true, 'courses' => $rows] + pagination_meta($total, $page, $size));
