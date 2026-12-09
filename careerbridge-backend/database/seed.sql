-- ============================================================================
-- CareerBridge – Initial Reference Seed Data
-- Note: Seeds only job categories. Does NOT insert fabricated job listings
-- or insecure default admin credentials.
-- ============================================================================

USE `careerbridge`;

INSERT INTO `categories` (`name`, `slug`, `description`, `is_active`) VALUES
('Software Development', 'software-development', 'Full-stack, backend, frontend, mobile, and systems engineering roles', 1),
('Data & AI', 'data-ai', 'Data science, business intelligence, data engineering, and machine learning', 1),
('Cloud & DevOps', 'cloud-devops', 'Cloud architecture, SRE, CI/CD automation, and Linux administration', 1),
('Cybersecurity', 'cybersecurity', 'Security operations, penetration testing, governance, and AppSec', 1),
('UI/UX & Product', 'ui-ux-product', 'Product management, UX research, interface design, and prototyping', 1),
('Business & Finance', 'business-finance', 'Business analysis, operations, finance, and consulting positions', 1),
('Marketing & Growth', 'marketing-growth', 'Digital marketing, SEO, content strategy, and product marketing', 1),
('Internships & Entry Level', 'internships-entry-level', 'Graduate trainee programs, campus placements, and student internships', 1),
('Healthcare & Life Sciences', 'healthcare-life-sciences', 'Medical, clinical research, biotech, pharmacy, and health administration roles', 1),
('Education & Training', 'education-training', 'Teaching, curriculum design, academic leadership, and corporate learning & development', 1),
('Human Resources & Talent', 'human-resources-talent', 'Talent acquisition, HR operations, people analytics, and organizational development', 1),
('Sales & Business Development', 'sales-business-development', 'Account management, enterprise sales, partnerships, and revenue operations', 1),
('Engineering & Manufacturing', 'engineering-manufacturing', 'Mechanical, electrical, civil, industrial engineering, and quality assurance', 1),
('Operations & Supply Chain', 'operations-supply-chain', 'Logistics, procurement, inventory planning, and operations management', 1),
('Customer Support & Success', 'customer-support-success', 'Technical support, client onboarding, customer success, and service delivery', 1),
('Legal & Compliance', 'legal-compliance', 'Corporate counsel, regulatory compliance, risk management, and contract administration', 1)
ON DUPLICATE KEY UPDATE
    `description` = VALUES(`description`),
    `is_active` = VALUES(`is_active`);

-- ----------------------------------------------------------------------------
-- Administrator Account Bootstrap (Run manually after generating a bcrypt/argon2 hash)
-- Example using PHP CLI:
--   php -r "echo password_hash('YourStrongAdminPassword!', PASSWORD_DEFAULT) . PHP_EOL;"
-- Then execute:
--   INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `is_active`, `email_verified_at`)
--   VALUES ('Platform Admin', 'admin@careerbridge.local', '<PASTE_HASH_HERE>', 'admin', 1, NOW());
-- ----------------------------------------------------------------------------
