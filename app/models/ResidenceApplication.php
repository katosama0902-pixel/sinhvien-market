<?php

namespace App\Models;

use Core\Model;

class ResidenceApplication extends Model
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listForStudent(int $userId): array
    {
        return $this->query(
            'SELECT a.*, c.id AS contract_id, c.contract_number, c.status AS contract_status
             FROM residence_applications a
             LEFT JOIN residence_contracts c ON c.application_id = a.id
             WHERE a.user_id = ?
             ORDER BY a.created_at DESC, a.id DESC',
            [$userId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForReview(): array
    {
        return $this->query(
            'SELECT a.*, u.name AS student_name, u.email AS student_email,
                    sp.student_number, u.university,
                    c.id AS contract_id, c.contract_number, c.status AS contract_status
             FROM residence_applications a
             JOIN users u ON u.id = a.user_id
             LEFT JOIN student_profiles sp ON sp.user_id = u.id
             LEFT JOIN residence_contracts c ON c.application_id = a.id
             ORDER BY FIELD(a.status, "submitted", "under_review", "approved", "rejected", "withdrawn"),
                      a.created_at ASC, a.id ASC'
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listContractsForStudent(int $userId): array
    {
        return $this->query(
            'SELECT c.*, a.application_number
             FROM residence_contracts c
             JOIN residence_applications a ON a.id = c.application_id
             WHERE c.user_id = ?
             ORDER BY c.created_at DESC, c.id DESC',
            [$userId]
        );
    }

    /**
     * One contract with everything the student agreed to, for read-only viewing by
     * the student who holds it. Null when the contract is not theirs.
     *
     * @return array<string, mixed>|null
     */
    public function contractDetailForStudent(int $contractId, int $userId): ?array
    {
        $contract = $this->queryOne(
            'SELECT c.id, c.contract_number, c.start_date, c.end_date, c.status, c.created_at,
                    a.application_number, a.preferred_room_type, a.note AS application_note,
                    a.created_at AS applied_at, a.reviewed_at, a.decision_note,
                    rv.name AS reviewer_name,
                    u.name AS student_name, u.email AS student_email, u.phone AS student_phone,
                    sp.student_number, u.university
             FROM residence_contracts c
             JOIN residence_applications a ON a.id = c.application_id
             JOIN users u ON u.id = c.user_id
             LEFT JOIN users rv ON rv.id = a.reviewed_by
             LEFT JOIN student_profiles sp ON sp.user_id = u.id
             WHERE c.id = ? AND c.user_id = ?
             LIMIT 1',
            [$contractId, $userId]
        );
        if ($contract === null) {
            return null;
        }
        $contract['allocations'] = $this->query(
            'SELECT al.start_date, al.end_date, al.status,
                    b.code AS building_code, b.name AS building_name, b.address AS building_address,
                    f.floor_number, r.room_number, r.room_type, bd.bed_number
             FROM residence_bed_allocations al
             JOIN residence_beds bd ON bd.id = al.bed_id
             JOIN residence_rooms r ON r.id = bd.room_id
             JOIN residence_floors f ON f.id = r.floor_id
             JOIN residence_buildings b ON b.id = f.building_id
             WHERE al.contract_id = ?
             ORDER BY al.start_date DESC, al.id DESC',
            [$contractId]
        );
        $contract['invoices'] = $this->query(
            'SELECT invoice_number, description, issued_at, due_date, total_amount, status
             FROM residence_invoices
             WHERE contract_id = ? AND status <> "void"
             ORDER BY issued_at DESC, id DESC',
            [$contractId]
        );
        return $contract;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listContractsForManagers(): array
    {
        return $this->query(
            'SELECT c.*, a.application_number, u.name AS student_name, sp.student_number
             FROM residence_contracts c
             JOIN residence_applications a ON a.id = c.application_id
             JOIN users u ON u.id = c.user_id
             LEFT JOIN student_profiles sp ON sp.user_id = u.id
             ORDER BY c.created_at DESC, c.id DESC'
        );
    }

    public function hasOverlappingActiveApplication(int $userId, string $startDate, string $endDate): bool
    {
        return $this->findStayConflict($userId, $startDate, $endDate) !== null;
    }

    /**
     * Why a stay from $startDate to $endDate cannot be requested, or null when it can.
     *
     * - PENDING_APPLICATION: one application at a time; wait for the current one to
     *   be decided (or ask the office to withdraw it).
     * - APPLICATION_OVERLAP: the dates overlap a stay already granted (a contract
     *   that is active or waiting for a bed) or another pending application. An
     *   extension is allowed: it must start the day after the current stay ends.
     *
     * @return array<string, mixed>|null
     */
    public function findStayConflict(int $userId, string $startDate, string $endDate, ?int $ignoreApplicationId = null): ?array
    {
        $contract = $this->queryOne(
            "SELECT c.contract_number, c.start_date, c.end_date, c.status
             FROM residence_contracts c
             WHERE c.user_id = ?
               AND c.status IN ('pending_assignment', 'active')
               AND c.start_date <= ? AND c.end_date >= ?
               AND (? IS NULL OR c.application_id <> ?)
             ORDER BY c.end_date DESC
             LIMIT 1",
            [$userId, $endDate, $startDate, $ignoreApplicationId, $ignoreApplicationId]
        );
        if ($contract !== null) {
            return [
                'code' => 'APPLICATION_OVERLAP',
                'kind' => 'contract',
                'contractNumber' => (string)$contract['contract_number'],
                'startDate' => (string)$contract['start_date'],
                'endDate' => (string)$contract['end_date'],
                'extensionFrom' => $this->extensionStartDate($userId),
            ];
        }

        $pending = $this->queryOne(
            "SELECT application_number, start_date, end_date
             FROM residence_applications
             WHERE user_id = ? AND status IN ('submitted', 'under_review')
               AND (? IS NULL OR id <> ?)
             ORDER BY created_at DESC
             LIMIT 1",
            [$userId, $ignoreApplicationId, $ignoreApplicationId]
        );
        if ($pending !== null) {
            $overlaps = $pending['start_date'] <= $endDate && $pending['end_date'] >= $startDate;
            return [
                'code' => $overlaps ? 'APPLICATION_OVERLAP' : 'PENDING_APPLICATION',
                'kind' => 'application',
                'applicationNumber' => (string)$pending['application_number'],
                'startDate' => (string)$pending['start_date'],
                'endDate' => (string)$pending['end_date'],
                'extensionFrom' => $this->extensionStartDate($userId),
            ];
        }
        return null;
    }

    /** First day an extension may start: the day after the latest granted stay ends (null if none). */
    public function extensionStartDate(int $userId): ?string
    {
        $row = $this->queryOne(
            "SELECT MAX(end_date) AS last_end
             FROM residence_contracts
             WHERE user_id = ? AND status IN ('pending_assignment', 'active')",
            [$userId]
        );
        if (empty($row['last_end'])) {
            return null;
        }
        return (new \DateTimeImmutable((string)$row['last_end']))->modify('+1 day')->format('Y-m-d');
    }

    /**
     * The student's current stay, if any, for the registration form.
     *
     * @return array<string, mixed>
     */
    public function stayStatus(int $userId): array
    {
        $current = $this->queryOne(
            "SELECT c.id, c.contract_number, c.start_date, c.end_date, c.status
             FROM residence_contracts c
             WHERE c.user_id = ? AND c.status IN ('pending_assignment', 'active')
             ORDER BY c.end_date DESC
             LIMIT 1",
            [$userId]
        );
        $pending = $this->queryOne(
            "SELECT application_number, start_date, end_date, status
             FROM residence_applications
             WHERE user_id = ? AND status IN ('submitted', 'under_review')
             ORDER BY created_at DESC LIMIT 1",
            [$userId]
        );
        return [
            'currentContract' => $current === null ? null : [
                'id' => (int)$current['id'],
                'contractNumber' => (string)$current['contract_number'],
                'startDate' => (string)$current['start_date'],
                'endDate' => (string)$current['end_date'],
                'status' => (string)$current['status'],
            ],
            'pendingApplication' => $pending === null ? null : [
                'applicationNumber' => (string)$pending['application_number'],
                'startDate' => (string)$pending['start_date'],
                'endDate' => (string)$pending['end_date'],
                'status' => (string)$pending['status'],
            ],
            'extensionFrom' => $this->extensionStartDate($userId),
        ];
    }

    public function submit(int $userId, string $startDate, string $endDate, string $roomType, ?string $note): array
    {
        $this->pdo()->beginTransaction();
        try {
            $this->queryOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $conflict = $this->findStayConflict($userId, $startDate, $endDate);
            if ($conflict !== null) {
                $this->pdo()->rollBack();
                throw new ResidenceStayConflict((string)$conflict['code'], $conflict);
            }

            $number = 'KTX-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $applicationId = $this->insert(
                'INSERT INTO residence_applications (
                    application_number, user_id, start_date, end_date, preferred_room_type, note
                 ) VALUES (?, ?, ?, ?, ?, ?)',
                [$number, $userId, $startDate, $endDate, $roomType, $note]
            );
            $this->execute(
                'INSERT INTO residence_application_events (
                    application_id, actor_id, event_type, from_status, to_status, note
                 ) VALUES (?, ?, ?, ?, ?, ?)',
                [$applicationId, $userId, 'submitted', null, 'submitted', $note]
            );
            $this->pdo()->commit();

            $created = $this->findById($applicationId);
            if ($created === null) {
                throw new \RuntimeException('Submitted residence application could not be reloaded.');
            }
            return $created;
        } catch (\Throwable $e) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        }
    }

    public function review(int $applicationId, int $reviewerId, string $decision, ?string $note): array
    {
        $this->pdo()->beginTransaction();
        try {
            $application = $this->queryOne(
                'SELECT * FROM residence_applications WHERE id = ? FOR UPDATE',
                [$applicationId]
            );
            if ($application === null) {
                $this->pdo()->rollBack();
                throw new \OutOfBoundsException('APPLICATION_NOT_FOUND');
            }

            $fromStatus = (string)$application['status'];
            if (!in_array($fromStatus, ['submitted', 'under_review'], true)) {
                $this->pdo()->rollBack();
                throw new \DomainException('INVALID_STATE_TRANSITION');
            }
            if ($decision === 'under_review' && $fromStatus !== 'submitted') {
                $this->pdo()->rollBack();
                throw new \DomainException('INVALID_STATE_TRANSITION');
            }

            $toStatus = match ($decision) {
                'under_review' => 'under_review',
                'approve' => 'approved',
                'reject' => 'rejected',
                default => throw new \InvalidArgumentException('INVALID_DECISION'),
            };
            $this->execute(
                'UPDATE residence_applications
                 SET status = ?, reviewed_by = ?, reviewed_at = NOW(), decision_note = ?
                 WHERE id = ?',
                [$toStatus, $reviewerId, $note, $applicationId]
            );

            if ($toStatus === 'approved') {
                // The student may have been granted another stay meanwhile.
                $conflict = $this->findStayConflict(
                    (int)$application['user_id'],
                    (string)$application['start_date'],
                    (string)$application['end_date'],
                    $applicationId
                );
                if ($conflict !== null && $conflict['kind'] === 'contract') {
                    $this->pdo()->rollBack();
                    throw new ResidenceStayConflict('STAY_OVERLAP', $conflict);
                }
                $contractNumber = 'HD-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(4)));
                $this->execute(
                    'INSERT INTO residence_contracts (
                        contract_number, application_id, user_id, start_date, end_date, status
                     ) VALUES (?, ?, ?, ?, ?, "pending_assignment")',
                    [
                        $contractNumber,
                        $applicationId,
                        (int)$application['user_id'],
                        $application['start_date'],
                        $application['end_date'],
                    ]
                );
            }

            $this->execute(
                'INSERT INTO residence_application_events (
                    application_id, actor_id, event_type, from_status, to_status, note
                 ) VALUES (?, ?, ?, ?, ?, ?)',
                [$applicationId, $reviewerId, $decision, $fromStatus, $toStatus, $note]
            );
            $this->pdo()->commit();

            $reviewed = $this->findById($applicationId);
            if ($reviewed === null) {
                throw new \RuntimeException('Reviewed residence application could not be reloaded.');
            }
            return $reviewed;
        } catch (\Throwable $e) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findById(int $applicationId): ?array
    {
        return $this->queryOne(
            'SELECT a.*, c.id AS contract_id, c.contract_number, c.status AS contract_status
             FROM residence_applications a
             LEFT JOIN residence_contracts c ON c.application_id = a.id
             WHERE a.id = ?
             LIMIT 1',
            [$applicationId]
        );
    }
}
