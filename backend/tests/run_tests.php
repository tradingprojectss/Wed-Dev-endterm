<?php
/**
 * UniHub API tests (CLI).  Usage:  php tests/run_tests.php [base_url]
 * Default base URL: http://127.0.0.1:8000/backend/api
 * Run on a freshly seeded DB (schema.sql + seed.sql). Creates its own temporary users/courses.
 */
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000/backend/api', '/');
$pass = 0; $fail = 0;

class Client {
    public string $jar; public string $csrf = '';
    function __construct() { $this->jar = tempnam(sys_get_temp_dir(), 'uh'); }
    function call(string $method, string $path, ?array $data = null, bool $withCsrf = true): array {
        global $base;
        $ch = curl_init($base . $path);
        $h = ['Accept: application/json'];
        if ($withCsrf && $this->csrf) $h[] = 'X-CSRF-Token: ' . $this->csrf;
        if ($data !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); }
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 15]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode((string) $raw, true) ?? ['_raw' => $raw]];
    }
    function boot(): void { [, $r] = $this->call('GET', '/auth/me.php'); $this->csrf = $r['csrf'] ?? ''; }
    function login(string $e, string $p): array { $r = $this->call('POST', '/auth/login.php', ['email' => $e, 'password' => $p]); $this->csrf = $r[1]['csrf'] ?? $this->csrf; return $r; }
}
function check(string $name, bool $ok, string $info = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  PASS  $name\n"; } else { $fail++; echo "  FAIL  $name  $info\n"; }
}
function section(string $t): void { echo "\n== $t ==\n"; }

$anon = new Client(); $anon->boot();
$email = 'test' . time() . '@example.com';

section('Registration & login');
[$c, $r] = $anon->call('POST', '/auth/register.php', ['first_name' => 'Test', 'last_name' => 'User', 'email' => $email, 'password' => 'Passw0rd1', 'confirm' => 'Passw0rd1']);
check('T01 register valid -> 201', $c === 201 && ($r['ok'] ?? false), "got $c " . json_encode($r));
[$c, $r] = $anon->call('POST', '/auth/register.php', ['first_name' => 'Test', 'last_name' => 'User', 'email' => $email, 'password' => 'Passw0rd1', 'confirm' => 'Passw0rd1']);
check('T02 register duplicate email -> 422', $c === 422 && isset($r['fields']['email']), "got $c");
[$c, $r] = $anon->call('POST', '/auth/register.php', ['first_name' => '', 'last_name' => 'X', 'email' => 'bad', 'password' => 'short', 'confirm' => 'x']);
check('T03 register invalid/missing fields -> 422 with field errors', $c === 422 && count($r['fields'] ?? []) >= 4, "got $c");
[$c, $r] = $anon->call('POST', '/auth/register.php', ['first_name' => '<script>alert(1)</script>', 'last_name' => 'User', 'email' => 'xss' . time() . '@example.com', 'password' => 'Passw0rd1', 'confirm' => 'Passw0rd1']);
check('T04 XSS payload in name rejected', $c === 422 && isset($r['fields']['first_name']), "got $c");

$u = new Client(); $u->boot();
[$c, $r] = $u->call('POST', '/auth/login.php', ['email' => $email, 'password' => 'wrongpass1']);
check('T05 login wrong password -> 401 generic message', $c === 401 && ($r['error'] ?? '') === 'Invalid email or password.', "got $c");
[$c, $r] = $u->call('POST', '/auth/login.php', ['email' => "' OR '1'='1", 'password' => "' OR '1'='1"]);
check('T06 SQL injection in login rejected (422/401)', in_array($c, [401, 422], true) && !($r['ok'] ?? false), "got $c");
[$c, $r] = $u->login($email, 'Passw0rd1');
check('T07 login valid -> 200 + user', $c === 200 && ($r['user']['email'] ?? '') === $email);
check('T08 password hash never exposed', !str_contains(json_encode($r), 'password'));

section('Auth / permissions');
[$c] = $anon->call('GET', '/enrollments.php');
check('T09 anonymous -> protected endpoint = 401', $c === 401, "got $c");
[$c] = $u->call('GET', '/admin/users.php');
check('T10 student -> admin endpoint = 403', $c === 403, "got $c");
[$c] = $u->call('GET', '/admin/reports.php?report=faculty');
check('T11 student -> admin reports = 403', $c === 403, "got $c");
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 4], false);
check('T12 POST without CSRF token -> 403', $c === 403, "got $c");

section('Catalog: search / filter / sort / pagination');
[$c, $r] = $u->call('GET', '/courses.php?q=algorithms');
check('T13 search finds course', $c === 200 && count($r['courses'] ?? []) >= 1);
[$c, $r] = $u->call('GET', "/courses.php?q=" . urlencode("'; DROP TABLE courses;--"));
check('T14 SQLi payload in search -> 200, 0 results, table intact', $c === 200 && count($r['courses'] ?? [1]) === 0);
[$c, $r] = $u->call('GET', '/courses.php?q=zzzzqqq');
check('T15 empty result set handled', $c === 200 && ($r['ok'] ?? false) && ($r['total'] ?? -1) === 0);
[$c, $r] = $u->call('GET', '/courses.php?per_page=9999&page=-5');
check('T16 boundary: per_page clamped to 50, page >= 1', $c === 200 && ($r['per_page'] ?? 0) <= 50 && ($r['page'] ?? 0) >= 1);
[$c, $r] = $u->call('GET', '/courses.php?sort=title;DROP');
check('T17 unknown sort key falls back safely', $c === 200);
[$c, $r] = $u->call('GET', '/courses.php?sort[]=x');
check('T18 array in query param does not crash', $c === 200, "got $c");

section('Enrollment business logic');
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 1, 'phone' => '+77011234567', 'group_label' => 'A', 'format' => 'Online', 'agree' => true]);
check('T19 enroll valid -> 201', $c === 201, "got $c " . json_encode($r));
$enrId = $r['id'] ?? 0;
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 1, 'phone' => '+77011234567', 'group_label' => 'A', 'format' => 'Online', 'agree' => true]);
check('T20 enroll duplicate -> 409', $c === 409, "got $c");
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 12, 'phone' => '+77011234567', 'group_label' => 'A', 'format' => 'Online', 'agree' => true]);
check('T21 schedule conflict (CS101 vs SCI130) -> 409', $c === 409 && str_contains($r['error'] ?? '', 'conflict'), "got $c " . ($r['error'] ?? ''));
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 10, 'phone' => '+77011234567', 'group_label' => 'A', 'format' => 'Online', 'agree' => true]);
check('T22 course is full -> 409', $c === 409 && str_contains($r['error'] ?? '', 'full'), "got $c " . ($r['error'] ?? ''));
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 4, 'phone' => '12', 'group_label' => 'Z', 'format' => 'x', 'agree' => false]);
check('T23 enroll invalid input -> 422', $c === 422 && count($r['fields'] ?? []) >= 3, "got $c");
[$c, $r] = $u->call('POST', '/enrollments.php', ['course_id' => 999999, 'phone' => '+77011234567', 'group_label' => 'A', 'format' => 'Online', 'agree' => true]);
check('T24 enroll nonexistent course -> 404', $c === 404, "got $c");
[$c, $r] = $u->call('POST', '/reviews.php', ['course_id' => 1, 'rating' => 5]);
check('T25 review without confirmed enrollment -> 403', $c === 403, "got $c");

section('Ownership (no access to other users data)');
$s = new Client(); $s->boot(); $s->login('student@unihub.kz', 'Student123');
[$c, $r] = $s->call('GET', '/enrollments.php');
$ids = array_column($r['enrollments'] ?? [], 'id');
check('T26 seed student sees only own enrollments', $c === 200 && count($ids) === 2 && !in_array($enrId, $ids));
[$c] = $s->call('POST', '/enrollment_cancel.php', ['id' => $enrId]);
check('T27 cancelling someone else\'s enrollment -> 404', $c === 404, "got $c");
[$c] = $u->call('POST', '/enrollment_cancel.php', ['id' => $enrId]);
check('T28 cancelling own enrollment -> 200', $c === 200, "got $c");
[$c] = $u->call('POST', '/enrollment_cancel.php', ['id' => $enrId]);
check('T29 cancelling again -> 404', $c === 404, "got $c");
[$c, $r] = $s->call('POST', '/reviews.php', ['course_id' => 1, 'rating' => 6]);
check('T30 boundary: rating 6 rejected -> 422', $c === 422, "got $c");
[$c, $r] = $s->call('POST', '/reviews.php', ['course_id' => 1, 'rating' => 4, 'comment' => 'Good course']);
check('T31 review with confirmed enrollment -> 201', $c === 201, "got $c");

section('Admin CRUD & business rules');
$a = new Client(); $a->boot(); $a->login('admin@unihub.kz', 'Admin123');
$course = ['code' => 'TST' . random_int(100, 999), 'title' => 'Test Course', 'level' => 'Beginner', 'credits' => 3, 'capacity' => 5,
    'description' => 'A temporary course created by the automated tests.', 'features' => "One\nTwo", 'days' => [5], 'start' => '16:00', 'end' => '17:00',
    'faculty_id' => 1, 'teacher_id' => 1, 'semester_id' => 1, 'room_id' => 12];
[$c, $r] = $a->call('POST', '/admin/courses.php', $course);
check('T32 admin creates course -> 201', in_array($c, [200, 201], true) && ($r['ok'] ?? false), "got $c " . json_encode($r));
$newId = $r['id'] ?? 0;
[$c, $r] = $a->call('POST', '/admin/courses.php', array_merge($course, ['capacity' => 0]));
check('T33 boundary: capacity 0 rejected -> 422', $c === 422 && isset($r['fields']['capacity']), "got $c");
[$c, $r] = $a->call('POST', '/admin/courses.php', $course);
check('T34 duplicate course code -> 422', $c === 422 && isset($r['fields']['code']), "got $c");
[$c, $r] = $a->call('PUT', '/admin/courses.php', array_merge($course, ['id' => $newId, 'title' => 'Test Course Renamed']));
check('T35 admin updates course', $c === 200, "got $c " . json_encode($r));
[$c, $r] = $a->call('DELETE', '/admin/courses.php?id=' . $newId, ['id' => $newId]);
check('T36 admin deletes course (no enrollments)', $c === 200, "got $c " . json_encode($r));
[$c, $r] = $a->call('DELETE', '/admin/courses.php?id=1', ['id' => 1]);
check('T37 delete course that has enrollments -> 409', $c === 409, "got $c");
[$c, $r] = $a->call('GET', '/admin/reports.php?report=faculty');
check('T38 admin report returns data', $c === 200 && ($r['ok'] ?? false));
[$c, $r] = $a->call('PUT', '/admin/users.php', ['id' => 1, 'role' => 'student']);
check('T39 admin cannot demote themselves', in_array($c, [400, 403, 409, 422], true), "got $c");

section('Logout');
[$c] = $u->call('POST', '/auth/logout.php', []);
[$c2] = $u->call('GET', '/enrollments.php');
check('T40 after logout protected endpoint = 401', $c2 === 401, "got $c2");

echo "\nResult: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
