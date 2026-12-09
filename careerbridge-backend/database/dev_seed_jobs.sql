-- ============================================================================
-- CareerBridge – DEVELOPMENT-ONLY Sample Job Listings Seed
-- WARNING: Strictly for local development verification of the Jobs page.
-- All companies and listings are explicitly fictional and labeled [DEV/TEST].
-- Remove anytime using database/dev_cleanup_jobs.sql.
-- ============================================================================

USE `careerbridge`;

-- 1. Create two fictional development-only employer accounts (login disabled via random hash placeholder)
INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `is_active`, `email_verified_at`)
VALUES
(
    'Dev Employer Alpha (Sample)',
    'dev-employer-alpha@sample.careerbridge.local',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'employer',
    1,
    NOW()
),
(
    'Dev Employer Beta (Sample)',
    'dev-employer-beta@sample.careerbridge.local',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'employer',
    1,
    NOW()
)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `is_active` = 1;

-- 2. Create corresponding employer_profiles
INSERT INTO `employer_profiles` (`user_id`, `company_name`, `company_slug`, `industry`, `company_size`, `location`, `description`, `is_verified`)
SELECT u.id, 'Northstar DevWorks (Sample)', 'northstar-devworks-sample', 'Software Engineering', '51-200', 'Bengaluru',
       '[DEV/TEST] Fictional sample employer profile for local CareerBridge testing.', 1
FROM `users` u WHERE u.email = 'dev-employer-alpha@sample.careerbridge.local'
ON DUPLICATE KEY UPDATE `company_name` = VALUES(`company_name`);

INSERT INTO `employer_profiles` (`user_id`, `company_name`, `company_slug`, `industry`, `company_size`, `location`, `description`, `is_verified`)
SELECT u.id, 'Kaveri Cloud Labs (Sample)', 'kaveri-cloud-labs-sample', 'Cloud & Data Platforms', '11-50', 'Hyderabad',
       '[DEV/TEST] Fictional sample employer profile for local CareerBridge testing.', 1
FROM `users` u WHERE u.email = 'dev-employer-beta@sample.careerbridge.local'
ON DUPLICATE KEY UPDATE `company_name` = VALUES(`company_name`);

-- 3. Insert 6 clearly labeled [DEV/TEST] approved job listings (idempotent via title + employer check)
INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] Junior PHP & MySQL Backend Developer',
    'Northstar DevWorks (Sample)',
    'Bengaluru',
    '[DEV/TEST SAMPLE LISTING] Build and maintain REST API endpoints in PHP 8.3 and MySQL 8 with PDO prepared statements and clean JSON contracts.',
    450000.00, 700000.00, 'INR', 'full-time', 'entry',
    (SELECT id FROM categories WHERE slug = 'software-development' LIMIT 1),
    JSON_ARRAY('PHP', 'MySQL', 'REST API', 'PDO'),
    JSON_ARRAY('MCA or B.Tech in Computer Science', 'Solid understanding of relational database design'),
    JSON_ARRAY('Flexible hybrid hours', 'Mentorship program'),
    NULL, 1, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'northstar-devworks-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] Junior PHP & MySQL Backend Developer');

INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] React & TypeScript Frontend Engineer',
    'Northstar DevWorks (Sample)',
    'Remote',
    '[DEV/TEST SAMPLE LISTING] Develop responsive React + TypeScript dashboards integrated with REST APIs and Tailwind CSS.',
    600000.00, 950000.00, 'INR', 'remote', 'mid',
    (SELECT id FROM categories WHERE slug = 'software-development' LIMIT 1),
    JSON_ARRAY('React', 'TypeScript', 'Tailwind CSS', 'Axios'),
    JSON_ARRAY('1+ year building modern React applications', 'Familiarity with TanStack Query'),
    JSON_ARRAY('100% remote flexibility', 'Learning stipend'),
    NULL, 1, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'northstar-devworks-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] React & TypeScript Frontend Engineer');

INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] Software Engineering Intern (MCA)',
    'Northstar DevWorks (Sample)',
    'Pune',
    '[DEV/TEST SAMPLE LISTING] 6-month structured internship for final-year MCA students covering full-stack web engineering and SQL testing.',
    180000.00, 240000.00, 'INR', 'internship', 'fresher',
    (SELECT id FROM categories WHERE slug = 'internships-entry-level' LIMIT 1),
    JSON_ARRAY('HTML5', 'CSS3', 'JavaScript', 'PHP', 'SQL'),
    JSON_ARRAY('Currently pursuing MCA or final-year CS degree', 'Strong problem-solving skills'),
    JSON_ARRAY('PPO conversion opportunity', 'Dedicated mentor'),
    NULL, 1, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'northstar-devworks-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] Software Engineering Intern (MCA)');

INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] Junior Data & BI Analyst',
    'Kaveri Cloud Labs (Sample)',
    'Hyderabad',
    '[DEV/TEST SAMPLE LISTING] Analyze relational datasets, write optimized SQL queries, and create operational analytics dashboards.',
    500000.00, 800000.00, 'INR', 'full-time', 'entry',
    (SELECT id FROM categories WHERE slug = 'data-ai' LIMIT 1),
    JSON_ARRAY('SQL', 'Python', 'Data Visualization', 'Excel'),
    JSON_ARRAY('Strong SQL querying and data modeling background'),
    JSON_ARRAY('Health coverage', 'Hybrid work week'),
    NULL, 1, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'kaveri-cloud-labs-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] Junior Data & BI Analyst');

INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] Cloud & Linux Operations Associate',
    'Kaveri Cloud Labs (Sample)',
    'Chennai',
    '[DEV/TEST SAMPLE LISTING] Support Linux server monitoring, Apache configuration, backups, and CI/CD deployment workflows.',
    550000.00, 850000.00, 'INR', 'full-time', 'mid',
    (SELECT id FROM categories WHERE slug = 'cloud-devops' LIMIT 1),
    JSON_ARRAY('Linux', 'Apache', 'Docker', 'CI/CD'),
    JSON_ARRAY('Hands-on Linux administration experience'),
    JSON_ARRAY('Certification reimbursement', 'Health insurance'),
    NULL, 0, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'kaveri-cloud-labs-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] Cloud & Linux Operations Associate');

INSERT INTO `jobs` (
    `employer_id`, `source`, `external_id`, `title`, `company_name`, `location`, `description`,
    `salary_min`, `salary_max`, `currency`, `job_type`, `experience_level`, `category_id`,
    `skills`, `requirements`, `benefits`, `apply_url`, `is_featured`,
    `moderation_status`, `availability_status`, `moderation_notes`, `moderated_at`
)
SELECT
    ep.id, 'employer', NULL,
    '[DEV/TEST] UI/UX Product Designer (Contract)',
    'Kaveri Cloud Labs (Sample)',
    'Mumbai',
    '[DEV/TEST SAMPLE LISTING] Design accessible user flows, wireframes, and component systems for web applications.',
    400000.00, 650000.00, 'INR', 'contract', 'entry',
    (SELECT id FROM categories WHERE slug = 'ui-ux-product' LIMIT 1),
    JSON_ARRAY('Figma', 'Wireframing', 'Design Systems', 'Accessibility'),
    JSON_ARRAY('Portfolio of web interface design projects'),
    JSON_ARRAY('Flexible hours', 'Remote collaboration'),
    NULL, 0, 'approved', 'unverified', '[DEV/TEST] Seeded sample approved listing', NOW()
FROM `employer_profiles` ep
WHERE ep.company_slug = 'kaveri-cloud-labs-sample'
  AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.title = '[DEV/TEST] UI/UX Product Designer (Contract)');
