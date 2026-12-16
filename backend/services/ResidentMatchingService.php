<?php
/**
 * OROCONNECT - internal resident masterlist matching for registration.
 *
 * This service classifies candidates only. It never links accounts, changes
 * residents.user_id, or exposes candidate records to guest clients.
 */

declare(strict_types=1);

final class ResidentMatchingService
{
    public const NO_MATCH = 'no_match';
    public const POSSIBLE_MATCH = 'possible_match';
    public const AMBIGUOUS_MATCH = 'ambiguous_match';
    public const ALREADY_LINKED = 'already_linked';
    public const CONFLICTING_IDENTITY = 'conflicting_identity';
    public const OFFICIAL_RECORD_SOURCES = ['admin_entry', 'existing_system'];

    /**
     * Read candidate rows for internal registration classification.
     *
     * @param array<string, mixed> $input
     * @return array{classification:string, candidate_count:int, unlinked_candidate_count:int, strong_candidate_count:int, candidates:list<array<string,mixed>>}
     */
    public static function classify(PDO $pdo, array $input): array
    {
        $stmt = $pdo->query(
            'SELECT id, user_id, first_name, middle_name, last_name, suffix,
                  purok, record_source, masterlist_status
             FROM residents
              WHERE first_name IS NOT NULL AND last_name IS NOT NULL
             AND masterlist_status = \'active\'
             AND record_source IN (\'admin_entry\', \'existing_system\')'
        );

        return self::classifyCandidates($input, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lock a current view including inactive official records: a different
     * namesake must not become active between classification and commit.
     * Imports/new exact rows are excluded by RegistrationMasterlistLock.
     */
    public static function classifyForRegistration(PDO $pdo, array $input): array
    {
        if (!$pdo->inTransaction()) throw new LogicException('Registration matching requires a transaction.');
        $stmt=$pdo->query(
            "SELECT id, user_id, first_name, middle_name, last_name, suffix,
                    purok, record_source, masterlist_status
             FROM residents
             WHERE first_name IS NOT NULL AND last_name IS NOT NULL
               AND record_source IN ('admin_entry', 'existing_system')
             FOR UPDATE"
        );
        return self::classifyCandidates($input,$stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Pure classification function used by the database wrapper and tests.
     * Candidate details stay internal to the caller.
     *
     * Compare all four name fields ignoring case and whitespace formatting.
     * Stored values are never changed. Blank optional names are not wildcards.
     * Conflicting optional names with the same first/last names require review,
     * rather than creating another resident. Purok never establishes identity.
     *
     * @param array<string, mixed> $input
     * @param list<array<string, mixed>> $residents
     * @return array{classification:string, candidate_count:int, unlinked_candidate_count:int, strong_candidate_count:int, candidates:list<array<string,mixed>>}
     */
    public static function classifyCandidates(array $input, array $residents): array
    {
        $names = self::comparisonNames($input);
        if ($names === null) {
            return self::result(self::NO_MATCH, []);
        }

        $exactMatches = [];
        $conflictingNames = [];
        foreach ($residents as $resident) {
            if (!self::isEligibleOfficialRecord($resident)) {
                continue;
            }

            $candidateNames = self::comparisonNames($resident);
            if ($candidateNames === null) {
                continue;
            }
            $candidate = [
                'id' => (int) ($resident['id'] ?? 0),
                'user_id' => $resident['user_id'] ?? null,
                'record_source' => (string) ($resident['record_source'] ?? ''),
                'masterlist_status' => (string) ($resident['masterlist_status'] ?? ''),
                // Keep the legacy isolated approval gate strict: newly discovered
                // formatting-only proposals must still undergo manual review.
                'exact_four_field_name_match' => self::exactNames($resident) === self::exactNames($input),
                'normalized_four_field_name_match' => $candidateNames === $names,
            ];
            if ($candidateNames === $names) {
                $exactMatches[] = $candidate;
            } elseif (array_slice($candidateNames, 0, 2) === array_slice($names, 0, 2)) {
                $conflictingNames[] = $candidate;
            }
        }

        if ($exactMatches === []) {
            if ($conflictingNames !== []) {
                return self::result(self::CONFLICTING_IDENTITY, $conflictingNames);
            }
            return self::result(self::NO_MATCH, []);
        }

        if (count($exactMatches) > 1) {
            return self::result(
                self::AMBIGUOUS_MATCH,
                $exactMatches,
                count($exactMatches)
            );
        }

        $only = $exactMatches[0];
        if ($only['user_id'] !== null) {
            return self::result(self::ALREADY_LINKED, $exactMatches, 1, 0);
        }

        return self::result(
            self::POSSIBLE_MATCH,
            $exactMatches,
            1,
            1
        );
    }

    /** NULL/empty equivalence applies exclusively to the two optional names. */
    public static function exactNames(array $row): ?array
    {
        $names=[];
        foreach (['last_name','first_name','middle_name','suffix'] as $field) {
            $value=$row[$field]??null;
            $optional=in_array($field,['middle_name','suffix'],true);
            if ($optional && $value===null) $value='';
            if (!is_string($value) || preg_match('//u',$value)!==1
                || (!$optional && trim($value)==='')) return null;
            $names[]=$value;
        }
        return $names;
    }

    /** Comparison-only keys. No accent, punctuation, homoglyph or fuzzy folding. */
    public static function comparisonNames(array $row): ?array
    {
        $names = self::exactNames($row);
        if ($names === null) return null;
        foreach ($names as &$value) {
            $value = mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? ''), 'UTF-8');
        }
        unset($value);
        if ($names[0] === '' || $names[1] === '') return null;
        return $names;
    }

    /** Legacy display/enrichment normalization; never use for matching. */
    public static function normalizeName(mixed $value): string
    {
        return self::normalize($value);
    }

    public static function normalizeLocation(mixed $value): string
    {
        return self::normalize($value);
    }

    public static function normalizePurok(mixed $value): string
    {
        $purok = self::normalizeLocation($value);
        $purok = preg_replace('/^purok(?:\s+|$)/u', '', $purok) ?? $purok;

        return trim($purok);
    }

    public static function normalizeSuffix(mixed $value): string
    {
        $suffix = self::normalize(str_replace('.', '', self::normalize($value)));

        return $suffix === 'none' ? '' : $suffix;
    }

    /** @param array<string, mixed> $resident */
    public static function isEligibleOfficialRecord(array $resident): bool
    {
        return strtolower(trim((string) ($resident['masterlist_status'] ?? ''))) === 'active'
            && in_array(
                strtolower(trim((string) ($resident['record_source'] ?? ''))),
                self::OFFICIAL_RECORD_SOURCES,
                true
            );
    }

    public static function normalizeDate(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return '';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    private static function normalize(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        return mb_strtolower($value, 'UTF-8');
    }

    /** @param list<array<string,mixed>> $candidates */
    private static function result(
        string $classification,
        array $candidates,
        int $strongCount = 0,
        ?int $unlinkedCount = null
    ): array {
        return [
            'classification' => $classification,
            'candidate_count' => count($candidates),
            'unlinked_candidate_count' => $unlinkedCount ?? count(array_filter(
                $candidates,
                static fn (array $candidate): bool => $candidate['user_id'] === null
            )),
            'strong_candidate_count' => $strongCount,
            'candidates' => $candidates,
        ];
    }
}
