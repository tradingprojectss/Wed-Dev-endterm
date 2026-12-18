USE unihub;

SELECT c.id, c.code, c.title, f.name AS faculty, t.full_name AS teacher,
       ROUND(AVG(r.rating), 1) AS avg_rating, COUNT(r.id) AS reviews,
       c.capacity - (SELECT COUNT(*) FROM enrollments e
                      WHERE e.course_id = c.id AND e.status IN ('pending','confirmed')) AS seats_left
  FROM courses c
  JOIN faculties f ON f.id = c.faculty_id
  JOIN teachers  t ON t.id = c.teacher_id
  LEFT JOIN reviews r ON r.course_id = c.id
 WHERE (c.title LIKE '%data%' OR c.code LIKE '%data%' OR t.full_name LIKE '%data%')
   AND c.level IN ('Intermediate', 'Advanced')
 GROUP BY c.id, c.code, c.title, f.name, t.full_name, c.capacity
HAVING seats_left > 0
 ORDER BY avg_rating DESC, c.title;

SELECT f.id, f.name, COUNT(c.id) AS courses
  FROM faculties f LEFT JOIN courses c ON c.faculty_id = f.id
 GROUP BY f.id, f.name ORDER BY courses DESC;

SELECT f.name AS faculty, COUNT(e.id) AS enrollments, COUNT(DISTINCT e.user_id) AS students, COALESCE(SUM(c.credits), 0) AS credits
  FROM faculties f
  LEFT JOIN courses c     ON c.faculty_id = f.id
  LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN ('pending','confirmed')
 GROUP BY f.id, f.name ORDER BY enrollments DESC;

SELECT t.full_name AS teacher, f.name AS faculty, COUNT(DISTINCT c.id) AS courses, COUNT(r.id) AS reviews, ROUND(AVG(r.rating), 2) AS avg_rating
  FROM teachers t
  JOIN faculties f ON f.id = t.faculty_id
  JOIN courses c   ON c.teacher_id = t.id
  LEFT JOIN reviews r ON r.course_id = c.id
 GROUP BY t.id, t.full_name, f.name
HAVING COUNT(r.id) >= 2
 ORDER BY avg_rating DESC, reviews DESC LIMIT 5;

SELECT c.code, c.title, c.capacity, COUNT(e.id) AS taken, ROUND(COUNT(e.id) / c.capacity * 100) AS fill_percent, MAX(e.created_at) AS last_enrollment
  FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN ('pending','confirmed')
 GROUP BY c.id, c.code, c.title, c.capacity ORDER BY fill_percent DESC;

SELECT c.code, c.title, f.name AS faculty
  FROM courses c JOIN faculties f ON f.id = c.faculty_id
  LEFT JOIN enrollments e ON e.course_id = c.id AND e.status IN ('pending','confirmed')
 WHERE e.id IS NULL;

SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total,
       SUM(status = 'confirmed') AS confirmed, SUM(status = 'pending') AS pending, SUM(status IN ('cancelled','rejected')) AS closed
  FROM enrollments WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
 GROUP BY month ORDER BY month;

SELECT CONCAT(u.first_name, ' ', u.last_name) AS student, COUNT(e.id) AS active_courses, SUM(c.credits) AS credits
  FROM users u
  JOIN enrollments e ON e.user_id = u.id AND e.status IN ('pending','confirmed')
  JOIN courses c     ON c.id = e.course_id
 GROUP BY u.id, u.first_name, u.last_name
HAVING COUNT(e.id) > (SELECT AVG(cnt) FROM (SELECT COUNT(*) AS cnt FROM enrollments WHERE status IN ('pending','confirmed') GROUP BY user_id) per_user)
 ORDER BY active_courses DESC LIMIT 8;

SELECT c2.code, c2.title
  FROM course_schedule new_s
  JOIN course_schedule s2 ON s2.weekday = new_s.weekday AND new_s.start_time < s2.end_time AND s2.start_time < new_s.end_time
  JOIN courses c2    ON c2.id = s2.course_id AND c2.semester_id = (SELECT semester_id FROM courses WHERE id = 12) AND c2.id <> 12
  JOIN enrollments e ON e.course_id = c2.id AND e.user_id = 2 AND e.status IN ('pending','confirmed')
 WHERE new_s.course_id = 12;

SELECT cs.weekday, cs.start_time, cs.end_time, c.code, c.title, r.name AS room
  FROM enrollments e
  JOIN courses c          ON c.id = e.course_id
  JOIN course_schedule cs ON cs.course_id = c.id
  JOIN rooms r            ON r.id = cs.room_id
 WHERE e.user_id = 2 AND e.status IN ('pending','confirmed')
 ORDER BY cs.weekday, cs.start_time;
