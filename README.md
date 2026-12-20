# Labour Link – Construction Workforce Management System

**Labour Link** is a complete, admin-facing web application built with **PHP 8 (PDO)**, **MySQL**, **Bootstrap 5**, **vanilla JavaScript**, and **Chart.js**. It replaces manual site registers for construction companies by centralizing worker registration, trade wage categories, project assignments, task tracking, daily/monthly attendance, automated wage calculation, worker performance profiles, and management reports.

---

## XAMPP Setup Instructions

1. **Copy the Project Folder**
   - Place the project folder inside your XAMPP `htdocs` directory as `htdocs/labourlink` (e.g., `C:\xampp\htdocs\labourlink`).
   - *(Note: Dynamic `BASE_URL` detection in `config/db.php` automatically adapts if the folder is named `labourlink` or `labour link`.)*

2. **Start Apache and MySQL**
   - Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.

3. **Create & Import the Database (`labourlink`)**
   - Open **phpMyAdmin** at `http://localhost/phpmyadmin` (or use the MySQL CLI).
   - Import `database/schema.sql` first — this creates the `labourlink` database and all 8 tables with primary keys, foreign keys, indexes, and `ON DELETE` rules.
   - Import `database/seed.sql` next — this populates the default admin account, 6 trade categories, 50 sample workers (`LL-0001` to `LL-0050`), 4 projects, ~30 days of attendance, 40 tasks, and sample wage records.

   **CLI Alternative (PowerShell / Terminal):**
   ```powershell
   Get-Content -Raw "database/schema.sql" | C:\xampp\mysql\bin\mysql.exe -u root
   Get-Content -Raw "database/seed.sql"   | C:\xampp\mysql\bin\mysql.exe -u root
   ```

4. **Configure Database Connection (Optional)**
   - Default XAMPP credentials (`host: 127.0.0.1`, `dbname: labourlink`, `user: root`, `password: ''`) are configured in `config/db.php`. Update them if your local MySQL uses a custom password or port.

5. **Open in Browser & Sign In**
   - Visit `http://localhost/labourlink/` (or `http://localhost/labour%20link/` if kept in `labour link`).
   - **Username:** `admin`
   - **Password:** `admin123`

---

## Folder Structure

```text
labourlink/
├── config/
│   └── db.php                # PDO database connection, session bootstrap, dynamic BASE_URL
├── includes/
│   ├── auth_guard.php        # Protects all internal pages; redirects unauthenticated users
│   ├── functions.php         # CSRF tokens, escaping (e), flash messages, code gen, task/availability sync
│   ├── header.php            # Shared HTML head, top navbar, flash alerts
│   ├── sidebar.php           # Responsive desktop + mobile offcanvas navigation
│   └── footer.php            # Shared footer & Bootstrap JS bundle
├── auth/
│   ├── login.php             # Admin login with password_verify & session_regenerate_id
│   └── logout.php            # Session destroy & safe cookie cleanup
├── workers/
│   ├── index.php             # Searchable, filterable, paginated workforce directory
│   ├── create.php            # Register new worker (auto LL-0001 code, 10-digit & duplicate phone check)
│   ├── edit.php              # Edit worker record
│   ├── delete.php            # POST-only worker activate/deactivate & delete handler
│   ├── profile.php           # Worker performance profile (attendance, tasks, on-time rate, wages)
│   └── categories.php        # Trade categories & INR daily wage CRUD
├── projects/
│   ├── index.php             # Projects/sites list with worker & task counts
│   ├── create.php            # Create new project
│   ├── edit.php              # Edit project & sync worker availability
│   ├── delete.php            # POST-only delete project
│   └── assign.php            # Multi-select worker assignment & unassignment
├── tasks/
│   ├── index.php             # Filterable task board with quick progress/status update
│   ├── create.php            # Create & assign task
│   ├── edit.php              # Edit task details
│   ├── update_status.php     # POST-only quick status/progress update
│   └── delete.php            # POST-only delete task
├── attendance/
│   ├── index.php             # Daily attendance marking ("Mark All Present", upsert on edit)
│   └── view.php              # Weekly, monthly & custom period attendance grid + working days sum
├── wages/
│   ├── index.php             # Wage generator (half-day = 0.5) & single/bulk Paid/Pending controls
│   └── report.php            # Filterable wage statement with print view & CSV export
├── reports/
│   └── index.php             # Central printable & CSV export hub (Workers, Attendance, Tasks, Wages)
├── assets/
│   ├── css/style.css         # Custom construction-themed palette (Dark Slate + Safety Orange)
│   ├── js/app.js             # Form validation, delete confirmations, attendance shortcuts
│   └── img/logo.svg          # Chain-link SVG brand logo for Labour Link
├── database/
│   ├── schema.sql            # 8-table MySQL schema
│   └── seed.sql              # Realistic relative-date sample dataset (50 workers, 40 tasks, 30d attendance)
├── docs/
│   ├── er_diagram.md         # Mermaid ER diagram
│   ├── data_flow.md          # System data flow overview
│   └── test_cases.md         # Functional & security test-case table
├── index.php                 # Admin Dashboard (6 KPI cards + 4 Chart.js charts + delayed tasks)
├── README.md                 # Setup & project documentation
└── VIVA_NOTES.md             # 15 viva questions and answers
```

---

## Key Features

- **Session Authentication**: Single Admin role protected via `password_hash()` / `password_verify()`, `session_regenerate_id(true)` on login, CSRF tokens on every POST form, and a central `auth_guard.php`.
- **Workforce & Category Management**: Auto-generated sequential worker codes (`LL-0001`), strict 10-digit unique phone validation, search/category/status filtering, pagination, soft status toggle (active/inactive), and category daily wage CRUD.
- **Projects & Task Assignment**: Multi-worker site assignment with duplicate prevention (`UNIQUE(project_id, worker_id)`), automatic worker `availability` sync, task progress tracking, and automatic `delayed` flagging when deadlines pass.
- **Attendance Tracking**: One-submit daily attendance for all active workers with `"Mark All Present"` shortcut and `ON DUPLICATE KEY UPDATE` upsert behavior (no duplicates when editing a day), plus weekly, monthly, and custom period grids.
- **Wage Calculation & Payroll**: Period-based wage calculation (`days_present * daily_wage`, where `half_day = 0.5`), duplicate-safe generation, single and bulk `Paid` / `Pending` status toggles, and printable/CSV reports.
- **Worker Performance Profiles**: Lookup by `worker_id` or `worker_code`, displaying attendance rate, full task history, completed vs delayed counts, on-time completion rate, and wage history.
- **Executive Dashboard & Reports**: 6 live KPI cards, 4 interactive Chart.js charts (7-day attendance trend, category distribution, task status distribution, monthly wage expense), and centralized printable/CSV exports.

---

## Assumptions

- **Single Admin Role**: As specified, only one administrator role exists; there is no worker self-service portal.
- **INR Currency & Daily Wage Basis**: All wages are calculated in Indian Rupees (INR `₹`) using the worker's current category `daily_wage` rate at the time of payroll generation, where `present = 1.0` day, `half_day = 0.5` day, and `absent = 0.0` day.
- **Zero-Day Wage Generation**: When generating wages for a period, workers with `0` recorded working days in that period are skipped so empty ₹0.00 stubs are not created.
- **Dynamic Seed Dates**: `database/seed.sql` uses MySQL `CURDATE()` expressions so that the 30-day attendance history, current-month wages, and delayed tasks remain realistic regardless of the date the database is imported.
- **Dynamic Folder Base URL**: `config/db.php` derives `BASE_URL` automatically from `$_SERVER['DOCUMENT_ROOT']` so the application runs cleanly under `/labourlink`, `/labour link`, or a virtual host root without manual URL edits.
