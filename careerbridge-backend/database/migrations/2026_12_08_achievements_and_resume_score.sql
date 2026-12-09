-- Additive, non-destructive migration for Candidate Achievements and Resume-to-Job Match Score
USE careerbridge;

ALTER TABLE job_seeker_profiles
    ADD COLUMN IF NOT EXISTS achievements JSON NULL AFTER education;

ALTER TABLE applications
    ADD COLUMN IF NOT EXISTS match_score TINYINT UNSIGNED NULL AFTER cover_letter,
    ADD COLUMN IF NOT EXISTS match_details JSON NULL AFTER match_score;
