-- ============================================================================
-- CareerBridge – Mini Job Portal Database Schema
-- Target DBMS: MySQL 8.0+ (InnoDB, utf8mb4, Native JSON & CHECK constraints)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `careerbridge`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `careerbridge`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. users
-- Core authentication & role identity table.
-- Admin accounts must never be publicly registerable via API.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('student', 'employer', 'admin') NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `email_verified_at` TIMESTAMP NULL DEFAULT NULL,
    `last_login_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. password_resets
-- Stores hashed one-time password reset tokens with strict expiration.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` TIMESTAMP NOT NULL,
    `used_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_password_resets_token_hash` (`token_hash`),
    KEY `idx_password_resets_user_expires` (`user_id`, `expires_at`),
    CONSTRAINT `fk_password_resets_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. job_seeker_profiles
-- One-to-one profile extension for users with role = 'student'.
-- Flexible lists (skills, education, preferred_job_types) use MySQL 8 JSON.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `job_seeker_profiles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `headline` VARCHAR(200) NULL DEFAULT NULL,
    `phone` VARCHAR(30) NULL DEFAULT NULL,
    `location` VARCHAR(150) NULL DEFAULT NULL,
    `bio` TEXT NULL,
    `education` JSON NULL,
    `achievements` JSON NULL,
    `experience_years` DECIMAL(4,1) UNSIGNED NOT NULL DEFAULT 0.0,
    `skills` JSON NULL,
    `preferred_job_types` JSON NULL,
    `portfolio_url` VARCHAR(500) NULL DEFAULT NULL,
    `linkedin_url` VARCHAR(500) NULL DEFAULT NULL,
    `github_url` VARCHAR(500) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_job_seeker_user_id` (`user_id`),
    KEY `idx_job_seeker_location` (`location`),
    KEY `idx_job_seeker_experience` (`experience_years`),
    CONSTRAINT `fk_job_seeker_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. employer_profiles
-- One-to-one company profile extension for users with role = 'employer'.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employer_profiles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `company_name` VARCHAR(200) NOT NULL,
    `company_slug` VARCHAR(220) NOT NULL,
    `industry` VARCHAR(120) NULL DEFAULT NULL,
    `company_size` ENUM('1-10', '11-50', '51-200', '201-500', '500+') NULL DEFAULT NULL,
    `website_url` VARCHAR(500) NULL DEFAULT NULL,
    `location` VARCHAR(150) NULL DEFAULT NULL,
    `description` TEXT NULL,
    `logo_path` VARCHAR(500) NULL DEFAULT NULL,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_employer_user_id` (`user_id`),
    UNIQUE KEY `uq_employer_company_slug` (`company_slug`),
    KEY `idx_employer_company_name` (`company_name`),
    KEY `idx_employer_location` (`location`),
    CONSTRAINT `fk_employer_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. categories
-- Normalized job categories managed by administrators.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(140) NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`),
    UNIQUE KEY `uq_categories_slug` (`slug`),
    KEY `idx_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. jobs
-- Unified vacancy table supporting employer-created jobs and external API jobs
-- (Jooble & Adzuna). Separates moderation_status from availability_status.
-- Note: Multiple employer rows can have external_id = NULL under UNIQUE (source, external_id).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jobs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `employer_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `source` ENUM('employer', 'jooble', 'adzuna') NOT NULL DEFAULT 'employer',
    `external_id` VARCHAR(191) NULL DEFAULT NULL,
    `title` VARCHAR(255) NOT NULL,
    `company_name` VARCHAR(200) NOT NULL,
    `location` VARCHAR(200) NULL DEFAULT NULL,
    `description` MEDIUMTEXT NOT NULL,
    `salary_min` DECIMAL(12,2) UNSIGNED NULL DEFAULT NULL,
    `salary_max` DECIMAL(12,2) UNSIGNED NULL DEFAULT NULL,
    `currency` CHAR(3) NULL DEFAULT NULL,
    `job_type` ENUM('full-time', 'part-time', 'internship', 'contract', 'remote', 'freelance') NULL DEFAULT NULL,
    `experience_level` ENUM('fresher', 'entry', 'mid', 'senior', 'lead') NULL DEFAULT NULL,
    `category_id` INT UNSIGNED NULL DEFAULT NULL,
    `skills` JSON NULL,
    `requirements` JSON NULL,
    `benefits` JSON NULL,
    `provider_metadata` JSON NULL,
    `apply_url` VARCHAR(1000) NULL DEFAULT NULL,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `moderation_status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `availability_status` ENUM('unverified', 'open_confirmed', 'closed', 'expired') NOT NULL DEFAULT 'unverified',
    `moderated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `moderated_at` TIMESTAMP NULL DEFAULT NULL,
    `moderation_notes` VARCHAR(500) NULL DEFAULT NULL,
    `provider_posted_at` TIMESTAMP NULL DEFAULT NULL,
    `fetched_at` TIMESTAMP NULL DEFAULT NULL,
    `last_checked_at` TIMESTAMP NULL DEFAULT NULL,
    `expires_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_jobs_source_external` (`source`, `external_id`),
    KEY `idx_jobs_employer` (`employer_id`),
    KEY `idx_jobs_public_filter` (`moderation_status`, `availability_status`, `source`, `category_id`, `job_type`),
    KEY `idx_jobs_location` (`location`(100)),
    KEY `idx_jobs_salary` (`salary_min`, `salary_max`),
    KEY `idx_jobs_featured` (`is_featured`, `moderation_status`, `availability_status`),
    KEY `idx_jobs_created_at` (`created_at`),
    KEY `idx_jobs_moderated_by` (`moderated_by`),
    FULLTEXT KEY `ft_jobs_search` (`title`, `company_name`, `location`, `description`),
    CONSTRAINT `fk_jobs_employer`
        FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_jobs_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `fk_jobs_moderator`
        FOREIGN KEY (`moderated_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT `chk_jobs_salary_range`
        CHECK (`salary_min` IS NULL OR `salary_max` IS NULL OR `salary_max` >= `salary_min`),
    CONSTRAINT `chk_jobs_source_integrity`
        CHECK (
            (`source` = 'employer' AND `employer_id` IS NOT NULL)
            OR (`source` IN ('jooble', 'adzuna') AND `external_id` IS NOT NULL)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. resumes
-- Private resume metadata for job seekers. Files live outside web access in storage/resumes/.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resumes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `stored_filename` VARCHAR(255) NOT NULL,
    `storage_path` VARCHAR(500) NOT NULL,
    `mime_type` VARCHAR(120) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_resumes_stored_filename` (`stored_filename`),
    KEY `idx_resumes_user_primary` (`user_id`, `is_primary`),
    CONSTRAINT `fk_resumes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. applications
-- Job applications submitted by students for employer-posted vacancies.
-- Unique (job_id, student_id) enforces duplicate application prevention.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `resume_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cover_letter` TEXT NULL,
    `match_score` TINYINT UNSIGNED NULL DEFAULT NULL,
    `match_details` JSON NULL,
    `status` ENUM('submitted', 'reviewed', 'shortlisted', 'rejected', 'withdrawn') NOT NULL DEFAULT 'submitted',
    `employer_notes` TEXT NULL,
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_applications_job_student` (`job_id`, `student_id`),
    KEY `idx_applications_student_status` (`student_id`, `status`),
    KEY `idx_applications_job_status` (`job_id`, `status`),
    KEY `idx_applications_resume` (`resume_id`),
    CONSTRAINT `fk_applications_job`
        FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_applications_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_applications_resume`
        FOREIGN KEY (`resume_id`) REFERENCES `resumes` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8b. interview_messages
-- Online interview chat messages between shortlisted candidates and HR.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `interview_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` BIGINT UNSIGNED NOT NULL,
    `sender_user_id` BIGINT UNSIGNED NOT NULL,
    `sender_role` ENUM('employer', 'student') NOT NULL,
    `message` TEXT NOT NULL,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_interview_messages_app_created` (`application_id`, `created_at`, `id`),
    CONSTRAINT `fk_interview_messages_application`
        FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_interview_messages_sender`
        FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. saved_jobs
-- Student wishlist / bookmarked jobs (supports both employer and external jobs).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `saved_jobs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `job_id` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_saved_jobs_user_job` (`user_id`, `job_id`),
    KEY `idx_saved_jobs_job` (`job_id`),
    CONSTRAINT `fk_saved_jobs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_saved_jobs_job`
        FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. notifications
-- In-app notifications for application status updates, moderation, etc.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `type` VARCHAR(80) NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT NOT NULL,
    `metadata` JSON NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. admin_activity_logs
-- Immutable audit trail for administrative moderation and management actions.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` BIGINT UNSIGNED NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `target_type` VARCHAR(60) NOT NULL,
    `target_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `details` JSON NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_logs_admin_time` (`admin_id`, `created_at`),
    KEY `idx_admin_logs_target` (`target_type`, `target_id`),
    CONSTRAINT `fk_admin_logs_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. login_attempts (Security Support Table)
-- Tracks failed/successful authentication attempts for brute-force protection.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(191) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `was_successful` TINYINT(1) NOT NULL DEFAULT 0,
    `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_email_time` (`email`, `attempted_at`),
    KEY `idx_login_attempts_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
