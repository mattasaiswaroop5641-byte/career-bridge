<?php
/**
 * CareerBridge - Automatic Job-to-Category Classifier
 * Maps job titles & descriptions (and category search terms) to active MySQL category IDs.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;

final class CategoryClassifier
{
    /**
     * Ordered keyword rules mapped by category slug (most specific domains first).
     *
     * @var array<string, array<int, string>>
     */
    private const SLUG_RULES = [
        'cybersecurity' => [
            'soc analyst', 'soc ', 'cyber', 'security', 'infosec', 'siem', 'arcsight',
            'incident response', 'penetration', 'appsec', 'threat', 'vulnerability', 'identity protection',
        ],
        'customer-support-success' => [
            'customer support', 'technical support', 'support engineer', 'support executive',
            'helpdesk', 'service desk', 'customer success', 'client support',
        ],
        'data-ai' => [
            'data scientist', 'data analyst', 'data engineer', 'machine learning', 'ai ',
            'artificial intelligence', 'business intelligence', 'bi analyst', 'analytics', 'tableau', 'power bi',
        ],
        'cloud-devops' => [
            'cloud', 'devops', 'sre', 'site reliability', 'kubernetes', 'docker', 'aws', 'azure',
            'gcp', 'terraform', 'linux', 'infrastructure', 'sensor',
        ],
        'ui-ux-product' => [
            'ui/ux', 'ui ux', 'ux designer', 'ui designer', 'product designer', 'product manager',
            'figma', 'interaction design', 'user research',
        ],
        'internships-entry-level' => [
            'intern', 'internship', 'trainee', 'fresher', 'graduate program', 'apprentice', 'entry level',
        ],
        'healthcare-life-sciences' => [
            'healthcare', 'medical', 'nurse', 'clinical', 'pharma', 'biotech', 'hospital',
            'doctor', 'therapist', 'pharmacy', 'patient', 'life science',
        ],
        'education-training' => [
            'teacher', 'professor', 'tutor', 'instructor', 'curriculum', 'faculty', 'academic',
            'trainer', 'learning & development', 'education',
        ],
        'human-resources-talent' => [
            'human resources', 'hr ', 'recruiter', 'talent acquisition', 'people operations',
            'hris', 'staffing', 'payroll',
        ],
        'legal-compliance' => [
            'legal', 'lawyer', 'attorney', 'counsel', 'compliance', 'regulatory', 'paralegal', 'contract manager',
        ],
        'sales-business-development' => [
            'sales', 'account executive', 'business development', 'account manager', 'area manager',
            'revenue', 'partnerships', 'b2b', 'lead generation',
        ],
        'marketing-growth' => [
            'marketing', 'seo', 'sem', 'growth', 'content strategist', 'brand manager',
            'social media', 'digital marketing', 'campaign', 'promotion',
        ],
        'business-finance' => [
            'finance', 'financial', 'accounting', 'accountant', 'audit', 'banking',
            'investment', 'tax', 'chartered accountant', 'business analyst', 'consulting',
        ],
        'operations-supply-chain' => [
            'supply chain', 'logistics', 'procurement', 'warehouse', 'inventory', 'operations manager',
            'supply', 'shipping', 'fulfillment',
        ],
        'engineering-manufacturing' => [
            'mechanical', 'electrical', 'civil engineer', 'manufacturing', 'production engineer',
            'cad', 'quality assurance engineer', 'plant', 'industrial engineer',
        ],
        'software-development' => [
            'developer', 'software', 'backend', 'frontend', 'full stack', 'fullstack',
            'php', 'laravel', 'wordpress', 'react', 'angular', 'java', 'python', 'django',
            'spring', 'sde', 'programmer', 'engineer', 'wms',
        ],
    ];

    /**
     * Map category slug to a clean keyword query suitable for Jooble search when syncing.
     */
    public static function toExternalSearchKeyword(string $categorySlugOrName): string
    {
        $key = strtolower(trim($categorySlugOrName));
        return match ($key) {
            'software-development', 'software development' => 'software developer',
            'data-ai', 'data & ai' => 'data analyst',
            'cloud-devops', 'cloud & devops' => 'cloud devops',
            'cybersecurity' => 'cybersecurity analyst',
            'ui-ux-product', 'ui/ux & product' => 'ui ux designer',
            'business-finance', 'business & finance' => 'finance analyst',
            'marketing-growth', 'marketing & growth' => 'digital marketing',
            'internships-entry-level', 'internships & entry level' => 'software intern',
            'healthcare-life-sciences', 'healthcare & life sciences' => 'healthcare medical',
            'education-training', 'education & training' => 'education trainer',
            'human-resources-talent', 'human resources & talent' => 'human resources recruiter',
            'sales-business-development', 'sales & business development' => 'sales executive',
            'engineering-manufacturing', 'engineering & manufacturing' => 'mechanical engineer',
            'operations-supply-chain', 'operations & supply chain' => 'supply chain logistics',
            'customer-support-success', 'customer support & success' => 'customer support',
            'legal-compliance', 'legal & compliance' => 'legal compliance',
            default => trim(str_replace(['&', '-'], ' ', $categorySlugOrName)),
        };
    }

    /**
     * Load active slug => id map from MySQL.
     *
     * @return array<string, int>
     */
    public function loadSlugIdMap(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT id, slug FROM categories WHERE is_active = 1');
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[strtolower((string) $row['slug'])] = (int) $row['id'];
        }
        return $map;
    }

    /**
     * Classify a job's title & description into an active category_id.
     *
     * @param array<string, int> $slugMap
     */
    public function classifyId(string $title, string $description, array $slugMap, ?int $hintCategoryId = null): ?int
    {
        $haystack = ' ' . strtolower(trim($title . ' ' . strip_tags($description))) . ' ';

        foreach (self::SLUG_RULES as $slug => $terms) {
            if (!isset($slugMap[$slug])) {
                continue;
            }
            foreach ($terms as $term) {
                if (str_contains($haystack, $term)) {
                    return $slugMap[$slug];
                }
            }
        }

        return $hintCategoryId;
    }
}
