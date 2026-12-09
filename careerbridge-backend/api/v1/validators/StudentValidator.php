<?php
/**
 * CareerBridge - Student Input & Resume Validator
 * Phase D: Server-side validation for student profile updates, job applications, and resume uploads.
 */

declare(strict_types=1);

namespace CareerBridge\Validators;

final class StudentValidator
{
    public const ALLOWED_JOB_TYPES = ['full-time', 'part-time', 'internship', 'contract', 'remote', 'freelance'];
    public const MAX_RESUME_BYTES = 20971520; // 20 MB
    public const ALLOWED_RESUME_EXTENSIONS = ['pdf', 'docx'];
    public const ALLOWED_RESUME_MIMES = [
        'pdf' => [
            'application/pdf',
            'application/x-pdf',
            'application/acrobat',
            'application/vnd.pdf',
            'application/octet-stream',
        ],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
    ];

    /**
     * Validate PUT /student/profile request payload.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateProfileUpdate(array $input): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors['name'][] = 'Full name must be between 2 and 150 characters.';
        }

        $headline = trim((string) ($input['headline'] ?? ''));
        if (mb_strlen($headline) > 200) {
            $errors['headline'][] = 'Headline must not exceed 200 characters.';
        }

        $phone = trim((string) ($input['phone'] ?? ''));
        if ($phone !== '' && (!preg_match('/^[0-9+\-\s().]{7,25}$/', $phone) || mb_strlen($phone) > 30)) {
            $errors['phone'][] = 'Phone number must be 7 to 25 valid phone characters.';
        }

        $location = trim((string) ($input['location'] ?? ''));
        if (mb_strlen($location) > 150) {
            $errors['location'][] = 'Location must not exceed 150 characters.';
        }

        $bio = trim((string) ($input['bio'] ?? ''));
        if (mb_strlen($bio) > 5000) {
            $errors['bio'][] = 'Professional summary must not exceed 5000 characters.';
        }

        $experienceYears = 0.0;
        if (isset($input['experience_years']) && $input['experience_years'] !== '') {
            if (!is_numeric($input['experience_years']) || (float) $input['experience_years'] < 0 || (float) $input['experience_years'] > 60) {
                $errors['experience_years'][] = 'Experience years must be between 0 and 60.';
            } else {
                $experienceYears = round((float) $input['experience_years'], 1);
            }
        }

        $skills = [];
        if (isset($input['skills'])) {
            if (!is_array($input['skills'])) {
                $errors['skills'][] = 'Skills must be an array of skill names.';
            } else {
                foreach (array_slice($input['skills'], 0, 30) as $skill) {
                    if (is_string($skill)) {
                        $trimmed = trim($skill);
                        if ($trimmed !== '' && mb_strlen($trimmed) <= 60) {
                            $skills[] = $trimmed;
                        }
                    }
                }
                $skills = array_values(array_unique($skills));
            }
        }

        $preferredJobTypes = [];
        if (isset($input['preferred_job_types'])) {
            if (!is_array($input['preferred_job_types'])) {
                $errors['preferred_job_types'][] = 'Preferred job types must be an array.';
            } else {
                foreach ($input['preferred_job_types'] as $jt) {
                    $normalized = strtolower(trim((string) $jt));
                    if (!in_array($normalized, self::ALLOWED_JOB_TYPES, true)) {
                        $errors['preferred_job_types'][] = 'Invalid preferred job type: ' . $normalized;
                        break;
                    }
                    $preferredJobTypes[] = $normalized;
                }
                $preferredJobTypes = array_values(array_unique($preferredJobTypes));
            }
        }

        $education = [];
        if (isset($input['education'])) {
            if (!is_array($input['education'])) {
                $errors['education'][] = 'Education must be an array of entries.';
            } else {
                foreach (array_slice($input['education'], 0, 10) as $idx => $entry) {
                    if (!is_array($entry)) {
                        $errors['education'][] = 'Each education entry must be an object.';
                        break;
                    }
                    $degree = trim((string) ($entry['degree'] ?? ''));
                    $institution = trim((string) ($entry['institution'] ?? ''));
                    $field = trim((string) ($entry['field'] ?? ''));
                    $year = trim((string) ($entry['graduation_year'] ?? ''));

                    if ($degree === '' || $institution === '') {
                        $errors['education'][] = 'Education entry #' . ($idx + 1) . ' requires degree and institution.';
                        break;
                    }
                    $education[] = [
                        'degree' => mb_substr($degree, 0, 120),
                        'institution' => mb_substr($institution, 0, 150),
                        'field' => $field !== '' ? mb_substr($field, 0, 120) : null,
                        'graduation_year' => $year !== '' ? mb_substr($year, 0, 10) : null,
                    ];
                }
            }
        }

        $achievements = [];
        if (isset($input['achievements'])) {
            if (!is_array($input['achievements'])) {
                $errors['achievements'][] = 'Achievements must be an array of entries.';
            } else {
                foreach (array_slice($input['achievements'], 0, 15) as $idx => $entry) {
                    if (!is_array($entry)) {
                        $errors['achievements'][] = 'Each achievement entry must be an object.';
                        break;
                    }
                    $title = trim((string) ($entry['title'] ?? ''));
                    $issuer = trim((string) ($entry['issuer'] ?? ''));
                    $year = trim((string) ($entry['year'] ?? ''));
                    $description = trim((string) ($entry['description'] ?? ''));

                    $attachmentFilename = isset($entry['attachment_filename']) && is_string($entry['attachment_filename'])
                        ? basename(str_replace(["\0", '\\', '/'], '', trim($entry['attachment_filename'])))
                        : '';
                    $attachmentStored = isset($entry['attachment_stored_name']) && is_string($entry['attachment_stored_name'])
                        ? basename(str_replace(["\0", '\\', '/'], '', trim($entry['attachment_stored_name'])))
                        : '';
                    $attachmentMime = isset($entry['attachment_mime']) && is_string($entry['attachment_mime'])
                        ? mb_substr(trim($entry['attachment_mime']), 0, 120)
                        : '';
                    $attachmentSize = isset($entry['attachment_size']) && is_numeric($entry['attachment_size'])
                        ? max(0, (int) $entry['attachment_size'])
                        : null;

                    if ($attachmentStored !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $attachmentStored) !== 1) {
                        $attachmentStored = '';
                    }

                    if ($title === '') {
                        $errors['achievements'][] = 'Achievement #' . ($idx + 1) . ' requires a title.';
                        break;
                    }
                    $achievements[] = [
                        'title' => mb_substr($title, 0, 150),
                        'issuer' => $issuer !== '' ? mb_substr($issuer, 0, 150) : null,
                        'year' => $year !== '' ? mb_substr($year, 0, 20) : null,
                        'description' => $description !== '' ? mb_substr($description, 0, 600) : null,
                        'attachment_filename' => ($attachmentFilename !== '' && $attachmentStored !== '') ? mb_substr($attachmentFilename, 0, 255) : null,
                        'attachment_stored_name' => $attachmentStored !== '' ? mb_substr($attachmentStored, 0, 255) : null,
                        'attachment_mime' => ($attachmentMime !== '' && $attachmentStored !== '') ? $attachmentMime : null,
                        'attachment_size' => ($attachmentSize !== null && $attachmentStored !== '') ? $attachmentSize : null,
                    ];
                }
            }
        }

        $urls = [];
        foreach (['portfolio_url', 'linkedin_url', 'github_url'] as $urlField) {
            $rawUrl = trim((string) ($input[$urlField] ?? ''));
            if ($rawUrl !== '') {
                $scheme = strtolower((string) (parse_url($rawUrl, PHP_URL_SCHEME) ?? ''));
                if (
                    mb_strlen($rawUrl) > 500
                    || filter_var($rawUrl, FILTER_VALIDATE_URL) === false
                    || !in_array($scheme, ['http', 'https'], true)
                ) {
                    $errors[$urlField][] = 'Must be a valid HTTP or HTTPS URL (max 500 characters).';
                } else {
                    $urls[$urlField] = $rawUrl;
                }
            } else {
                $urls[$urlField] = null;
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'name' => $name,
                'headline' => $headline !== '' ? $headline : null,
                'phone' => $phone !== '' ? $phone : null,
                'location' => $location !== '' ? $location : null,
                'bio' => $bio !== '' ? $bio : null,
                'experience_years' => $experienceYears,
                'skills' => $skills,
                'preferred_job_types' => $preferredJobTypes,
                'education' => $education,
                'achievements' => $achievements,
                'portfolio_url' => $urls['portfolio_url'] ?? null,
                'linkedin_url' => $urls['linkedin_url'] ?? null,
                'github_url' => $urls['github_url'] ?? null,
            ],
        ];
    }

    /**
     * Validate application submission payload for POST /jobs/{id}/apply.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, data: array<string, mixed>}
     */
    public static function validateApplication(array $input): array
    {
        $errors = [];
        $resumeId = null;

        if (isset($input['resume_id']) && $input['resume_id'] !== '' && $input['resume_id'] !== null) {
            $rawResumeId = trim((string) $input['resume_id']);
            if (!ctype_digit($rawResumeId) || (int) $rawResumeId <= 0) {
                $errors['resume_id'][] = 'Selected resume_id must be a positive integer.';
            } else {
                $resumeId = (int) $rawResumeId;
            }
        }

        $coverLetter = trim((string) ($input['cover_letter'] ?? ''));
        if (mb_strlen($coverLetter) > 4000) {
            $errors['cover_letter'][] = 'Cover letter must not exceed 4000 characters.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'data' => [
                'resume_id' => $resumeId,
                'cover_letter' => $coverLetter !== '' ? $coverLetter : null,
            ],
        ];
    }

    /**
     * Validate uploaded resume metadata, extension, size, magic bytes, and real MIME type.
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, extension?: string, mime_type?: string, safe_original_name?: string}
     */
    public static function validateResumeFile(string $originalName, string $tmpPath, int $size, int $uploadError = UPLOAD_ERR_OK): array
    {
        $errors = [];

        if ($uploadError !== UPLOAD_ERR_OK) {
            if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                $errors['resume'][] = 'Uploaded resume exceeds the maximum allowed size (20 MB).';
            } else {
                $errors['resume'][] = 'File upload failed (error code ' . $uploadError . ').';
            }
            return ['valid' => false, 'errors' => $errors];
        }

        $cleanOriginal = basename(str_replace(["\0", '\\'], ['', '/'], trim($originalName)));
        if ($cleanOriginal === '') {
            $errors['resume'][] = 'A valid resume filename is required.';
            return ['valid' => false, 'errors' => $errors];
        }

        // Block double-extension script disguises such as resume.php.pdf
        if (preg_match('/\.(php|phtml|phar|exe|bat|cmd|sh|js|html|htm|svg)\./i', $cleanOriginal) === 1) {
            $errors['resume'][] = 'Filename contains disallowed executable or script extensions.';
            return ['valid' => false, 'errors' => $errors];
        }

        $ext = strtolower((string) pathinfo($cleanOriginal, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_RESUME_EXTENSIONS, true)) {
            $errors['resume'][] = 'Only PDF and DOCX resume files are allowed.';
            return ['valid' => false, 'errors' => $errors];
        }

        if ($size <= 0 || $size > self::MAX_RESUME_BYTES) {
            $errors['resume'][] = 'Resume file size must be between 1 byte and 20 MB.';
            return ['valid' => false, 'errors' => $errors];
        }

        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            $errors['resume'][] = 'Uploaded temporary file could not be read.';
            return ['valid' => false, 'errors' => $errors];
        }

        $detectedMime = self::detectFileMime($tmpPath);
        if (!in_array($detectedMime, self::ALLOWED_RESUME_MIMES[$ext], true)) {
            $errors['resume'][] = 'File contents do not match the allowed PDF or DOCX MIME type.';
            return ['valid' => false, 'errors' => $errors];
        }

        // Verify magic bytes signature (allow up to 1024-byte header search for PDF per spec)
        $header = @file_get_contents($tmpPath, false, null, 0, 1024);
        if ($header === false) {
            $errors['resume'][] = 'Unable to inspect uploaded file signature.';
            return ['valid' => false, 'errors' => $errors];
        }

        if ($ext === 'pdf') {
            if (!str_contains($header, '%PDF-')) {
                $errors['resume'][] = 'Invalid PDF file signature.';
                return ['valid' => false, 'errors' => $errors];
            }
            $detectedMime = 'application/pdf';
        }

        if ($ext === 'docx') {
            if (!str_starts_with($header, "PK\x03\x04")) {
                $errors['resume'][] = 'Invalid DOCX archive signature.';
                return ['valid' => false, 'errors' => $errors];
            }
            if (class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($tmpPath) !== true) {
                    $errors['resume'][] = 'Uploaded DOCX archive could not be opened.';
                    return ['valid' => false, 'errors' => $errors];
                }
                $hasDocXml = $zip->locateName('word/document.xml') !== false;
                $hasContentTypes = $zip->locateName('[Content_Types].xml') !== false;
                $zip->close();
                if (!$hasDocXml || !$hasContentTypes) {
                    $errors['resume'][] = 'Uploaded file is not a valid Word DOCX document.';
                    return ['valid' => false, 'errors' => $errors];
                }
            }
            $detectedMime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }

        return [
            'valid' => true,
            'errors' => [],
            'extension' => $ext,
            'mime_type' => $detectedMime,
            'safe_original_name' => mb_substr($cleanOriginal, 0, 255),
        ];
    }

    /**
     * Validate an uploaded achievement proof/certificate file (PDF, DOCX, PNG, JPG/JPEG, TXT up to 20 MB).
     *
     * @return array{valid: bool, errors: array<string, array<int, string>>, extension?: string, mime_type?: string, safe_original_name?: string}
     */
    public static function validateAchievementFile(string $originalName, string $tmpPath, int $size, int $uploadError = UPLOAD_ERR_OK): array
    {
        $errors = [];

        if ($uploadError !== UPLOAD_ERR_OK) {
            $errors['file'][] = 'File upload failed (error code ' . $uploadError . ').';
            return ['valid' => false, 'errors' => $errors];
        }

        $cleanOriginal = basename(str_replace(["\0", '\\'], ['', '/'], trim($originalName)));
        if ($cleanOriginal === '') {
            $errors['file'][] = 'A valid achievement filename is required.';
            return ['valid' => false, 'errors' => $errors];
        }

        if (preg_match('/\.(php|phtml|phar|exe|bat|cmd|sh|js|html|htm|svg)\./i', $cleanOriginal) === 1) {
            $errors['file'][] = 'Filename contains disallowed executable or script extensions.';
            return ['valid' => false, 'errors' => $errors];
        }

        $ext = strtolower((string) pathinfo($cleanOriginal, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'docx', 'png', 'jpg', 'jpeg', 'txt'];
        if (!in_array($ext, $allowedExt, true)) {
            $errors['file'][] = 'Only PDF, DOCX, PNG, JPG, and TXT achievement files are allowed.';
            return ['valid' => false, 'errors' => $errors];
        }

        if ($size <= 0 || $size > self::MAX_RESUME_BYTES) {
            $errors['file'][] = 'Achievement file size must be between 1 byte and 20 MB.';
            return ['valid' => false, 'errors' => $errors];
        }

        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            $errors['file'][] = 'Uploaded temporary file could not be read.';
            return ['valid' => false, 'errors' => $errors];
        }

        $allowedMimes = [
            'pdf' => ['application/pdf'],
            'docx' => self::ALLOWED_RESUME_MIMES['docx'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg'],
            'txt' => ['text/plain', 'application/octet-stream'],
        ];

        $detectedMime = self::detectFileMime($tmpPath);
        if (!in_array($detectedMime, $allowedMimes[$ext], true)) {
            $errors['file'][] = 'File contents do not match the allowed certificate/achievement format.';
            return ['valid' => false, 'errors' => $errors];
        }

        $header = @file_get_contents($tmpPath, false, null, 0, 8);
        if ($header === false) {
            $errors['file'][] = 'Unable to inspect uploaded file signature.';
            return ['valid' => false, 'errors' => $errors];
        }

        if ($ext === 'pdf' && !str_starts_with($header, '%PDF-')) {
            $errors['file'][] = 'Invalid PDF file signature.';
            return ['valid' => false, 'errors' => $errors];
        }
        if ($ext === 'docx') {
            if (!str_starts_with($header, "PK\x03\x04")) {
                $errors['file'][] = 'Invalid DOCX archive signature.';
                return ['valid' => false, 'errors' => $errors];
            }
            $detectedMime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        if ($ext === 'png' && !str_starts_with($header, "\x89PNG\r\n\x1a\n")) {
            $errors['file'][] = 'Invalid PNG image signature.';
            return ['valid' => false, 'errors' => $errors];
        }
        if (($ext === 'jpg' || $ext === 'jpeg') && !str_starts_with($header, "\xff\xd8\xff")) {
            $errors['file'][] = 'Invalid JPEG image signature.';
            return ['valid' => false, 'errors' => $errors];
        }

        return [
            'valid' => true,
            'errors' => [],
            'extension' => $ext,
            'mime_type' => $detectedMime,
            'safe_original_name' => mb_substr($cleanOriginal, 0, 255),
        ];
    }

    private static function detectFileMime(string $filePath): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string) finfo_file($finfo, $filePath);
                finfo_close($finfo);
                if ($mime !== '') {
                    return strtolower($mime);
                }
            }
        }

        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($filePath);
            if (is_string($mime) && $mime !== '') {
                return strtolower($mime);
            }
        }

        return 'application/octet-stream';
    }
}
