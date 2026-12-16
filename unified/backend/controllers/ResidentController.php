<?php
/**
 * OROCONNECT - Residents (admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../services/ResidentUpdateService.php';
require_once __DIR__ . '/../services/ResidentCreateService.php';
require_once __DIR__ . '/../services/DemoAccountPolicy.php';

class ResidentController
{
    /** GET /residents. */
    public static function getAllResidents(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', []);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            // Missing demo migration must not make ordinary Masterlist reads fail.
            $demoReady=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='synthetic_demo_batches' AND COLUMN_NAME='relationship_mode'")->fetchColumn()===1;
            $demoProjection=$demoReady ? "(SELECT COUNT(*) FROM synthetic_demo_accounts da JOIN synthetic_demo_batches db ON db.batch_id=da.batch_id WHERE da.resident_id=r.id AND db.status='complete' AND db.relationship_mode='isolated_association')" : '0';
            $stmt = $pdo->query(
                'SELECT r.*, u.name, u.email, u.name AS account_name, u.email AS account_email, '.$demoProjection.' AS demo_association_count
                 FROM residents r
                 LEFT JOIN users u ON u.id = r.user_id
                 ORDER BY COALESCE(NULLIF(TRIM(CONCAT_WS(\' \', r.first_name, r.middle_name, r.last_name, r.suffix)), \'\'), u.name) ASC,
                          r.id ASC'
            );
            $rows = $stmt->fetchAll();

            foreach ($rows as &$row) {
                $row['account_is_demo'] = DemoAccountPolicy::reserved($row['account_email'] ?? null);
                $row['has_demo_association'] = (int)$row['demo_association_count']>0;
                $row = self::withDisplayName($row);
            }
            unset($row);

            jsonResponse(true, 'Residents loaded.', [
                'residents' => $rows,
            ]);
        } catch (PDOException $e) {
            error_log('[ResidentController::getAllResidents] ' . 'Operation failed.');
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /** GET /resident/{id}. */
    public static function getResident(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();

        try {
            $row = self::findResident(getDatabase(), $id);
            if ($row === null) {
                jsonResponse(false, 'Resident not found.', [], 404);
            }
            jsonResponse(true, 'Resident loaded.', ['resident' => self::withDisplayName($row)]);
        } catch (PDOException $e) {
            error_log('[ResidentController::getResident] ' . 'Operation failed.');
            jsonResponse(false, 'Database error.', [], 500);
        }
    }

    /** POST /admin/resident/create. */
    public static function createResident(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();
        try {
            $row = ResidentCreateService::create(getDatabase(), (int) $admin['id'], self::readPayload(), $_SESSION['auth_version']??null);
            $row += ['name'=>null,'email'=>null,'account_name'=>null,'account_email'=>null];
        } catch (ResidentCreateException $e) {
            jsonResponse(false, $e->getMessage(), $e->data, $e->getCode());
        } catch (Throwable $e) {
            error_log('[ResidentController::createResident] ' . 'Operation failed.');
            jsonResponse(false, 'Could not create resident.', [], 500);
        }
        jsonResponse(true, 'Resident added to the masterlist.', ['resident'=>self::withDisplayName($row)], 201);
    }

    /** POST /admin/resident/update. */
    public static function updateResident(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();
        $payload = self::readPayload();
        $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $idError = $id === false || $id === null ? ['id' => 'Enter a valid resident id.'] : [];
        if ($idError !== []) {
            jsonResponse(false, 'Enter a valid resident id.', ['errors' => $idError], 422);
        }

        try {
            $pdo = getDatabase();
            ResidentUpdateService::update($pdo, (int) $admin['id'], (int) $id, $payload, $_SESSION['auth_version']??null);
            $row = self::findResident($pdo, (int) $id);
            jsonResponse(true, 'Resident updated.', ['resident' => self::withDisplayName($row)]);
        } catch (ResidentUpdateException $e) {
            jsonResponse(false, $e->getMessage(), ['errors' => $e->errors], $e->getCode());
        } catch (Throwable $e) {
            error_log('[ResidentController::updateResident] update failed: ' . get_class($e));
            jsonResponse(false, 'Could not update resident.', [], 500);
        }
    }

    /** POST /admin/resident/status. */
    public static function changeStatus(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $admin = oroconnect_require_admin();
        $payload = self::readPayload();
        $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $errors = [];
        if ($id === false || $id === null) {
            $errors['id'] = 'Enter a valid resident id.';
        }
        if ($errors !== []) {
            jsonResponse(false, 'Enter a valid resident id.', ['errors' => $errors], 422);
        }

        try {
            $pdo = getDatabase();
            ResidentUpdateService::changeStatus($pdo, (int) $admin['id'], (int) $id, $payload, $_SESSION['auth_version']??null);
            $row = self::findResident($pdo, (int) $id);
            if ($row === null) {
                jsonResponse(false, 'Resident not found.', [], 404);
            }
            jsonResponse(true, 'Resident status updated.', ['resident' => self::withDisplayName($row)]);
        } catch (ResidentUpdateException $e) {
            jsonResponse(false, $e->getMessage(), ['errors' => $e->errors], $e->getCode());
        } catch (Throwable $e) {
            error_log('[ResidentController::changeStatus] update failed: ' . get_class($e));
            jsonResponse(false, 'Could not update resident status.', [], 500);
        }
    }

    /** @return array<string, mixed> */
    private static function readPayload(): array
    {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private static function validatePayload(array $payload, bool $isCreate): array
    {
        return $isCreate ? ResidentCreateService::validate($payload) : ResidentUpdateService::validate($payload);
    }

    private static function normalizeText(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : preg_replace('/\s+/u', ' ', $value);
    }

    /** @return array<string, mixed>|null */
    private static function findResident(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT r.*, u.name, u.email, u.name AS account_name, u.email AS account_email
             FROM residents r LEFT JOIN users u ON u.id = r.user_id
             WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function withDisplayName(array $row): array
    {
        $name = self::normalizeText(implode(' ', array_filter([
            $row['first_name'] ?? null,
            $row['middle_name'] ?? null,
            $row['last_name'] ?? null,
            $row['suffix'] ?? null,
        ], static fn ($value) => $value !== null && trim((string) $value) !== '')));
        $row['display_name'] = $name ?? ($row['account_name'] ?? null);
        $row['update_token'] = ResidentUpdateService::token($row);
        unset($row['face_image']); // Ordinary masterlist screens are not biometric evidence viewers.
        return $row;
    }

}
