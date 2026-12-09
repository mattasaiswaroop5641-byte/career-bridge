<?php
/**
 * CareerBridge - Online Interview Chat Service
 * Enables persistent chat threads between HR / Employers and shortlisted candidates.
 * Enforces strict job/application ownership and shortlist gating.
 */

declare(strict_types=1);

namespace CareerBridge\Services;

use PDO;
use PDOException;
use RuntimeException;

final class InterviewChatService
{
    public const MAX_MESSAGE_LENGTH = 2000;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? cb_db();
    }

    /**
     * Fetch interview chat thread for an application owned by the authenticated employer.
     * Marks unread student messages as read.
     *
     * @return array<string, mixed>|null
     */
    public function getThreadForEmployer(int $employerUserId, int $applicationId): ?array
    {
        $app = $this->findApplicationForEmployer($employerUserId, $applicationId);
        if ($app === null) {
            return null;
        }

        $this->markIncomingAsRead($applicationId, 'student');
        return $this->buildThreadPayload($app);
    }

    /**
     * Send an interview chat message as the owning employer (requires status = 'shortlisted').
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function sendMessageAsEmployer(int $employerUserId, int $applicationId, string $rawMessage): array
    {
        $app = $this->findApplicationForEmployer($employerUserId, $applicationId);
        if ($app === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Application not found'];
        }

        return $this->insertMessage(
            $app,
            $employerUserId,
            'employer',
            (int) $app['student_id'],
            $rawMessage
        );
    }

    /**
     * Fetch interview chat thread for an application owned by the authenticated student.
     * Marks unread employer messages as read.
     *
     * @return array<string, mixed>|null
     */
    public function getThreadForStudent(int $studentUserId, int $applicationId): ?array
    {
        $app = $this->findApplicationForStudent($studentUserId, $applicationId);
        if ($app === null) {
            return null;
        }

        $this->markIncomingAsRead($applicationId, 'employer');
        return $this->buildThreadPayload($app);
    }

    /**
     * Send an interview chat message as the owning student (requires status = 'shortlisted').
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    public function sendMessageAsStudent(int $studentUserId, int $applicationId, string $rawMessage): array
    {
        $app = $this->findApplicationForStudent($studentUserId, $applicationId);
        if ($app === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Application not found'];
        }

        return $this->insertMessage(
            $app,
            $studentUserId,
            'student',
            (int) $app['employer_user_id'],
            $rawMessage
        );
    }

    /**
     * @param array<string, mixed> $app
     * @return array{ok: bool, status: int, message: string, errors?: array<string, array<int, string>>, data?: array<string, mixed>}
     */
    private function insertMessage(
        array $app,
        int $senderUserId,
        string $senderRole,
        int $recipientUserId,
        string $rawMessage
    ): array {
        if ((string) $app['status'] !== 'shortlisted') {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'Online interview chat is available only after HR shortlists the candidate.',
            ];
        }

        $cleanMessage = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $rawMessage));
        if ($cleanMessage === '') {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['message' => ['Message cannot be empty.']],
            ];
        }

        if (mb_strlen($cleanMessage) > self::MAX_MESSAGE_LENGTH) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['message' => ['Message must not exceed ' . self::MAX_MESSAGE_LENGTH . ' characters.']],
            ];
        }

        $applicationId = (int) $app['id'];

        try {
            $this->pdo->beginTransaction();

            $ins = $this->pdo->prepare(
                'INSERT INTO interview_messages (application_id, sender_user_id, sender_role, message)
                 VALUES (?, ?, ?, ?)'
            );
            $ins->bindValue(1, $applicationId, PDO::PARAM_INT);
            $ins->bindValue(2, $senderUserId, PDO::PARAM_INT);
            $ins->bindValue(3, $senderRole, PDO::PARAM_STR);
            $ins->bindValue(4, $cleanMessage, PDO::PARAM_STR);
            $ins->execute();
            $messageId = (int) $this->pdo->lastInsertId();

            if ($recipientUserId > 0) {
                $notif = $this->pdo->prepare(
                    "INSERT INTO notifications (user_id, type, title, message, metadata)
                     VALUES (?, 'interview_message', ?, ?, ?)"
                );
                $notifTitle = $senderRole === 'employer'
                    ? 'Interview message from ' . (string) $app['company_name']
                    : 'Interview reply from ' . (string) $app['candidate_name'];
                $snippet = mb_strlen($cleanMessage) > 120
                    ? mb_substr($cleanMessage, 0, 117) . '...'
                    : $cleanMessage;
                $notif->execute([
                    $recipientUserId,
                    $notifTitle,
                    $snippet,
                    json_encode([
                        'application_id' => $applicationId,
                        'job_id' => (int) $app['job_id'],
                        'message_id' => $messageId,
                    ]),
                ]);
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            cb_log_error('interview_chat_send', 'Failed saving interview message', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to send interview message at this time.', 0, $e);
        }

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Interview message sent',
            'data' => $this->buildThreadPayload($app),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findApplicationForEmployer(int $employerUserId, int $applicationId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                a.id, a.job_id, a.student_id, a.status,
                j.title AS job_title, j.company_name,
                ep.user_id AS employer_user_id,
                su.name AS candidate_name
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             INNER JOIN employer_profiles ep ON ep.id = j.employer_id
             INNER JOIN users su ON su.id = a.student_id
             WHERE a.id = ? AND ep.user_id = ? AND j.source = 'employer'
             LIMIT 1"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $employerUserId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findApplicationForStudent(int $studentUserId, int $applicationId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                a.id, a.job_id, a.student_id, a.status,
                j.title AS job_title, j.company_name,
                COALESCE(ep.user_id, 0) AS employer_user_id,
                su.name AS candidate_name
             FROM applications a
             INNER JOIN jobs j ON j.id = a.job_id
             LEFT JOIN employer_profiles ep ON ep.id = j.employer_id
             INNER JOIN users su ON su.id = a.student_id
             WHERE a.id = ? AND a.student_id = ?
             LIMIT 1"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $studentUserId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function markIncomingAsRead(int $applicationId, string $incomingSenderRole): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE interview_messages
             SET read_at = NOW()
             WHERE application_id = ? AND sender_role = ? AND read_at IS NULL'
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->bindValue(2, $incomingSenderRole, PDO::PARAM_STR);
        $stmt->execute();
    }

    /**
     * @param array<string, mixed> $app
     * @return array<string, mixed>
     */
    private function buildThreadPayload(array $app): array
    {
        $applicationId = (int) $app['id'];

        $stmt = $this->pdo->prepare(
            "SELECT
                m.id, m.application_id, m.sender_user_id, m.sender_role,
                m.message, m.read_at, m.created_at,
                u.name AS sender_name
             FROM interview_messages m
             INNER JOIN users u ON u.id = m.sender_user_id
             WHERE m.application_id = ?
             ORDER BY m.created_at ASC, m.id ASC"
        );
        $stmt->bindValue(1, $applicationId, PDO::PARAM_INT);
        $stmt->execute();

        $messages = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'application_id' => (int) $row['application_id'],
            'sender_user_id' => (int) $row['sender_user_id'],
            'sender_role' => (string) $row['sender_role'],
            'sender_name' => (string) $row['sender_name'],
            'message' => (string) $row['message'],
            'read_at' => $row['read_at'],
            'created_at' => (string) $row['created_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'application_id' => $applicationId,
            'job_id' => (int) $app['job_id'],
            'job_title' => (string) $app['job_title'],
            'company_name' => (string) $app['company_name'],
            'candidate_name' => (string) $app['candidate_name'],
            'status' => (string) $app['status'],
            'can_chat' => (string) $app['status'] === 'shortlisted',
            'messages' => $messages,
        ];
    }
}
