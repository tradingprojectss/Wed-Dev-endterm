# UniHub — University Website (End-term project)

PHP 8.1+ · MySQL/MariaDB · vanilla JS (Fetch/AJAX) · HTML/CSS

```
frontend/   static pages (HTML, CSS, JS, images)
backend/    PHP JSON API, config, SQL (schema, seed, queries), tests
```

## Test accounts
| Role | Email | Password |
|------|-------|----------|
| Admin | admin@unihub.kz | Admin123 |
| Student | student@unihub.kz | Student123 |
(25 more seeded students use `Student123`.)

## Setup (5 minutes)

1. **Requirements:** PHP 8.1+ with `pdo_mysql`, `mbstring`, `fileinfo`; MySQL 5.7+/8 or MariaDB 10.4+.
2. **Create the database** (creates DB `unihub`, 14 tables, test data):
   ```bash
   mysql -u root -p < backend/sql/schema.sql
   mysql -u root -p < backend/sql/seed.sql
   ```
   Or import both files in phpMyAdmin (schema first, then seed).
3. **DB credentials.** Either set env vars `UNIHUB_DB_HOST, UNIHUB_DB_PORT, UNIHUB_DB_NAME, UNIHUB_DB_USER, UNIHUB_DB_PASS`, or copy `backend/config/config.php` values into `backend/config/config.local.php` (it overrides the defaults; defaults are root with empty password on 127.0.0.1:3306). MAMP: root/root. Recommended: a dedicated user:
   ```sql
   CREATE USER 'unihub'@'localhost' IDENTIFIED BY 'unihub_pass';
   GRANT ALL ON unihub.* TO 'unihub'@'localhost';
   ```
4. **Run.**
   - *Built-in server (macOS/Linux):* from the project root
     ```bash
     UNIHUB_DB_USER=unihub UNIHUB_DB_PASS=unihub_pass php -S 127.0.0.1:8000 -t .
     ```
     open http://127.0.0.1:8000/frontend/index.html
   - *XAMPP/MAMP:* copy the project folder into `htdocs`, open `http://localhost/unihub/frontend/index.html`.
   The frontend finds the API automatically (`/backend/api`) from its own URL; to point elsewhere edit `frontend/js/config.js`.
5. **Tests:** `php backend/tests/run_tests.php` (server must be running; re-import schema+seed before re-running for a clean state).

## Deployment (shared hosting, e.g. InfinityFree)
Upload `frontend/` and `backend/` side by side, create a MySQL DB in the hosting panel, import `schema.sql` (remove the `CREATE DATABASE/USE` lines if the panel forces its own DB name) and `seed.sql`, put the credentials in `backend/config/config.local.php`. Make sure `backend/uploads/avatars` is writable. Keep `UNIHUB_DEBUG` off.

## Pages (13)
index, about, faculties, courses (catalog), course (details + reviews), enroll, confirmation, schedule, news, contact, login, register, profile, admin (dashboard, enrollments, courses, teachers, news, users, reports), privacy, terms.

## Requirements coverage
| Requirement | Where |
|---|---|
| Registration / login / logout / profile | `api/auth/*`, `api/profile.php`, `api/avatar.php` |
| Sessions + roles (student / admin) | `lib/bootstrap.php` (`require_login`, `require_admin`), `data-guard` on pages |
| Full CRUD | admin: courses, teachers, news, users, enrollments; student: enrollments, profile, reviews |
| Search / filter / sort / pagination | `api/courses.php`, `api/news.php`, admin lists |
| DB: 14 tables, PK/FK/constraints, seed | `backend/sql/schema.sql`, `seed.sql` |
| ≥8 non-trivial queries (JOIN, LEFT JOIN, subqueries, aggregates, GROUP BY/HAVING, date stats) | `backend/sql/queries.sql` (Q1–Q10 with the endpoint that uses each); shown in catalog and admin Reports |
| Transactions | enrollment (row lock, seats, duplicates, schedule conflict), course create/update, enrollment status change |
| JS features, DOM, events, validation | `frontend/js/*` (live search with debounce, client validation, confirm dialogs, tabs, burger menu) |
| AJAX/Fetch + JSON, loading/empty/error states | `frontend/js/api.js`, all JSON endpoints, partial updates without reload |
| Security | PDO prepared statements (no emulation), `password_hash`, output escaping + JSON hex flags, CSRF token on all non-GET, `session_regenerate_id`, httponly+SameSite cookie, ownership checks (`AND user_id = ?`), whitelisted ORDER BY, upload checks (finfo, random name, PHP disabled in uploads), brute-force lock, no error leaks |
| Testing | `backend/tests/run_tests.php`, `test_cases.md` (40 checks, 5 edge cases) |

## Notes
- Login shows one generic message ("Invalid email or password") on purpose, so attackers can't learn which emails exist.
- `backend/uploads/.htaccess` works on Apache; with `php -S` uploads are only validated, not protected by it.
- Team: split by area (frontend pages / auth + profile / admin + SQL), commit often with your own names so the git history shows individual contributions.
