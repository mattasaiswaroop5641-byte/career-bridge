# CareerBridge – PHP Backend & REST API

Backend REST API for **CareerBridge – Mini Job Portal**, built with **PHP 8.2+**, **MySQL 8**, and **PDO** for a decoupled React + TypeScript frontend (`http://localhost:5173`).

---

## Architecture Overview

```text
careerbridge-backend/
├── api/v1/
│   ├── routes/         # Endpoint route definitions (Phase 2+)
│   ├── controllers/    # HTTP request/response handlers (Phase 3+)
│   ├── middleware/     # Auth, Role, and CSRF middleware (Phase 3+)
│   ├── services/       # Business logic, Jooble & Adzuna cURL services (Phase 5–8)
│   ├── validators/     # Input & upload validation rules (Phase 3+)
│   └── responses/      # Standardized JSON response helpers (Phase 2)
├── config/             # Environment, database & external API credentials (blocked from HTTP)
├── includes/           # Bootstrap & shared utilities (blocked from HTTP)
├── storage/
│   ├── logs/           # Application & API error logs (blocked from HTTP)
│   └── resumes/        # Private uploaded resumes (blocked from direct HTTP)
├── database/
│   ├── schema.sql      # MySQL 8 normalized schema (12 tables)
│   └── seed.sql        # Reference categories seed
├── tests/              # Backend API & security verification scripts (Phase 10)
├── .htaccess           # Apache rewrite rules to /api/v1/index.php + directory hardening
├── .gitignore
└── composer.json
```

---

## Database Design (`database/schema.sql`)

Uses **MySQL 8** (`InnoDB`, `utf8mb4_unicode_ci`) with native `JSON` columns for flexible lists (`skills`, `requirements`, `benefits`, `education`, `preferred_job_types`, `provider_metadata`, `details`) and standard relational columns for all searchable/indexed fields.

### Tables Implemented

1. `users` – Core user accounts (`student`, `employer`, `admin`) with `password_hash` and unique email.
2. `password_resets` – Hashed one-time reset tokens (`SHA-256`) with expiry and used timestamps.
3. `job_seeker_profiles` – 1:1 student profile details, JSON skills/education.
4. `employer_profiles` – 1:1 company profile with unique slug and verification status.
5. `categories` – Admin-managed job categories.
6. `jobs` – Unified table for `employer`, `jooble`, and `adzuna` listings:
   - Separates `moderation_status` (`pending`, `approved`, `rejected`) from `availability_status` (`unverified`, `open_confirmed`, `closed`, `expired`).
   - Enforces `UNIQUE (source, external_id)` while allowing multiple employer jobs with `external_id = NULL`.
   - Enforces `CHECK` constraints for salary range (`salary_max >= salary_min`) and source integrity.
   - Includes `FULLTEXT` index on `(title, company_name, location, description)` for keyword search.
7. `resumes` – Private resume metadata pointing to `storage/resumes/`.
8. `applications` – Applications with `UNIQUE (job_id, student_id)` preventing duplicates.
9. `saved_jobs` – Candidate wishlist with `UNIQUE (user_id, job_id)`.
10. `notifications` – In-app user notifications.
11. `admin_activity_logs` – Audit trail for administrative actions (`ON DELETE RESTRICT` on admin user).
12. `login_attempts` – Authentication rate-limiting / brute-force tracking.

---

## Local Windows 11 + XAMPP + MySQL 8 Setup

### 1. Place Backend in XAMPP `htdocs`

Ensure the project is served from `C:\xampp\htdocs\careerbridge-backend`:

- Either copy `careerbridge-backend` into `C:\xampp\htdocs\careerbridge-backend`, or create a Windows directory junction from an elevated Command Prompt:
  ```cmd
  mklink /J "C:\xampp\htdocs\careerbridge-backend" "C:\Users\matta\OneDrive\Desktop\wt project\careerbridge-backend"
  ```

### 2. Enable Required PHP 8.2+ Extensions

Open `C:\xampp\php\php.ini` and ensure these extensions are uncommented (no leading `;`):

```ini
extension=curl
extension=fileinfo
extension=mbstring
extension=pdo_mysql
```

Ensure Apache `mod_rewrite` is enabled in `C:\xampp\apache\conf\httpd.conf`:

```apache
LoadModule rewrite_module modules/mod_rewrite.so
```

And verify `<Directory "C:/xampp/htdocs">` has `AllowOverride All` so `.htaccess` rules work.

### 3. MySQL 8 Setup & Schema Import

> **Important:** Standard XAMPP ships with MariaDB. Because this backend uses **MySQL 8** native JSON and `CHECK` constraints, install **MySQL 8 Community Server** (either replacing MariaDB on port `3306` or running on port `3307`).

Import the schema and initial categories using MySQL CLI or phpMyAdmin:

```cmd
mysql -u root -p < "C:\xampp\htdocs\careerbridge-backend\database\schema.sql"
mysql -u root -p < "C:\xampp\htdocs\careerbridge-backend\database\seed.sql"
```

### 4. Verify Phase 1 Database Import

```sql
USE careerbridge;
SHOW TABLES;
SELECT id, name, slug FROM categories;
```

You should see all 12 tables and 8 seeded job categories.

---

## Phase 2 Configuration & API Foundation

### PHP Requirements & Extensions

- **PHP:** 8.2 or later (`composer.json` enforces `"php": ">=8.2"`)
- **Required extensions:** `pdo`, `pdo_mysql`, `curl`, `json`, `fileinfo`, `mbstring`

### Database Configuration (`config/database.php`)

- Template: `config/database.example.php`
- Active config: `config/database.php` (ignored in `.gitignore`)
- Reads environment variables first (`CB_DB_HOST`, `CB_DB_PORT`, `CB_DB_NAME`, `CB_DB_USER`, `CB_DB_PASS`), with local XAMPP defaults (`127.0.0.1:3306`, DB `careerbridge`, user `root`).
- Enforces `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`, `PDO::ATTR_EMULATE_PREPARES => false`, and `utf8mb4`.

### API Base URL & CORS Setup (`config/app.php`)

- **API Base URL:** `http://localhost/careerbridge-backend/api/v1`
- **Allowed Origins:** Configured via `CB_ALLOWED_ORIGINS` (comma-separated) or defaults to `http://localhost:5173`.
- **Credentialed CORS:** Emits exact `Access-Control-Allow-Origin` + `Access-Control-Allow-Credentials: true` + `Vary: Origin`. Never uses wildcard `*` with credentials. Unauthorized origins receive HTTP `403`.
- **Preflight:** `OPTIONS` requests from allowed origins return `204 No Content`.

### CSRF Foundation (`GET /api/v1/auth/csrf`)

- Initializes a PHP session (`CB_SESSION`) with `HttpOnly`, `SameSite=Lax` (or `None` when `Secure` HTTPS is enabled), `use_strict_mode=1`, and `use_only_cookies=1`.
- Generates a 64-character hex token (`random_bytes(32)`) stored in `$_SESSION['csrf_token']`.
- React/Axios clients fetch `GET /api/v1/auth/csrf` with `withCredentials: true` and send the token back via the `X-CSRF-Token` header on state-changing requests (enforced in Phase 3+).

### Phase 2 Endpoints

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/v1/` | API v1 service status |
| `GET` | `/api/v1/health` | API & PDO MySQL connectivity check (`connected` or `unavailable`) |
| `GET` | `/api/v1/auth/csrf` | Issues/retrieves session CSRF token |

### Testing Phase 2

Run the automated CLI verification script:

```cmd
php tests/phase2_test.php
```

Test HTTP routing, CORS, and error handling with `curl` (once Apache is running):

```bash
# 1. API health
curl -i http://localhost/careerbridge-backend/api/v1/health

# 2. Invalid route (404)
curl -i http://localhost/careerbridge-backend/api/v1/unknown

# 3. Unsupported method (405)
curl -i -X POST -H "Content-Type: application/json" -d "{}" http://localhost/careerbridge-backend/api/v1/health

# 4. Malformed JSON (400)
curl -i -X POST -H "Content-Type: application/json" -d "{\"bad\":" http://localhost/careerbridge-backend/api/v1/health

# 5. Allowed CORS preflight (204)
curl -i -X OPTIONS -H "Origin: http://localhost:5173" http://localhost/careerbridge-backend/api/v1/auth/csrf

# 6. Rejected unauthorized CORS origin (403)
curl -i -H "Origin: http://evil.example.com" http://localhost/careerbridge-backend/api/v1/health
```

### Known Limitations (Phase 2)

- Authentication endpoints (`/auth/register`, `/auth/login`, `/auth/logout`, `/auth/me`) are intentionally not implemented yet (Phase 3).
- `composer dump-autoload` requires Composer and PHP 8.2+; `includes/bootstrap.php` includes a PSR-4 fallback autoloader so the API works even without `vendor/autoload.php`.
- Live MySQL PDO and Apache HTTP checks depend on local XAMPP + MySQL 8 being installed and started.

---

## Phase 3 Authentication & Session API

### React / Axios Integration Rules

- Configure Axios with `withCredentials: true` and `baseURL: "http://localhost/careerbridge-backend/api/v1"`.
- Fetch `GET /auth/csrf` on app boot (or use the `csrf_token` returned by `POST /auth/login` and `GET /auth/me`).
- Send the token on all state-changing authenticated requests (`POST /auth/logout`, and Phase 5–7 mutations) using the header:
  `X-CSRF-Token: <csrf_token>`
- Do **not** store authentication tokens in `localStorage`; authentication relies solely on `HttpOnly` PHP session cookies (`CB_SESSION`). On browser refresh, call `GET /auth/me` to restore user state.

### Authentication Endpoints

1. **`GET /auth/csrf`** (Public)
   - **Success (`200`):** `{"success":true,"message":"CSRF token issued successfully","data":{"csrf_token":"...","header_name":"X-CSRF-Token"}}`

2. **`POST /auth/register`** (Public — `student` and `employer` roles only; `admin` rejected with `422`)
   - **Body:** `{"name","email","role","password","password_confirmation","company_name?"}`
   - **Success (`201`):** Returns `{user}` with created profile.
   - **Errors:** `422` Validation failed, `409` Duplicate email.

3. **`POST /auth/login`** (Public)
   - **Body:** `{"email","password"}`
   - **Behavior:** Verifies `password_verify()`, enforces rate limit (`5` failed attempts per email or `15` per IP in `15` min -> `429`), regenerates session ID, rotates CSRF token.
   - **Success (`200`):** Returns `{user, csrf_token}`.
   - **Errors:** `401` `Invalid email or password` (generic; never discloses email existence), `422` Validation failed, `429` Too many attempts.

4. **`GET /auth/me`** (Authenticated — Any Role)
   - **Success (`200`):** Returns `{user, csrf_token}` with `job_seeker_profiles` or `employer_profiles` data.
   - **Errors:** `401` Authentication required.

5. **`POST /auth/logout`** (Authenticated — Requires `X-CSRF-Token`)
   - **Success (`200`):** Destroys server session & expires cookie (`{"success":true,"message":"Logged out successfully","data":{}}`).
   - **Errors:** `401` Authentication required, `403` Invalid or missing CSRF token.

6. **`POST /auth/forgot-password`** (Public)
   - **Body:** `{"email"}`
   - **Behavior:** Generates 32-byte random token, stores SHA-256 hash in `password_resets` (`30` min TTL). **SMTP is not configured**; in `local` environment only, writes the token to `storage/logs/dev_password_resets.log`.
   - **Success (`200`):** Generic acknowledgement (`smtp_configured: false`).

7. **`POST /auth/reset-password`** (Public)
   - **Body:** `{"token","password","password_confirmation"}`
   - **Success (`200`):** Updates password hash and marks token single-use (`used_at = NOW()`).
   - **Errors:** `400` Invalid/used/expired token, `422` Validation failed.

### Testing Phase 3

```cmd
php tests/phase3_test.php
```

---

## Public Platform Statistics Endpoint (`GET /stats`)

- **Method & URL:** `GET /api/v1/stats`
- **Authentication:** Public (no login or role required)
- **Behavior:** Queries live aggregate counts from MySQL 8 while excluding pending, rejected, closed, expired, withdrawn, and inactive/deactivated records:
  - `total_jobs`: `jobs` where `moderation_status = 'approved'`, `availability_status IN ('open_confirmed', 'unverified')`, not expired, and active employer (for `source = 'employer'`).
  - `total_employers`: active `users` (`role = 'employer'`, `is_active = 1`) with an `employer_profiles` record.
  - `total_job_seekers`: active `users` (`role = 'student'`, `is_active = 1`) with a `job_seeker_profiles` record.
  - `total_applications`: `applications` where `status <> 'withdrawn'`, `student` is active, and `job` is `approved`.
- **Success Response (`200`):**
  ```json
  {
    "success": true,
    "message": "Platform statistics retrieved successfully",
    "data": {
      "total_jobs": 0,
      "total_employers": 0,
      "total_job_seekers": 0,
      "total_applications": 0,
      "total_categories": 0,
      "jobs": 0,
      "employers": 0,
      "job_seekers": 0,
      "categories": 0
    }
  }
  ```
- **Error Response (`503` on database failure):**
  ```json
  {
    "success": false,
    "message": "Unable to retrieve platform statistics at this time",
    "errors": {}
  }
  ```
- **Test Script:** `php tests/stats_test.php`

---

## Phase C Public Job & Category Endpoints

All public job queries enforce `moderation_status = 'approved'`, `availability_status IN ('open_confirmed', 'unverified')`, `(expires_at IS NULL OR expires_at > NOW())`, and active employer accounts (`users.is_active = 1`) for employer-posted jobs.

1. **`GET /api/v1/jobs`** (Public, Paginated)
   - **Query params:** `keyword` (or `q`), `location`, `category` (ID, slug, or name), `job_type`, `source` (`employer` | `jooble` | `adzuna`), `salary_min`, `salary_max`, `sort` (`newest` | `oldest` | `salary_desc` | `salary_asc`), `page` (default `1`), `per_page` (default `10`, max `50`).
   - **Success (`200`):** `{ success: true, message, data: { items: [...], pagination: { current_page, per_page, total, total_pages } } }`.
   - **Validation Error (`422`):** Invalid filter/pagination/sort values.

2. **`GET /api/v1/jobs/featured`** (Public)
   - **Success (`200`):** Returns up to 6 approved, publicly visible listings (`data: [...]`).

3. **`GET /api/v1/jobs/{id}`** (Public)
   - **Success (`200`):** Returns complete job details (`description`, `skills`, `requirements`, `benefits`, `apply_url` / `external_url`, `moderation_status`, `availability_status`, `last_checked_at`, and non-sensitive `employer` info for employer-posted jobs).
   - **Errors:** `404` when missing, invalid ID, pending, rejected, closed, expired, or inactive employer.

4. **`GET /api/v1/categories`** (Public)
   - **Success (`200`):** Active categories (`is_active = 1`) with real `job_count` of publicly visible jobs (`data: [...]`).

5. **External API Guard (`JoobleService.php`):**
   - `config/api_config.php` keeps `jooble.enabled = false` and `adzuna.enabled = false` until Phase G approval; no live HTTP requests are made in Phase C.

### Testing Phase C

```cmd
php tests/phase_c_test.php
```

---

## Phase D Student / Job Seeker Endpoints

All endpoints require an authenticated session with `role = 'student'` (`401` if unauthenticated, `403` if `employer` or `admin`). All `POST`, `PUT`, and `DELETE` endpoints require `X-CSRF-Token`.

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/v1/student/dashboard` | Live MySQL application status counts, saved jobs count, recent applications, and computed profile completion |
| `GET` | `/api/v1/student/profile` | Retrieve student profile (`users.name` + `job_seeker_profiles` JSON fields) |
| `PUT` | `/api/v1/student/profile` | Update profile atomically inside a PDO transaction |
| `POST` | `/api/v1/student/resume` | Upload PDF/DOCX (`<= 5 MB`, magic-byte & `finfo` MIME verified, randomized filename in `storage/resumes/`) |
| `GET` | `/api/v1/student/resumes` | List resumes owned by the authenticated student |
| `GET` | `/api/v1/student/resume/{id}/download` | Authorized private resume download (ownership verified) |
| `DELETE` | `/api/v1/student/resume/{id}` | Delete owned resume row and private file |
| `POST` | `/api/v1/jobs/{id}/apply` | Submit internal application for employer-posted jobs only (`422` for external jobs, `409` for duplicates) |
| `GET` | `/api/v1/student/applications` | List student applications (optional `?status=` filter) |
| `GET` | `/api/v1/student/applications/{id}` | Application details owned by student (internal `employer_notes` omitted) |
| `GET` | `/api/v1/student/saved-jobs` | List student wishlist jobs with live `is_available` status |
| `POST` | `/api/v1/jobs/{id}/save` | Save publicly visible job (`409` if already saved) |
| `DELETE` | `/api/v1/jobs/{id}/save` | Remove saved job |

### Testing Phase D

```cmd
php tests/phase_d_test.php
```

---

## Development Phases

- **Phase 1:** Project structure and database *(Completed)*
- **Phase 2:** Database connection (`PDO`), configuration files, CORS, CSRF foundation, and common JSON API response & router system *(Completed)*
- **Phase 3:** Authentication, sessions, role-based authorization, rate limiting, and password reset *(Completed)*
- **Phase C:** Public Job APIs (`GET /jobs`, `GET /jobs/featured`, `GET /jobs/{id}`, `GET /categories`, reconciled `GET /stats`) and React integration *(Completed)*
- **Phase D:** Student / Job Seeker profile, private resumes, internal job applications, saved jobs, and live dashboard *(Completed)*
- **Next:** Employer features, Admin features, and External Job APIs.
