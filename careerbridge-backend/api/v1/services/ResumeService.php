<?php
/**
 * CareerBridge - Private Resume Storage Service
 * Phase D: Secure PDF/DOCX uploads, ownership-enforced retrieval, download streaming, and deletion.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use CareerBridge\Validators\StudentValidator;
use PDO;
use PDOException;
use RuntimeException;

final class ResumeService
{
    private PDO $pdo;
    private string $resumeDir;
    private bool $useUnstructured;
    private UnstructuredStorageService $unstructuredStorage;

    public function __construct(?PDO $pdo = null, ?string $resumeDir = null, ?UnstructuredStorageService $unstructuredStorage = null)
    {
        $this->pdo = $pdo ?? cb_db();
        $this->useUnstructured = ($resumeDir === null);
        $this->unstructuredStorage = $unstructuredStorage ?? new UnstructuredStorageService();
        $this->resumeDir = rtrim($resumeDir ?? (CB_STORAGE_PATH . '/resumes'), '/\\');
    }

    /**
     * List resumes belonging strictly to the authenticated student.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, original_filename, mime_type, file_size, is_primary, created_at, updated_at
             FROM resumes
             WHERE user_id = ?
             ORDER BY is_primary DESC, created_at DESC, id DESC'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'original_filename' => (string) $row['original_filename'],
            'mime_type' => (string) $row['mime_type'],
            'file_size' => (int) $row['file_size'],
            'is_primary' => (bool) $row['is_primary'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Store a validated uploaded resume in private storage/resumes/ with randomized filename.
     *
     * @param array<string, mixed> $fileEntry Entry from $_FILES['resume']
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function upload(int $userId, array $fileEntry, bool $makePrimary = true, bool $requireUploadedFile = true): array
    {
        $originalName = (string) ($fileEntry['name'] ?? '');
        $tmpPath = (string) ($fileEntry['tmp_name'] ?? '');
        $size = (int) ($fileEntry['size'] ?? 0);
        $uploadError = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($requireUploadedFile && ($uploadError === UPLOAD_ERR_OK) && !is_uploaded_file($tmpPath)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['resume' => ['Invalid file upload source.']],
            ];
        }

        $validation = StudentValidator::validateResumeFile($originalName, $tmpPath, $size, $uploadError);
        if (!$validation['valid']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => $validation['errors'],
            ];
        }

        if (!is_dir($this->resumeDir)) {
            @mkdir($this->resumeDir, 0750, true);
        }

        $ext = (string) $validation['extension'];
        $safeBaseName = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $validation['safe_original_name']) ?: ('resume.' . $ext);
        $storedFilename = bin2hex(random_bytes(8)) . '_' . $safeBaseName;

        if ($this->useUnstructured) {
            $dirInfo = $this->unstructuredStorage->ensurePersonResumeDir($this->pdo, $userId);
            $targetDir = $dirInfo['absolute_dir'];
            $relativePath = $dirInfo['relative_dir'] . '/' . $storedFilename;
        } else {
            if (!is_dir($this->resumeDir)) {
                @mkdir($this->resumeDir, 0750, true);
            }
            $targetDir = $this->resumeDir;
            $relativePath = 'storage/resumes/' . $storedFilename;
        }
        $destination = $targetDir . DIRECTORY_SEPARATOR . $storedFilename;

        $moved = $requireUploadedFile
            ? move_uploaded_file($tmpPath, $destination)
            : copy($tmpPath, $destination);

        if (!$moved) {
            cb_log_error('resume_upload', 'Failed moving uploaded resume to private storage', ['user_id' => $userId]);
            throw new RuntimeException('Unable to store uploaded resume at this time.');
        }

        @chmod($destination, 0640);

        try {
            $this->pdo->beginTransaction();

            $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM resumes WHERE user_id = ?');
            $countStmt->bindValue(1, $userId, PDO::PARAM_INT);
            $countStmt->execute();
            $existingCount = (int) $countStmt->fetchColumn();

            $shouldBePrimary = $makePrimary || $existingCount === 0;
            if ($shouldBePrimary) {
                $clearStmt = $this->pdo->prepare('UPDATE resumes SET is_primary = 0 WHERE user_id = ?');
                $clearStmt->bindValue(1, $userId, PDO::PARAM_INT);
                $clearStmt->execute();
            }

            $insertStmt = $this->pdo->prepare(
                'INSERT INTO resumes (user_id, original_filename, stored_filename, storage_path, mime_type, file_size, is_primary)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insertStmt->bindValue(1, $userId, PDO::PARAM_INT);
            $insertStmt->bindValue(2, (string) $validation['safe_original_name'], PDO::PARAM_STR);
            $insertStmt->bindValue(3, $storedFilename, PDO::PARAM_STR);
            $insertStmt->bindValue(4, $relativePath, PDO::PARAM_STR);
            $insertStmt->bindValue(5, (string) $validation['mime_type'], PDO::PARAM_STR);
            $insertStmt->bindValue(6, $size, PDO::PARAM_INT);
            $insertStmt->bindValue(7, $shouldBePrimary ? 1 : 0, PDO::PARAM_INT);
            $insertStmt->execute();

            $resumeId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            @unlink($destination);
            cb_log_error('resume_upload', 'Database insert failed for resume', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to save resume metadata at this time.', 0, $e);
        }

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Resume uploaded successfully',
            'data' => [
                'id' => $resumeId,
                'original_filename' => (string) $validation['safe_original_name'],
                'mime_type' => (string) $validation['mime_type'],
                'file_size' => $size,
                'is_primary' => $shouldBePrimary,
            ],
        ];
    }

    /**
     * Fetch a single resume strictly owned by $userId along with verified disk path.
     *
     * @return array{id: int, original_filename: string, mime_type: string, file_size: int, absolute_path: string}|null
     */
    public function getOwnedResumeFile(int $userId, int $resumeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, original_filename, stored_filename, storage_path, mime_type, file_size
             FROM resumes
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $stmt->bindValue(1, $resumeId, PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $realFile = $this->unstructuredStorage->resolveStoredFilePath(
            isset($row['storage_path']) ? (string) $row['storage_path'] : null,
            (string) $row['stored_filename'],
            $this->resumeDir
        );

        if ($realFile === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'original_filename' => (string) $row['original_filename'],
            'mime_type' => (string) $row['mime_type'],
            'file_size' => (int) $row['file_size'],
            'absolute_path' => $realFile,
        ];
    }

    /**
     * Delete a resume owned strictly by $userId and unlink its private file.
     */
    public function deleteOwned(int $userId, int $resumeId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, stored_filename, storage_path, is_primary FROM resumes WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->bindValue(1, $resumeId, PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            $delStmt = $this->pdo->prepare('DELETE FROM resumes WHERE id = ? AND user_id = ?');
            $delStmt->bindValue(1, $resumeId, PDO::PARAM_INT);
            $delStmt->bindValue(2, $userId, PDO::PARAM_INT);
            $delStmt->execute();

            // Promote newest remaining resume if the deleted one was primary
            if ((int) $row['is_primary'] === 1) {
                $nextStmt = $this->pdo->prepare(
                    'SELECT id FROM resumes WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1'
                );
                $nextStmt->bindValue(1, $userId, PDO::PARAM_INT);
                $nextStmt->execute();
                $nextId = $nextStmt->fetchColumn();
                if ($nextId !== false) {
                    $promStmt = $this->pdo->prepare('UPDATE resumes SET is_primary = 1 WHERE id = ?');
                    $promStmt->bindValue(1, (int) $nextId, PDO::PARAM_INT);
                    $promStmt->execute();
                }
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('resume_delete', 'Failed deleting resume row', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to delete resume at this time.', 0, $e);
        }

        $realFile = $this->unstructuredStorage->resolveStoredFilePath(
            isset($row['storage_path']) ? (string) $row['storage_path'] : null,
            (string) $row['stored_filename'],
            $this->resumeDir
        );
        if ($realFile !== null && is_file($realFile)) {
            @unlink($realFile);
            if ($this->useUnstructured) {
                $parentDir = dirname($realFile);
                $items = @scandir($parentDir);
                if (is_array($items) && count($items) === 2) {
                    @rmdir($parentDir);
                }
            }
        }

        return true;
    }
}
