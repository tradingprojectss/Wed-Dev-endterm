<?php
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
allow(['GET']);
require_admin();

/*
 * Admin statistics. Every query below is shown in the admin panel (Dashboard / Reports).
 * They cover: multi-table JOIN, LEFT JOIN, subqueries, COUNT/AVG/SUM/MAX, GROUP BY, HAVING, date-based filtering.
 */
$A = ACTIVE_STATUSES;

// KPIs (aggregate subqueries)
$kpi = q("SELECT (SELECT COUNT(*) FROM users WHERE role_id = (SELECT id FROM roles WHERE name = 'student')) AS students,
                 (SELECT COUNT(*) FROM courses) AS courses,
                 (SELECT COUNT(*) FROM enrollments) AS enrollments,
                 (SELECT COUNT(*) FROM enrollments WHERE status = 'pending') AS pending,
                 (SELECT ROUND(AVG(rating), 2) FROM reviews) AS avg_rating,
                 (SELECT COUNT(*) FROM messages) AS messages")->fetch();

// R1: enrollments, credits and students per faculty — 4 tables, COUNT + SUM + COUNT DISTINCT, GROUP BY
$byFaculty = q("SELECT f.name AS faculty, COUNT(e.id) AS enrollments, COUNT(DISTINCT e.user_id) AS students, COALESCE(SUM(c.credits), 0) AS credits
                  FROM faculties f
                  LEFT JOIN courses c     ON c.faculty_id = f.id
                  LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN $A
                 GROUP BY f.id, f.name
                 ORDER BY enrollments DESC")->fetchAll();

// R2: top teachers by average rating — LEFT JOIN, AVG, COUNT, GROUP BY, HAVING
$topTeachers = q("SELECT t.full_name AS teacher, f.name AS faculty, COUNT(DISTINCT c.id) AS courses,
                         COUNT(r.id) AS reviews, ROUND(AVG(r.rating), 2) AS avg_rating
                    FROM teachers t
                    JOIN faculties f ON f.id = t.faculty_id
                    JOIN courses c   ON c.teacher_id = t.id
                    LEFT JOIN reviews r ON r.course_id = c.id
                   GROUP BY t.id, t.full_name, f.name
                  HAVING COUNT(r.id) >= 2
                   ORDER BY avg_rating DESC, reviews DESC
                   LIMIT 5")->fetchAll();

// R3: course fill rate + date of the latest enrollment — JOIN, LEFT JOIN, SUM, MAX, subquery-free GROUP BY
$fill = q("SELECT c.code, c.title, c.capacity, COUNT(e.id) AS taken,
                  ROUND(COUNT(e.id) / c.capacity * 100) AS fill_percent,
                  MAX(e.created_at) AS last_enrollment
             FROM courses c
             LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN $A
            GROUP BY c.id, c.code, c.title, c.capacity
            ORDER BY fill_percent DESC, c.code")->fetchAll();

// R4: courses nobody has enrolled in (anti-join with LEFT JOIN ... IS NULL)
$empty = q("SELECT c.code, c.title, f.name AS faculty
              FROM courses c
              JOIN faculties f ON f.id = c.faculty_id
              LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN $A
             WHERE e.id IS NULL
             ORDER BY c.code")->fetchAll();

// R5: enrollments per month for the last 6 months (date-based) with status split
$monthly = q("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total,
                     SUM(status = 'confirmed') AS confirmed, SUM(status = 'pending') AS pending,
                     SUM(status IN ('cancelled', 'rejected')) AS closed
                FROM enrollments
               WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
               GROUP BY month
               ORDER BY month")->fetchAll();

// R6: most active students — those with more active courses than the average student (subquery in HAVING)
$busy = q("SELECT CONCAT(u.first_name, ' ', u.last_name) AS student, u.email, COUNT(e.id) AS active_courses, SUM(c.credits) AS credits
             FROM users u
             JOIN enrollments e ON e.user_id = u.id AND e.status IN $A
             JOIN courses c     ON c.id = e.course_id
            GROUP BY u.id, u.first_name, u.last_name, u.email
           HAVING COUNT(e.id) > (SELECT AVG(cnt) FROM (SELECT COUNT(*) AS cnt FROM enrollments WHERE status IN $A GROUP BY user_id) per_user)
            ORDER BY active_courses DESC, credits DESC
            LIMIT 8")->fetchAll();

// R7: status breakdown
$status = q("SELECT status, COUNT(*) AS total FROM enrollments GROUP BY status ORDER BY total DESC")->fetchAll();

$ints = function (array $rows, array $keys): array {
    foreach ($rows as &$r) foreach ($keys as $k) if (isset($r[$k])) $r[$k] = (int) $r[$k];
    return $rows;
};
$kpi = array_map(fn($v) => $v === null ? null : $v + 0, $kpi);

json_out(['ok' => true, 'kpi' => $kpi,
    'by_faculty'   => $ints($byFaculty, ['enrollments', 'students', 'credits']),
    'top_teachers' => $ints($topTeachers, ['courses', 'reviews']),
    'fill'         => $ints($fill, ['capacity', 'taken', 'fill_percent']),
    'empty'        => $empty,
    'monthly'      => $ints($monthly, ['total', 'confirmed', 'pending', 'closed']),
    'busy'         => $ints($busy, ['active_courses', 'credits']),
    'status'       => $ints($status, ['total']),
]);
