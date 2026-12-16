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
                  birthdate, house_no, address, purok, record_source, masterlist_status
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
                    birthdate, house_no, address, purok, record_source, masterlist_status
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
            $submittedBirthdate = self::normalizeDate($input['birthdate'] ?? null);
            $candidateBirthdate = self::normalizeDate($resident['birthdate'] ?? null);
            $birthdateMatch = $submittedBirthdate !== '' && $candidateBirthdate !== '' && hash_equals($submittedBirthdate, $candidateBirthdate);

            $submittedAddress = self::normalizeAddress($input['address'] ?? null, $input['house_no'] ?? null, $input['purok'] ?? null);
            $candidateAddress = self::normalizeAddress($resident['address'] ?? null, $resident['house_no'] ?? null, $resident['purok'] ?? null);
            $addressMatch = $submittedAddress !== '' && $candidateAddress !== '' && hash_equals($submittedAddress, $candidateAddress);

            $candidate = [
                'id' => (int) ($resident['id'] ?? 0),
                'user_id' => $resident['user_id'] ?? null,
                'record_source' => (string) ($resident['record_source'] ?? ''),
                'masterlist_status' => (string) ($resident['masterlist_status'] ?? ''),
                'birthdate' => $resident['birthdate'] ?? null,
                'address' => $resident['address'] ?? null,
                'house_no' => $resident['house_no'] ?? null,
                'purok' => $resident['purok'] ?? null,
                'exact_four_field_name_match' => self::exactNames($resident) === self::exactNames($input),
                'normalized_four_field_name_match' => self::sameComparisonIdentity($input, $resident),
                'birthdate_match' => $birthdateMatch,
                'address_match' => $addressMatch,
                'corroboration_count' => (int) $birthdateMatch + (int) $addressMatch,
            ];
            if (self::sameComparisonIdentity($input, $resident)) {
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

        $normalized = [];
        foreach ($names as $index => $value) {
            $field = ['last_name', 'first_name', 'middle_name', 'suffix'][$index];
            $normalized[] = self::normalizeComparisonName($value, $field);
        }
        if ($normalized[0] === '' || $normalized[1] === '') return null;
        return $normalized;
    }

    /**
     * Same person for duplicate/possible-match purposes. comparisonNames() reduces
     * middle names to an initial so keys (and namesake locks) stay coarse; here an
     * initial may stand for a full middle name ("M." ~ "María"), but two different
     * full middle names ("Santos" vs "Sison") are not the same identity.
     * Owner decision 2026-12-16. Automatic approval still uses strictIdentityNames().
     */
    public static function sameComparisonIdentity(array $a, array $b): bool
    {
        $left = self::comparisonNames($a);
        if ($left === null || $left !== self::comparisonNames($b)) return false;
        $first = self::fullMiddleName($a['middle_name'] ?? null);
        $second = self::fullMiddleName($b['middle_name'] ?? null);
        if ($first === $second) return true;
        $initial = static fn(string $v): bool => preg_match('/^\p{L}$/u', $v) === 1;
        if ($initial($first) || $initial($second)) return true;
        // Without ext-intl, composed and decomposed forms of non-ASCII names cannot
        // be compared reliably; keep the coarse key (flag for review) rather than
        // report a false conflict. ASCII-only names need no Unicode normalization.
        return !class_exists('Normalizer') && preg_match('/[^\x00-\x7F]/', $first . $second) === 1;
    }

    /** Middle name normalized like comparisonNames() but without initial reduction. */
    private static function fullMiddleName(mixed $value): string
    {
        if (!is_string($value)) return '';
        if (class_exists('Normalizer')) {
            $unicode = \Normalizer::normalize($value, \Normalizer::FORM_C);
            if (is_string($unicode)) $value = $unicode;
        }
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[\p{P}\p{S}]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    /**
     * Conservative comparison-only normalization. This is deliberately not
     * fuzzy matching: it does not add, remove or substitute letters.
     */
    private static function normalizeComparisonName(string $value, string $field): string
    {
        if (class_exists('Normalizer')) {
            $unicode = \Normalizer::normalize($value, \Normalizer::FORM_C);
            if (is_string($unicode)) $value = $unicode;
        }
        $value = mb_strtolower(trim($value), 'UTF-8');
        if ($field === 'suffix') {
            if (in_array($value, ['none', '.'], true)) return $value;
        }
        $value = preg_replace('/[\p{P}\p{S}]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? $value;
        $value = trim($value);

        if ($field === 'middle_name') {
            if ($value === '') return '';
            if (preg_match('/^[\p{L}]\.?$/u', $value) === 1) {
                return mb_substr(preg_replace('/\./u', '', $value) ?? $value, 0, 1, 'UTF-8');
            }
            $parts = preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $first = $parts[0] ?? '';
            if (preg_match('/^[\p{L}]/u', $first) === 1) {
                return mb_substr($first, 0, 1, 'UTF-8');
            }
            return implode(' ', $parts);
        }

        if ($field === 'suffix') {
            $compact = preg_replace('/\s+/u', '', $value) ?? $value;
            return match ($compact) {
                'jr', 'junior' => 'jr',
                'sr', 'senior' => 'sr',
                'ii', '2nd', 'second' => 'ii',
                'iii', '3rd', 'third' => 'iii',
                'iv', '4th', 'fourth' => 'iv',
                '' => '',
                default => $compact,
            };
        }

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    /**
     * Strict comparison keys for AUTOMATIC approval only. Ignores letter case
     * (Unicode case folding), Unicode compatibility forms, punctuation spacing
     * and repeated/leading/trailing whitespace. It never folds accents (Ñ≠N),
     * never reduces a middle name to an initial and never adds, removes or
     * substitutes letters. Stored values are not changed. NULL means uncertain:
     * the caller must route the registration to manual review.
     *
     * @return array{last_name:string,first_name:string,middle_name:string,suffix:string}|null
     */
    public static function strictIdentityNames(array $row): ?array
    {
        $names = self::exactNames($row);
        if ($names === null) return null;
        $result = [];
        foreach (['last_name', 'first_name', 'middle_name', 'suffix'] as $index => $field) {
            $value = self::strictName($names[$index]);
            if ($value === null) return null;
            if ($field === 'suffix') {
                $compact = str_replace(' ', '', $value);
                $value = match ($compact) {
                    'jr', 'junior' => 'jr',
                    'sr', 'senior' => 'sr',
                    'ii', '2nd' => 'ii',
                    'iii', '3rd' => 'iii',
                    'iv', '4th' => 'iv',
                    'none', 'na', 'n/a' => '',
                    default => $compact,
                };
            }
            $result[$field] = $value;
        }
        return $result['last_name'] === '' || $result['first_name'] === '' ? null : $result;
    }

    private static function strictName(string $value): ?string
    {
        if (preg_match('//u', $value) !== 1) return null;
        if (class_exists('Normalizer')) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_KC);
            if (!is_string($normalized)) return null;
            $value = $normalized;
        } elseif (preg_match('/[^\x00-\x7F]/', $value) === 1) {
            // Without Unicode normalization composed and decomposed forms of
            // the same letter cannot be compared safely.
            return null;
        }
        $value = mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
        // Periods and hyphens are formatting (Ma. / Sto. / Dela-Cruz);
        // they become separators, never deletions that join two words.
        $value = preg_replace('/[.\-‐-―,]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? $value;
        return trim($value);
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

    public static function normalizeAddress(mixed $address, mixed $houseNo = null, mixed $purok = null): string
    {
        $parts = [];
        foreach ([[$houseNo, 'house_no'], [$address, 'address'], [$purok, 'purok']] as [$value, $field]) {
            $normalized = self::normalizeLocation($value);
            if ($normalized !== '') $parts[] = $normalized;
        }
        return implode(' ', $parts);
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
