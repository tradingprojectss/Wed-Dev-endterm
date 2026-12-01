<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
allow(['GET']);

// Reference data for filters and forms. Faculties come with a course count (LEFT JOIN + COUNT + GROUP BY).
$faculties = q(
    'SELECT f.id, f.name, f.slug, f.description, f.icon, COUNT(c.id) AS course_count
       FROM faculties f LEFT JOIN courses c ON c.faculty_id = f.id
      GROUP BY f.id, f.name, f.slug, f.description, f.icon
      ORDER BY f.id'
)->fetchAll();
foreach ($faculties as &$f) { $f['id'] = (int) $f['id']; $f['course_count'] = (int) $f['course_count']; }

$out = [
    'ok'         => true,
    'faculties'  => $faculties,
    'levels'     => ['Beginner', 'Intermediate', 'Advanced'],
    'semesters'  => q('SELECT id, name FROM semesters ORDER BY start_date')->fetchAll(),
    'tags'       => ['Admissions', 'Research', 'Campus', 'Events'],
];
$u = current_user();
if ($u && $u['role'] === 'admin') {            // only admins need these lists
    $out['rooms']    = q('SELECT id, name, building FROM rooms ORDER BY name')->fetchAll();
    $out['teachers'] = q('SELECT id, full_name FROM teachers ORDER BY full_name')->fetchAll();
}
json_out($out);
