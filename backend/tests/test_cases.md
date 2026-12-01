# UniHub — test cases

Automated: `php backend/tests/run_tests.php` (40 checks, needs a freshly seeded DB and the server running; see README).
Manual UI scenarios are listed at the bottom.

| # | Type | Scenario | Expected |
|---|------|----------|----------|
| T01 | valid | Register with valid data | 201, user created, password stored as hash |
| T02 | invalid | Register with an already used email | 422, error on `email` |
| T03 | missing | Register with empty/invalid fields | 422, errors on several fields |
| T04 | security | XSS payload `<script>` in first name | 422, nothing stored |
| T05 | invalid | Login with wrong password | 401, generic message (no user enumeration) |
| T06 | security | SQL injection in login (`' OR '1'='1`) | rejected, no session |
| T07 | valid | Login with correct data | 200, user + CSRF token |
| T08 | security | Login response never contains password/hash | pass |
| T09 | permissions | Anonymous opens `enrollments.php` | 401 |
| T10 | permissions | Student opens `admin/users.php` | 403 |
| T11 | permissions | Student opens `admin/reports.php` | 403 |
| T12 | security | POST without CSRF token | 403 |
| T13 | valid | Catalog search `algorithms` | ≥1 result |
| T14 | security | SQLi in search (`'; DROP TABLE courses;--`) | 200, 0 results, table intact |
| T15 | boundary | Search with no matches | 200, empty list, total 0 |
| T16 | boundary | `per_page=9999`, `page=-5` | clamped to ≤50 and ≥1 |
| T17 | invalid | Unknown `sort` value | falls back to default (whitelist) |
| T18 | invalid | `sort[]=x` (array instead of string) | no crash, 200 |
| T19 | business/DB | Enroll in a course | 201, row inserted (transaction + audit) |
| T20 | business | Enroll twice in the same course | 409 |
| T21 | business | Enroll in a course overlapping in time with an active one | 409 "Schedule conflict" |
| T22 | business | Enroll in a full course (LANG110, 6/6) | 409 "full" |
| T23 | invalid | Enroll with bad phone/group/format, no consent | 422, several field errors |
| T24 | invalid | Enroll in nonexistent course | 404 |
| T25 | business | Review without confirmed enrollment | 403 |
| T26 | permissions | Student sees only own enrollments | other user's rows absent |
| T27 | permissions | Cancel another user's enrollment by id | 404 |
| T28 | DB op | Cancel own enrollment | 200, status = cancelled, seat freed |
| T29 | business | Cancel it again | 404 |
| T30 | boundary | Rating 6 | 422 |
| T31 | valid | Review with confirmed enrollment | 201 |
| T32 | DB op | Admin creates a course (+ features, schedule, transaction) | 201 |
| T33 | boundary | Capacity 0 | 422 |
| T34 | invalid | Duplicate course code | 422 |
| T35 | DB op | Admin updates the course | 200 |
| T36 | DB op | Admin deletes a course without enrollments | 200 |
| T37 | business | Delete a course that has enrollments | 409 (FK RESTRICT + app check) |
| T38 | valid | Admin reports | 200 + data |
| T39 | business | Admin demotes himself | rejected |
| T40 | session | Logout, then call protected endpoint | 401 |

## Edge cases demonstrated (for the defense)

1. **Last seat race** — enrollment uses `SELECT … FOR UPDATE` on the course row inside a transaction, so two students cannot both get the last seat (T22 shows the full-course result).
2. **Schedule conflict** — T21: CS101 (Mon/Wed 09:00–10:30) and SCI130 overlap on Wednesday; the self-join query blocks the second enrollment.
3. **Injection / hostile input** — T04, T06, T14, T18: XSS in a name, SQLi in login and search, array instead of string. Nothing is executed, nothing crashes, output is always escaped on the client.
4. **Boundary values** — T15, T16, T30, T33: empty result, huge `per_page`, negative page, rating 6, capacity 0.
5. **Ownership** — T26/T27: guessing another user's enrollment id gives 404, not data.

## Manual UI checks
- Register → client-side errors appear instantly, server errors are mapped to the same fields.
- Catalog: typing in the search box updates results without reload; spinner, empty state and error state (stop MySQL to see the 503 error box).
- Student cannot open `admin.html` (redirected); admin sees the panel, can create/edit/delete courses, teachers, news, change enrollment status and user roles with confirm dialogs.
- Mobile 375px: burger menu works, no horizontal scroll.
