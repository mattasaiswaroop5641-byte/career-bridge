<?php
/**
 * CareerBridge - Deterministic Resume Text Extractor & Job Match Scoring Service
 * Extracts plain text from PDF and DOCX resumes without external binary dependencies
 * and computes a transparent 0-100 match score against an employer job listing.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

final class ResumeMatchService
{
    /** @var array<int, string> */
    private const STOPWORDS = [
        'about', 'above', 'across', 'after', 'against', 'all', 'also', 'always', 'among', 'and',
        'any', 'apply', 'are', 'around', 'available', 'based', 'because', 'been', 'before',
        'being', 'below', 'between', 'both', 'build', 'building', 'but', 'can', 'candidate',
        'career', 'company', 'competitive', 'create', 'creating', 'daily', 'day', 'degree',
        'deliver', 'delivering', 'description', 'design', 'develop', 'developer', 'development',
        'different', 'does', 'doing', 'driven', 'during', 'each', 'ensure', 'environment',
        'etc', 'every', 'excellent', 'experience', 'experienced', 'fast', 'field', 'following',
        'for', 'from', 'full', 'get', 'good', 'great', 'growth', 'have', 'having', 'help',
        'here', 'high', 'highly', 'hiring', 'how', 'ideal', 'including', 'industry', 'into',
        'its', 'job', 'join', 'just', 'key', 'knowledge', 'lead', 'leading', 'learn', 'learning',
        'level', 'like', 'location', 'looking', 'make', 'making', 'manage', 'management', 'many',
        'may', 'more', 'most', 'must', 'need', 'needed', 'new', 'not', 'now', 'offer', 'one',
        'only', 'opportunity', 'other', 'our', 'out', 'over', 'own', 'part', 'passion', 'people',
        'per', 'performance', 'position', 'preferred', 'problem', 'problems', 'product',
        'products', 'professional', 'projects', 'provide', 'qualified', 'quality', 'related',
        'required', 'requirements', 'responsibilities', 'responsible', 'role', 'salary', 'same',
        'seeking', 'services', 'should', 'skills', 'solutions', 'some', 'someone', 'strong',
        'such', 'support', 'supporting', 'systems', 'team', 'teams', 'technical', 'technology',
        'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these', 'they', 'this',
        'those', 'through', 'time', 'tools', 'top', 'understand', 'understanding', 'use',
        'used', 'using', 'various', 'very', 'want', 'way', 'well', 'what', 'when', 'where',
        'which', 'while', 'who', 'will', 'with', 'within', 'without', 'work', 'working',
        'world', 'would', 'year', 'years', 'you', 'your',
    ];

    /**
     * Compute deterministic 0-100 resume-to-job match score and transparent breakdown.
     *
     * @param array<string, mixed> $job
     * @param array<string, mixed> $profile
     * @return array{match_score: int, match_details: array<string, mixed>}
     */
    public function calculateMatch(
        array $job,
        array $profile,
        ?string $resumeFilePath = null,
        ?string $resumeMimeType = null,
        ?string $coverLetter = null
    ): array {
        $resumeText = ($resumeFilePath !== null && $resumeFilePath !== '')
            ? $this->extractText($resumeFilePath, (string) ($resumeMimeType ?? ''))
            : '';
        $resumeTextExtracted = mb_strlen(trim($resumeText)) >= 15;

        $profileSkills = $this->normalizeStringList($profile['skills'] ?? []);
        $achievements = is_array($profile['achievements'] ?? null) ? $profile['achievements'] : [];
        $education = is_array($profile['education'] ?? null) ? $profile['education'] : [];

        $achievementsChunks = [];
        foreach ($achievements as $ach) {
            if (!is_array($ach)) {
                continue;
            }
            $achievementsChunks[] = trim(implode(' ', [
                (string) ($ach['title'] ?? ''),
                (string) ($ach['issuer'] ?? ''),
                (string) ($ach['year'] ?? ''),
                (string) ($ach['description'] ?? ''),
            ]));
        }

        $educationChunks = [];
        foreach ($education as $edu) {
            if (!is_array($edu)) {
                continue;
            }
            $educationChunks[] = trim(implode(' ', [
                (string) ($edu['degree'] ?? ''),
                (string) ($edu['institution'] ?? ''),
                (string) ($edu['field'] ?? ''),
            ]));
        }

        $corpusParts = [
            $resumeText,
            implode(' ', $profileSkills),
            implode(' ', $achievementsChunks),
            implode(' ', $educationChunks),
            (string) ($profile['headline'] ?? ''),
            (string) ($profile['bio'] ?? ''),
            (string) ($coverLetter ?? ''),
        ];
        $candidateCorpus = $this->normalizeCorpus(implode(' ', $corpusParts));

        // 1. Evaluate Job Skills & Requirements (up to 60 points)
        $jobSkills = $this->normalizeStringList($job['skills'] ?? []);
        $jobRequirements = $this->normalizeStringList($job['requirements'] ?? []);
        $jobTitle = (string) ($job['title'] ?? '');
        $jobDescription = (string) ($job['description'] ?? '');

        $evaluatedTargets = $jobSkills;
        if ($evaluatedTargets === []) {
            $evaluatedTargets = $this->extractKeywords($jobTitle . ' ' . implode(' ', $jobRequirements), 12);
        }

        $matchedSkills = [];
        $missingSkills = [];
        foreach ($evaluatedTargets as $skill) {
            if ($this->corpusContainsTerm($candidateCorpus, $skill)) {
                $matchedSkills[] = $skill;
            } else {
                $missingSkills[] = $skill;
            }
        }

        if (count($evaluatedTargets) > 0) {
            $skillsRatio = count($matchedSkills) / count($evaluatedTargets);
            $skillsPoints = $skillsRatio * 60.0;
        } else {
            // Neutral baseline if employer listed neither skills nor requirements
            $skillsPoints = $resumeTextExtracted ? 35.0 : 20.0;
        }

        // 2. Evaluate Title + Description + Requirements Keyword Overlap (up to 25 points)
        $jdKeywords = $this->extractKeywords(
            $jobTitle . ' ' . $jobDescription . ' ' . implode(' ', $jobRequirements),
            24
        );
        $matchedKeywords = [];
        foreach ($jdKeywords as $kw) {
            if ($this->corpusContainsTerm($candidateCorpus, $kw)) {
                $matchedKeywords[] = $kw;
            }
        }

        if (count($jdKeywords) > 0) {
            $kwRatio = count($matchedKeywords) / count($jdKeywords);
            // Matching 50% of distinct meaningful JD keywords achieves full 25 keyword points
            $keywordPoints = min(25.0, ($kwRatio / 0.50) * 25.0);
        } else {
            $keywordPoints = $resumeTextExtracted ? 15.0 : 8.0;
        }

        // 3. Experience Level & Achievements Fit (up to 15 points)
        $experienceYears = (float) ($profile['experience_years'] ?? 0.0);
        $experienceLevel = strtolower(trim((string) ($job['experience_level'] ?? '')));

        $expPoints = 8.0;
        $experienceFit = 'Good fit';
        if ($experienceLevel === '' || str_contains($experienceLevel, 'intern') || str_contains($experienceLevel, 'fresher') || str_contains($experienceLevel, 'entry')) {
            $expPoints = 10.0;
            $experienceFit = 'Strong fit for entry level';
        } elseif (str_contains($experienceLevel, 'mid') || str_contains($experienceLevel, 'associate')) {
            if ($experienceYears >= 2.0) {
                $expPoints = 10.0;
                $experienceFit = 'Strong experience match';
            } elseif ($experienceYears >= 1.0) {
                $expPoints = 7.0;
                $experienceFit = 'Partial experience match';
            } else {
                $expPoints = 4.0;
                $experienceFit = 'Below mid-level years target';
            }
        } elseif (str_contains($experienceLevel, 'senior') || str_contains($experienceLevel, 'lead') || str_contains($experienceLevel, 'principal')) {
            if ($experienceYears >= 4.0) {
                $expPoints = 10.0;
                $experienceFit = 'Strong senior experience match';
            } elseif ($experienceYears >= 2.0) {
                $expPoints = 6.0;
                $experienceFit = 'Developing toward senior requirement';
            } else {
                $expPoints = 3.0;
                $experienceFit = 'Significantly below senior years target';
            }
        } elseif ($experienceYears >= 1.0) {
            $expPoints = 10.0;
        }

        $achCount = count($achievementsChunks);
        $achPoints = min(4.0, $achCount * 2.0);
        $achCorpus = $this->normalizeCorpus(implode(' ', $achievementsChunks));
        if ($achCorpus !== '') {
            foreach (array_merge($evaluatedTargets, $jdKeywords) as $term) {
                if ($this->corpusContainsTerm($achCorpus, $term)) {
                    $achPoints += 1.0;
                    break;
                }
            }
        }
        $achPoints = min(5.0, $achPoints);

        $totalScore = (int) max(0, min(100, (int) round($skillsPoints + $keywordPoints + $expPoints + $achPoints)));

        $summaryParts = [];
        if (count($evaluatedTargets) > 0) {
            $summaryParts[] = sprintf('%d of %d target skills matched', count($matchedSkills), count($evaluatedTargets));
        }
        if ($resumeFilePath !== null) {
            $summaryParts[] = $resumeTextExtracted ? 'resume parsed' : 'resume attached';
        } else {
            $summaryParts[] = 'scored from profile (no resume attached)';
        }
        if ($achCount > 0) {
            $summaryParts[] = sprintf('%d achievement%s included', $achCount, $achCount === 1 ? '' : 's');
        }

        return [
            'match_score' => $totalScore,
            'match_details' => [
                'score' => $totalScore,
                'skills_score' => (int) round($skillsPoints),
                'keywords_score' => (int) round($keywordPoints),
                'experience_achievements_score' => (int) round($expPoints + $achPoints),
                'matched_skills' => array_values($matchedSkills),
                'missing_skills' => array_values($missingSkills),
                'matched_keywords' => array_values(array_slice($matchedKeywords, 0, 12)),
                'experience_fit' => $experienceFit,
                'achievements_count' => $achCount,
                'resume_included' => $resumeFilePath !== null && $resumeFilePath !== '',
                'resume_text_extracted' => $resumeTextExtracted,
                'summary' => ucfirst(implode('; ', $summaryParts)) . '.',
                'computed_at' => gmdate('c'),
            ],
        ];
    }

    /**
     * Extract plain text from a PDF or DOCX resume safely.
     */
    public function extractText(string $filePath, string $mimeType = ''): string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return '';
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = strtolower(trim($mimeType));

        if ($ext === 'docx' || str_contains($mime, 'wordprocessingml') || str_contains($mime, 'zip')) {
            $docxText = $this->extractDocxText($filePath);
            if ($docxText !== '') {
                return $docxText;
            }
        }

        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            return $this->extractPdfText($filePath);
        }

        // Plain-text fallback
        $raw = @file_get_contents($filePath, false, null, 0, 1024 * 1024);
        return is_string($raw) ? $this->cleanText($raw) : '';
    }

    private function extractDocxText(string $filePath): string
    {
        $xml = '';

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) === true) {
                $content = $zip->getFromName('word/document.xml');
                if (is_string($content)) {
                    $xml = $content;
                }
                $zip->close();
            }
        }

        if ($xml === '') {
            $xml = $this->readEntryFromZipBytes($filePath, 'word/document.xml');
        }

        if ($xml === '') {
            return '';
        }

        $withSpaces = preg_replace('/<[^>]+>/', ' ', $xml);
        $decoded = html_entity_decode((string) $withSpaces, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $this->cleanText($decoded);
    }

    /**
     * Pure-PHP ZIP central-directory/local-header reader (works without ext-zip on XAMPP).
     */
    private function readEntryFromZipBytes(string $filePath, string $targetName): string
    {
        $data = @file_get_contents($filePath, false, null, 0, 8 * 1024 * 1024);
        if (!is_string($data) || strlen($data) < 30) {
            return '';
        }

        $offset = 0;
        $len = strlen($data);
        while ($offset + 30 <= $len) {
            if (substr($data, $offset, 4) !== "PK\x03\x04") {
                break;
            }
            $header = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($data, $offset + 4, 26));
            if (!is_array($header)) {
                break;
            }
            $nameStart = $offset + 30;
            $nameLen = (int) $header['namelen'];
            $extraLen = (int) $header['extralen'];
            $compSize = (int) $header['csize'];
            $method = (int) $header['method'];

            $fileName = substr($data, $nameStart, $nameLen);
            $payloadStart = $nameStart + $nameLen + $extraLen;

            // Handle data descriptor (flag bit 3) if csize == 0
            if ($compSize === 0 && (((int) $header['flag']) & 0x0008) !== 0) {
                $nextSig = strpos($data, "PK\x03\x04", $payloadStart);
                $cdSig = strpos($data, "PK\x01\x02", $payloadStart);
                $bound = min(
                    $nextSig !== false ? $nextSig : $len,
                    $cdSig !== false ? $cdSig : $len
                );
                $ddSig = strpos(substr($data, $payloadStart, max(0, $bound - $payloadStart)), "PK\x07\x08");
                $compSize = $ddSig !== false ? $ddSig : max(0, $bound - $payloadStart);
            }

            if ($payloadStart + $compSize > $len) {
                break;
            }

            if ($fileName === $targetName) {
                $payload = substr($data, $payloadStart, $compSize);
                if ($method === 0) {
                    return $payload;
                }
                if ($method === 8) {
                    $inflated = @gzinflate($payload);
                    return is_string($inflated) ? $inflated : '';
                }
                return '';
            }

            $offset = $payloadStart + $compSize;
            if (substr($data, $offset, 4) === "PK\x07\x08") {
                $offset += 16;
            }
        }

        return '';
    }

    private function extractPdfText(string $filePath): string
    {
        $raw = @file_get_contents($filePath, false, null, 0, 8 * 1024 * 1024);
        if (!is_string($raw) || $raw === '') {
            return '';
        }

        $chunks = [];

        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]*endstream/s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if (!is_string($decoded)) {
                    $decoded = @gzinflate($stream);
                }
                if (!is_string($decoded)) {
                    $decoded = $stream;
                }

                $textFromOps = $this->extractTextFromPdfContent($decoded);
                if ($textFromOps !== '') {
                    $chunks[] = $textFromOps;
                }
            }
        }

        // Also check top-level PDF text operators outside compressed streams
        $directOps = $this->extractTextFromPdfContent($raw);
        if ($directOps !== '') {
            $chunks[] = $directOps;
        }

        $combined = $this->cleanText(implode(' ', $chunks));
        if (mb_strlen($combined) >= 15) {
            return $combined;
        }

        // Last-resort printable ASCII run fallback (excludes PDF structural keywords)
        if (preg_match_all('/[A-Za-z][A-Za-z0-9+#.\-\/]{2,}/', $raw, $wordMatches)) {
            $filtered = array_filter($wordMatches[0], static fn (string $w): bool => !in_array(
                strtolower($w),
                ['pdf', 'obj', 'endobj', 'stream', 'endstream', 'xref', 'trailer', 'startxref', 'flatedecode', 'catalog', 'pages', 'page', 'font', 'helvetica', 'mediabox', 'contents', 'type', 'subtype', 'encoding', 'winansiencoding', 'basefont', 'length', 'filter', 'resources', 'procset'],
                true
            ));
            return $this->cleanText(implode(' ', $filtered));
        }

        return $combined;
    }

    private function extractTextFromPdfContent(string $content): string
    {
        $out = [];

        // Match literal PDF text strings in Tj / ' / " / TJ array operators
        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $tjArrays)) {
            foreach ($tjArrays[1] as $arr) {
                if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $arr, $inner)) {
                    $out[] = strtr(implode('', $inner[1]), ['\\(' => '(', '\\)' => ')', '\\\\' => '\\', '\\n' => ' ', '\\r' => ' ', '\\t' => ' ']);
                }
            }
        }

        if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*(?:Tj|\'|")/s', $content, $tjSingles)) {
            foreach ($tjSingles[1] as $lit) {
                $out[] = strtr($lit, ['\\(' => '(', '\\)' => ')', '\\\\' => '\\', '\\n' => ' ', '\\r' => ' ', '\\t' => ' ']);
            }
        }

        return $this->cleanText(implode(' ', $out));
    }

    /**
     * @param mixed $rawList
     * @return array<int, string>
     */
    private function normalizeStringList(mixed $rawList): array
    {
        if (is_string($rawList) && $rawList !== '') {
            $decoded = json_decode($rawList, true);
            $rawList = is_array($decoded) ? $decoded : explode(',', $rawList);
        }
        if (!is_array($rawList)) {
            return [];
        }

        $seen = [];
        $result = [];
        foreach ($rawList as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $clean = trim((string) $item);
            if ($clean === '') {
                continue;
            }
            $key = strtolower($clean);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function extractKeywords(string $text, int $limit = 20): array
    {
        $normalized = strtolower(strip_tags($text));
        if (!preg_match_all('/[a-z0-9+#.\-\/]{2,}/', $normalized, $matches)) {
            return [];
        }

        $freq = [];
        foreach ($matches[0] as $token) {
            $token = trim($token, '.-/');
            if ($token === '' || strlen($token) < 2 || is_numeric($token)) {
                continue;
            }
            if (in_array($token, self::STOPWORDS, true)) {
                continue;
            }
            $freq[$token] = ($freq[$token] ?? 0) + 1;
        }

        arsort($freq);
        return array_slice(array_keys($freq), 0, $limit);
    }

    private function normalizeCorpus(string $text): string
    {
        $lower = strtolower($text);
        $clean = preg_replace('/\s+/', ' ', $lower);
        return ' ' . trim((string) $clean) . ' ';
    }

    private function corpusContainsTerm(string $paddedNormalizedCorpus, string $term): bool
    {
        $needle = strtolower(trim($term));
        if ($needle === '') {
            return false;
        }

        $quoted = preg_quote($needle, '/');
        if (preg_match('/(^|[^a-z0-9+#])' . $quoted . '([^a-z0-9+#]|$)/', $paddedNormalizedCorpus) === 1) {
            return true;
        }

        // Also allow matching "react.js" <-> "react" or "node.js" <-> "node"
        $stripped = preg_replace('/\.js$/', '', $needle);
        if ($stripped !== null && $stripped !== $needle && $stripped !== '') {
            $quotedStripped = preg_quote($stripped, '/');
            return preg_match('/(^|[^a-z0-9+#])' . $quotedStripped . '([^a-z0-9+#]|$)/', $paddedNormalizedCorpus) === 1;
        }

        return false;
    }

    private function cleanText(string $text): string
    {
        $printable = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', ' ', $text);
        $collapsed = preg_replace('/\s+/', ' ', (string) $printable);
        return trim((string) $collapsed);
    }
}
