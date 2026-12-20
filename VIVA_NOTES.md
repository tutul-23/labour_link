# Viva Preparation Notes — Labour Link

### 1. What problem does Labour Link solve?
**Answer:** Construction contractors traditionally track site workers, attendance, task progress, and daily wages in paper registers, which causes calculation errors, duplicate entries, and delayed payroll. **Labour Link** digitizes workforce registration, attendance, project/task allocation, wage calculation, and performance analytics in a single web application.

### 2. Why did you choose PHP 8 with PDO instead of `mysqli` or a heavy framework?
**Answer:** Using core PHP 8 with PDO keeps the codebase lightweight, dependency-free, and easy to deploy on XAMPP while providing strong security via prepared statements (`ATTR_EMULATE_PREPARES => false`), exception-based error handling, and database portability.

### 3. How does Labour Link prevent SQL Injection?
**Answer:** Every database query receiving user input uses PDO prepared statements with parameterized placeholders (`?`), separating SQL structure from data values so user input can never alter query syntax.

### 4. How is Cross-Site Scripting (XSS) prevented?
**Answer:** All dynamic values rendered in HTML templates pass through the `e()` helper in `includes/functions.php`, which wraps `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.

### 5. How are forms protected against Cross-Site Request Forgery (CSRF)?
**Answer:** `csrf_token()` generates a 256-bit random per-session token via `random_bytes(32)`. Every POST form embeds `csrf_field()`, and every POST handler calls `verify_csrf()`, which compares tokens in constant time with `hash_equals()`.

### 6. How does authentication and session security work?
**Answer:** Passwords are stored as bcrypt hashes using `password_hash()` and verified with `password_verify()`. On login (`auth/login.php`), `session_regenerate_id(true)` rotates the session ID to prevent session fixation, and session cookies use `httponly` and `samesite=Lax`. Every internal page includes `includes/auth_guard.php` at the top.

### 7. How are unique worker codes (`LL-0001`) generated?
**Answer:** `generate_worker_code()` queries the maximum numeric suffix matching `^LL-[0-9]+$` in `workers`, increments it by 1, and formats it with `sprintf('LL-%04d', $next)`. A `UNIQUE` constraint on `workers.worker_code` guarantees uniqueness at the database level.

### 8. How do you ensure editing daily attendance does not create duplicate rows?
**Answer:** The `attendance` table has a composite `UNIQUE KEY uq_attendance_worker_date (worker_id, attendance_date)`. In `attendance/index.php`, the save handler executes `INSERT INTO attendance ... ON DUPLICATE KEY UPDATE project_id = VALUES(project_id), status = VALUES(status)` inside a PDO transaction.

### 9. How are wages calculated, and how do you prevent duplicate payroll runs?
**Answer:** In `wages/index.php`, attendance rows within `[period_start, period_end]` are summed with `present = 1.0`, `half_day = 0.5`, and `absent = 0.0`, then multiplied by the worker's `categories.daily_wage`. The `wages` table has `UNIQUE KEY uq_wages_worker_period (worker_id, period_start, period_end)`, and the generator skips any worker who already has a wage record for that exact period.

### 10. How does automatic task delay detection work?
**Answer:** `sync_overdue_tasks()` in `includes/functions.php` runs before rendering the dashboard, task board, projects list, and worker profiles. It executes an `UPDATE` on `tasks` setting `status = 'delayed'` wherever `status IN ('pending', 'in_progress') AND deadline < CURDATE()`.

### 11. How is worker availability kept synchronized with project assignments?
**Answer:** Whenever workers are assigned or unassigned in `projects/assign.php` (or when a project's status is edited or deleted), `sync_worker_availability()` checks whether the worker belongs to any `planned` or `ongoing` project in `project_workers` and updates `workers.availability` to `assigned` or `available` (preserving `on_leave` if set).

### 12. How is the On-Time Completion Rate calculated on the Worker Profile page?
**Answer:** In `workers/profile.php`, among all tasks with `status = 'completed'` for that worker, we count how many satisfy `completed_date <= deadline` and compute `(onTimeCompleted / completedTasks) * 100`.

### 13. Why is `BASE_URL` computed dynamically in `config/db.php`?
**Answer:** By comparing `realpath(__DIR__ . '/..')` against `$_SERVER['DOCUMENT_ROOT']`, the app automatically works whether placed in `htdocs/labourlink`, `htdocs/labour link`, or a virtual host root without hardcoding URLs.

### 14. What referential integrity (`ON DELETE`) rules are used in the schema?
**Answer:** `workers.category_id` uses `ON DELETE RESTRICT` so a trade category cannot be accidentally deleted while workers depend on it. `project_workers`, `tasks`, and `wages` use `ON DELETE CASCADE` for child cleanup, while `attendance.project_id` uses `ON DELETE SET NULL` so historical attendance logs remain intact even if a site is removed.

### 15. How are reports and charts implemented without paid services?
**Answer:** All 4 dashboard charts use **Chart.js** via CDN fed by aggregated PDO SQL queries. Printable reports use CSS `@media print` rules (hiding navigation/buttons), and spreadsheet exports stream standard CSV files directly from PHP using `fputcsv()`.
