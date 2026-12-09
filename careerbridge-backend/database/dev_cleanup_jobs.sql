-- ============================================================================
-- CareerBridge – Remove DEVELOPMENT-ONLY Sample Job Listings & Dev Employers
-- Safely removes only the [DEV/TEST] records inserted by dev_seed_jobs.sql.
-- ============================================================================

USE `careerbridge`;

DELETE FROM `jobs`
WHERE `title` LIKE '[DEV/TEST]%';

DELETE FROM `users`
WHERE `email` IN (
    'dev-employer-alpha@sample.careerbridge.local',
    'dev-employer-beta@sample.careerbridge.local'
);
