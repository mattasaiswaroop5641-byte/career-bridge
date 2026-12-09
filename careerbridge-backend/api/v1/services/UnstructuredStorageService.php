<?php
/**
 * CareerBridge - Local Unstructured DB Storage Service
 * Stores candidate resumes and achievement files locally under:
 *   unstructured db/resume/<User Name>/
 *   unstructured db/achievements/<User Name>/
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;

final class UnstructuredStorageService
{
    private string $baseDir;

    public function __construct(?string $baseDir = null)
    {
        $defaultBase = defined('CB_UNSTRUCTURED_DB_PATH')
            ? CB_UNSTRUCTURED_DB_PATH
            : (CB_BASE_PATH . '/unstructured db');
        $this->baseDir = rtrim($baseDir ?? $defaultBase, '/\\');
        $this->ensureBaseFolders();
    }

    public function getBaseDir(): string
    {
        return $this->baseDir;
    }

    public function getResumeRoot(): string
    {
        return $this->baseDir . DIRECTORY_SEPARATOR . 'resume';
    }

    public function getAchievementsRoot(): string
    {
        return $this->baseDir . DIRECTORY_SEPARATOR . 'achievements';
    }

    public function ensureBaseFolders(): void
    {
        foreach ([$this->baseDir, $this->getResumeRoot(), $this->getAchievementsRoot()] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }

        $htaccess = $this->baseDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nOptions -Indexes\n");
        }
    }

    /**
     * Resolve user's display name from `users` table and sanitize it for use as a folder name.
     */
    public function getPersonFolderName(PDO $pdo, int $userId): string
    {
        $stmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->execute();
        $rawName = $stmt->fetchColumn();

        return self::sanitizePersonFolder(is_string($rawName) ? $rawName : '', $userId);
    }

    /**
     * Build a filesystem-safe folder name directly from the user's name.
     */
    public static function sanitizePersonFolder(string $userName, int $userId): string
    {
        $clean = str_replace(["\0", '/', '\\', ':', '*', '?', '"', '<', '>', '|'], ' ', trim($userName));
        $clean = str_replace('..', '', $clean);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $clean = trim($clean, " .");

        if ($clean === '') {
            return 'user_' . $userId;
        }

        return mb_substr($clean, 0, 80);
    }

    /**
     * Ensure and return the user's resume directory: `unstructured db/resume/<User Name>`.
     *
     * @return array{person_folder: string, absolute_dir: string, relative_dir: string}
     */
    public function ensurePersonResumeDir(PDO $pdo, int $userId): array
    {
        $personFolder = $this->getPersonFolderName($pdo, $userId);
        $absDir = $this->getResumeRoot() . DIRECTORY_SEPARATOR . $personFolder;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0750, true);
        }

        return [
            'person_folder' => $personFolder,
            'absolute_dir' => $absDir,
            'relative_dir' => 'unstructured db/resume/' . $personFolder,
        ];
    }

    /**
     * Ensure and return the user's achievements directory: `unstructured db/achievements/<User Name>`.
     *
     * @return array{person_folder: string, absolute_dir: string, relative_dir: string}
     */
    public function ensurePersonAchievementsDir(PDO $pdo, int $userId): array
    {
        $personFolder = $this->getPersonFolderName($pdo, $userId);
        $absDir = $this->getAchievementsRoot() . DIRECTORY_SEPARATOR . $personFolder;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0750, true);
        }

        return [
            'person_folder' => $personFolder,
            'absolute_dir' => $absDir,
            'relative_dir' => 'unstructured db/achievements/' . $personFolder,
        ];
    }

    /**
     * Write structured achievements snapshot JSON into `unstructured db/achievements/<User Name>/achievements.json`.
     *
     * @param array<int, array<string, mixed>> $achievements
     */
    public function syncAchievementsRecord(PDO $pdo, int $userId, array $achievements): void
    {
        $dirInfo = $this->ensurePersonAchievementsDir($pdo, $userId);
        $jsonPath = $dirInfo['absolute_dir'] . DIRECTORY_SEPARATOR . 'achievements.json';

        $payload = [
            'user_id' => $userId,
            'person_folder' => $dirInfo['person_folder'],
            'updated_at' => gmdate('c'),
            'achievements' => array_values($achievements),
        ];

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded)) {
            @file_put_contents($jsonPath, $encoded);
        }
    }

    /**
     * Resolve a stored relative file path strictly inside either `unstructured db/` or legacy `storage/resumes/`.
     */
    public function resolveStoredFilePath(?string $storagePath, ?string $storedFilename = null, ?string $legacyResumeDir = null): ?string
    {
        $allowedRoots = [];
        $unstructuredReal = realpath($this->baseDir);
        if ($unstructuredReal !== false) {
            $allowedRoots[] = $unstructuredReal;
        }
        $legacyBase = $legacyResumeDir ?? (CB_STORAGE_PATH . '/resumes');
        $legacyReal = realpath($legacyBase);
        if ($legacyReal !== false) {
            $allowedRoots[] = $legacyReal;
        }

        $candidates = [];
        if ($storagePath !== null && trim($storagePath) !== '') {
            $normalizedRel = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim(trim($storagePath), '/\\'));
            $candidates[] = CB_BASE_PATH . DIRECTORY_SEPARATOR . $normalizedRel;
        }
        if ($storedFilename !== null && trim($storedFilename) !== '' && $legacyBase !== '') {
            $candidates[] = rtrim($legacyBase, '/\\') . DIRECTORY_SEPARATOR . basename($storedFilename);
        }

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real === false || !is_file($real)) {
                continue;
            }
            foreach ($allowedRoots as $root) {
                if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    return $real;
                }
            }
        }

        return null;
    }

    /**
     * Resolve a safe achievement file inside the user's `unstructured db/achievements/<User Name>/` folder
     * (or locate by relative path if the user renamed their display name earlier).
     */
    public function resolveAchievementFile(PDO $pdo, int $userId, string $storedName): ?string
    {
        $safeFile = basename(str_replace(["\0", '\\', '/'], '', trim($storedName)));
        if ($safeFile === '' || $safeFile === '.' || $safeFile === '..') {
            return null;
        }

        $achRootReal = realpath($this->getAchievementsRoot());
        if ($achRootReal === false) {
            return null;
        }

        $personFolder = $this->getPersonFolderName($pdo, $userId);
        $directCandidate = $this->getAchievementsRoot() . DIRECTORY_SEPARATOR . $personFolder . DIRECTORY_SEPARATOR . $safeFile;
        $realDirect = realpath($directCandidate);
        if ($realDirect !== false && str_starts_with($realDirect, $achRootReal . DIRECTORY_SEPARATOR) && is_file($realDirect)) {
            return $realDirect;
        }

        return null;
    }
}
