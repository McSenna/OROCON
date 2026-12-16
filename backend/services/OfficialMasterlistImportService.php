<?php

declare(strict_types=1);

require_once __DIR__ . '/ResidentMatchingService.php';

final class OfficialMasterlistImportService
{
    public const IMPORT_LOCK_NAME = 'oroconnect_official_masterlist_import';
    public const RECORD_SOURCE = 'existing_system';

    /** @var array<string, int> */
    private const MAX_LENGTHS = [
        'first_name' => 100,
        'middle_name' => 100,
        'last_name' => 100,
        'suffix' => 20,
        'purok' => 100,
    ];

    /**
     * @param array<string, mixed> $row
     * @return array{source_row:int, first_name:string, middle_name:?string, last_name:string, suffix:?string, purok:string}
     */
    public static function mapWorksheetRow(array $row): array
    {
        return [
            'source_row' => (int) ($row['source_row'] ?? $row['row'] ?? 0),
            'first_name' => self::text($row['FirstName'] ?? $row['first_name'] ?? null) ?? '',
            'middle_name' => self::text($row['MiddleName'] ?? $row['middle_name'] ?? null),
            'last_name' => self::text($row['LastName'] ?? $row['last_name'] ?? null) ?? '',
            'suffix' => self::text($row['ExtName'] ?? $row['suffix'] ?? null),
            'purok' => self::text($row['Purok'] ?? $row['purok'] ?? null) ?? '',
        ];
    }

    /**
     * Plan imports without changing the database.
     *
     * @param list<array<string, mixed>> $sourceRows
     * @param list<array<string, mixed>> $residents
     * @return array{proposed_inserts:list<array<string,mixed>>, skips:list<array<string,mixed>>, review_required:list<array<string,mixed>>}
     */
    public static function plan(array $sourceRows, array $residents): array
    {
        $mappedRows = array_map([self::class, 'mapWorksheetRow'], $sourceRows);
        $groups = [];
        $rowKeys = [];
        foreach ($mappedRows as $row) {
            $key = self::identityKey($row);
            $rowKeys[$row['source_row']] = $key;
            $groups[$key][] = $row;
        }

        $proposed = [];
        $skips = [];
        $review = [];
        $duplicateKeys = [];
        foreach ($groups as $key => $group) {
            if (count($group) > 1) {
                $duplicateKeys[$key] = true;
                $review[] = [
                    'reason' => 'duplicate_identity_in_workbook',
                    'row_count' => count($group),
                    'source_rows' => array_values(array_map(static fn (array $row): int => $row['source_row'], $group)),
                ];
            }
        }

        foreach ($mappedRows as $row) {
            $key = $rowKeys[$row['source_row']];
            if (isset($duplicateKeys[$key])) {
                continue;
            }

            $invalidReasons = self::validationReasons($row);
            if ($invalidReasons !== []) {
                $review[] = [
                    'reason' => 'invalid_or_incomplete_masterlist_row',
                    'source_rows' => [$row['source_row']],
                    'details' => $invalidReasons,
                ];
                continue;
            }

            $exactResidents = array_values(array_filter(
                $residents,
                static fn (array $resident): bool => self::identityKey($resident) === $key
            ));
            if (count($exactResidents) > 1) {
                $review[] = [
                    'reason' => 'multiple_existing_resident_records',
                    'source_rows' => [$row['source_row']],
                    'existing_record_count' => count($exactResidents),
                ];
                continue;
            }
            if ($exactResidents !== []) {
                $existing = $exactResidents[0];
                if (!ResidentMatchingService::isEligibleOfficialRecord($existing)) {
                    $review[] = [
                        'reason' => 'existing_exact_identity_not_active_official_masterlist',
                        'source_rows' => [$row['source_row']],
                    ];
                } else {
                    $skips[] = [
                        'reason' => 'exact_identity_already_exists',
                        'source_rows' => [$row['source_row']],
                    ];
                }
                continue;
            }

            $proposed[] = $row;
        }

        return [
            'proposed_inserts' => $proposed,
            'skips' => $skips,
            'review_required' => $review,
        ];
    }

    /**
     * Insert an already-planned batch. Caller must hold the import lock and transaction,
     * and must recompute the plan from a locked fresh resident snapshot first.
     *
     * @param list<array<string, mixed>> $records
     */
    public static function insert(PDO $pdo, array $records): int
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Masterlist insert requires an active transaction.');
        }

        $stmt = $pdo->prepare(
            "INSERT INTO residents
                (user_id, first_name, middle_name, last_name, suffix, purok,
                 masterlist_status, record_source)
             VALUES
                (NULL, :first_name, :middle_name, :last_name, :suffix, :purok,
                 'active', :record_source)"
        );

        foreach ($records as $record) {
            $stmt->execute([
                ':first_name' => $record['first_name'],
                ':middle_name' => $record['middle_name'],
                ':last_name' => $record['last_name'],
                ':suffix' => $record['suffix'],
                ':purok' => $record['purok'],
                ':record_source' => self::RECORD_SOURCE,
            ]);
        }

        return count($records);
    }

    public static function acquireImportLock(PDO $pdo, int $timeoutSeconds = 15): bool
    {
        $stmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout_seconds)');
        $stmt->bindValue(':lock_name', self::IMPORT_LOCK_NAME);
        $stmt->bindValue(':timeout_seconds', max(0, $timeoutSeconds), PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() === 1;
    }

    public static function releaseImportLock(PDO $pdo): void
    {
        $stmt = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $stmt->execute([':lock_name' => self::IMPORT_LOCK_NAME]);
    }

    /** @param array<string, mixed> $record */
    public static function identityKey(array $record): string
    {
        $identity = [
            ResidentMatchingService::normalizePurok($record['purok'] ?? null),
            ResidentMatchingService::normalizeName($record['last_name'] ?? null),
            ResidentMatchingService::normalizeName($record['first_name'] ?? null),
            ResidentMatchingService::normalizeName($record['middle_name'] ?? null),
            ResidentMatchingService::normalizeSuffix($record['suffix'] ?? null),
        ];

        return hash('sha256', json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, mixed> $row
     * @return list<string>
     */
    private static function validationReasons(array $row): array
    {
        $reasons = [];
        if ((int) ($row['source_row'] ?? 0) < 1) {
            $reasons[] = 'missing_source_row_number';
        }
        foreach (['first_name', 'last_name', 'purok'] as $field) {
            if (ResidentMatchingService::normalizeName($row[$field] ?? null) === '') {
                $reasons[] = 'missing_' . $field;
            }
        }
        foreach (self::MAX_LENGTHS as $field => $maxLength) {
            $value = (string) ($row[$field] ?? '');
            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                $reasons[] = $field . '_exceeds_column_limit';
            }
        }

        return $reasons;
    }

    private static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}