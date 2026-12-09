-- Additive, non-destructive seed migration adding 8 additional job categories (16 total)
USE `careerbridge`;

INSERT INTO `categories` (`name`, `slug`, `description`, `is_active`) VALUES
('Healthcare & Life Sciences', 'healthcare-life-sciences', 'Medical, clinical research, biotech, pharmacy, and health administration roles', 1),
('Education & Training', 'education-training', 'Teaching, curriculum design, academic leadership, and corporate learning & development', 1),
('Human Resources & Talent', 'human-resources-talent', 'Talent acquisition, HR operations, people analytics, and organizational development', 1),
('Sales & Business Development', 'sales-business-development', 'Account management, enterprise sales, partnerships, and revenue operations', 1),
('Engineering & Manufacturing', 'engineering-manufacturing', 'Mechanical, electrical, civil, industrial engineering, and quality assurance', 1),
('Operations & Supply Chain', 'operations-supply-chain', 'Logistics, procurement, inventory planning, and operations management', 1),
('Customer Support & Success', 'customer-support-success', 'Technical support, client onboarding, customer success, and service delivery', 1),
('Legal & Compliance', 'legal-compliance', 'Corporate counsel, regulatory compliance, risk management, and contract administration', 1)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `is_active` = VALUES(`is_active`);
