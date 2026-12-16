<?php
/**
 * OROCONNECT — OCR service (Tesseract integration + lightweight ID parsing).
 *
 * Accuracy model (stabilization pass):
 * - Same Tesseract engine; invoked with an explicit, safe configuration
 *   (--oem 1 --psm 6 -l eng) suited to uniform ID text blocks.
 * - Parsing is ID-TYPE AWARE (parseNationalId / parsePostalId /
 *   parseDriversLicense). The controller validates id_type and must pass it
 *   to parseText(); parseText() without a type stays backward compatible.
 * - Golden rule: when a field cannot be determined confidently, return ''
 *   and let the resident type it manually. NEVER guess.
 */

declare(strict_types=1);
require_once __DIR__.'/TesseractProcess.php';

final class OCRService
{
    /**
     * Document headings / boilerplate that must NEVER be returned as a name.
     * Compared case-insensitively as substrings.
     */
    private const DOCUMENT_HEADERS = [
        'republika ng pilipinas',
        'republic of the philippines',
        'pambansang pagkakakilanlan',
        'philippine identification',
        'philippine national',
        'national identification',
        'postal identity',
        'philippine postal',
        'postal id',
        'driver',
        'license',
        'licence',
        'land transportation',
        'department of transportation',
        'identification card',
        'identity card',
        'government issued',
        'valid id',
    ];

    /** Lines mentioning these start another field — never treat as a value. */
    private const FIELD_LABEL_HINTS = [        'name', 'apelyido', 'pangalan', 'surname', 'given', 'middle',
        'address', 'residence', 'tirahan',
        'birth', 'dob', 'd.o.b', 'kapanganakan', 'born',
        'id no', 'id number', 'id #', 'license no', 'license number', 'psn', 'pcn', 'dl no',
        'sex', 'kasarian', 'nationality', 'blood', 'height', 'weight',
        'expir', 'valid thru', 'valid until', 'validity', 'issued', 'issue date', 'date issued',
        'signature', 'lagda', 'card no', 'serial',
    ];

    private const ADDRESS_KEYWORDS = 'street|st\.|road|rd\.|ave\.?|avenue|brgy\.?|barangay|zone|city|municipality|mun\.?|province|prov\.?|purok|sition?|subdivision|subd\.?|village|compound|blk\.?|lot|phase|district';

    /** Words that may appear on composite label lines such as "Apelyido / Last Name". */
    private const LABEL_LINE_WORDS = [
        'apelyido', 'surname', 'last', 'first', 'given', 'middle', 'name', 'names',
        'pangalan', 'mga', 'gitnang', 'full', 'cardholder', 'holder', 'licensee',
        'driver', "driver's", 'family', 'maiden', 'address', 'residence', 'home',
        'tirahan', 'birth', 'date', 'of', 'dob', 'd', 'o', 'b', 'born', 'id', 'no',
        'number', 'license', 'psn', 'pcn', 'dl', 'card', 'postal',
    ];

    /**
     * Resolve Tesseract binary path.
     * Supports:
     * - PATH (tesseract)
     * - Environment variable TESSERACT_PATH
     * - Common Windows install paths
     *
     * @throws RuntimeException
     */
    private static function resolveTesseractBinary(): string
    {
        $env = trim((string) getenv('TESSERACT_PATH'));
        $candidates = $env !== '' ? [$env] : (PHP_OS_FAMILY === 'Windows' ? [
                'C:\\Program Files\\Tesseract-OCR\\tesseract.exe',
                'C:\\Program Files (x86)\\Tesseract-OCR\\tesseract.exe',
                'C:\\Tesseract-OCR\\tesseract.exe',
            ] : ['/usr/bin/tesseract']);
        if ($env === '') {
            foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $directory) {
                if ($directory !== '') $candidates[] = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'tesseract.exe' : 'tesseract');
            }
        }
        foreach ($candidates as $candidate) {
            if (preg_match('/[\x00-\x1f]/', $candidate) || (!str_starts_with($candidate, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#D', $candidate))) continue;
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved) && is_executable($resolved)) return $resolved;
        }
        throw new OCRRuntimeException('binary_unavailable');
    }

    /**
     * Run Tesseract OCR and return raw text.
     *
     * Same engine as before; now with an explicit configuration suited to ID
     * cards: LSTM engine (--oem 1), uniform text blocks (--psm 6), English
     * (--l eng). Falls back to plain invocation if language data is missing.
     *
     * @throws RuntimeException
     */
    public static function runOCR(string $imagePath): string
    {
        if ($imagePath === '' || !is_file($imagePath) || !is_readable($imagePath)) {
            throw new OCRRuntimeException('image_unavailable');
        }
        $bin = self::resolveTesseractBinary();
        $deadline = microtime(true) + 25.0;
        $result = TesseractProcess::run($bin, $imagePath, false, $deadline);
        // Preserve the existing one-time default-language fallback, under the
        // SAME deadline. Never feed process diagnostics to the field parser.
        if ($result['exit_code'] !== 0 && preg_match('/error opening data file|failed loading language|traineddata|could not initialize tesseract/i', $result['stderr'])) {
            $result = TesseractProcess::run($bin, $imagePath, true, $deadline);
        }
        if ($result['exit_code'] !== 0) throw new OCRRuntimeException('process_failed');
        self::validateRuntimeOutput($result['stdout']);
        // Successful execution with no text is an image/retake outcome (422),
        // not proof of infrastructure failure.
        return self::normalizeText($result['stdout']);
    }

    /** Reject process diagnostics before they can be parsed as ID information. */
    public static function validateRuntimeOutput(string $output): void
    {
        if (preg_match('/(?:^|\R)(?:sh:|\/bin\/sh:|.*tesseract.*(?:not found|not recognized)|error opening data file|failed loading language|could not initialize tesseract)/i', $output)) {
            throw new OCRRuntimeException('process_failed');
        }
    }

    /**
     * Calculate confidence level based on detected fields.
     *
     * High: all 4 fields detected
     * Medium: at least 2 fields detected
     * Low: less than 2 fields detected
     *
     * @param array{full_name:string,address:string,birthdate:string,id_number:string} $data
     * @return 'high'|'medium'|'low'
     */
    public static function calculateConfidence(array $data): string
    {
        $hits = 0;
        foreach (['full_name', 'address', 'birthdate', 'id_number'] as $k) {
            $v = trim((string) ($data[$k] ?? ''));
            if ($v !== '') $hits++;
        }

        if ($hits >= 4) return 'high';
        if ($hits >= 2) return 'medium';
        return 'low';
    }

    /**
     * Parse raw OCR text into structured fields.
     *
     * @param string $idType One of national_id, postal_id, drivers_license.
     *                       Empty keeps the legacy generic behavior.
     * @return array{full_name:string,address:string,birthdate:string,id_number:string}
     */
    public static function parseText(string $rawText, string $idType = ''): array
    {
        $idType = strtolower(trim($idType));
        switch ($idType) {
            case 'national_id':
                return self::parseNationalId($rawText);
            case 'postal_id':
                return self::parsePostalId($rawText);
            case 'drivers_license':
                return self::parseDriversLicense($rawText);
            default:
                return self::parseGeneric($rawText);
        }
    }

    /** Philippine National ID (PhilSys): label-aware name composition. */
    private static function parseNationalId(string $rawText): array
    {
        [$lines, $text] = self::splitLines($rawText);
        $fullName = self::extractNationalName($lines);
        $address = self::extractAddressValue($lines, ['address', 'residence', 'home address', 'tirahan']);
        if ($address === '') $address = self::guessAddressFromLines($lines);
        $birthdate = self::extractBirthdate($lines, $text);
        $idNumber = self::extractIdNumber($lines, $text, 'national_id');
        return [
            'full_name' => $fullName,
            'address' => $address,
            'birthdate' => $birthdate,
            'id_number' => $idNumber,
        ];
    }

    /** Postal ID: single printed name + address block. */
    private static function parsePostalId(string $rawText): array
    {
        [$lines, $text] = self::splitLines($rawText);
        $fullName = self::extractLabeledValue($lines, ['full name', 'name', 'cardholder name', 'holder name']);
        $fullName = self::reorderCommaName($fullName);
        if ($fullName !== '' && !self::looksLikePersonName($fullName)) $fullName = '';
        if ($fullName === '') $fullName = self::guessNameFromLines($lines);
        $address = self::extractAddressValue($lines, ['address', 'residence', 'home address', 'mailing address']);
        if ($address === '') $address = self::guessAddressFromLines($lines);
        $birthdate = self::extractBirthdate($lines, $text);
        $idNumber = self::extractIdNumber($lines, $text, 'postal_id');
        return [
            'full_name' => $fullName,
            'address' => $address,
            'birthdate' => $birthdate,
            'id_number' => $idNumber,
        ];
    }

    /** Driver's license: licensee name + address + license number. */
    private static function parseDriversLicense(string $rawText): array
    {
        [$lines, $text] = self::splitLines($rawText);
        $fullName = self::extractLabeledValue($lines, ['licensee', "driver's name", 'driver name', 'full name', 'name']);
        $fullName = self::reorderCommaName($fullName);
        if ($fullName !== '' && !self::looksLikePersonName($fullName)) $fullName = '';
        if ($fullName === '') {
            // Licenses print "Last Name, First Name Middle Name" component labels.
            $fullName = self::extractNationalName($lines);
        }
        if ($fullName === '') $fullName = self::guessNameFromLines($lines);
        $address = self::extractAddressValue($lines, ['address', 'residence', 'home address']);
        if ($address === '') $address = self::guessAddressFromLines($lines);
        $birthdate = self::extractBirthdate($lines, $text);
        $idNumber = self::extractIdNumber($lines, $text, 'drivers_license');
        return [
            'full_name' => $fullName,
            'address' => $address,
            'birthdate' => $birthdate,
            'id_number' => $idNumber,
        ];
    }

    /** Legacy generic path (unknown id_type): labeled values + safe guesses. */
    private static function parseGeneric(string $rawText): array
    {
        [$lines, $text] = self::splitLines($rawText);
        $fullName = self::extractLabeledValue($lines, ['full name', 'name', 'given name', 'surname']);
        $fullName = self::reorderCommaName($fullName);
        if ($fullName !== '' && !self::looksLikePersonName($fullName)) $fullName = '';
        if ($fullName === '') $fullName = self::guessNameFromLines($lines);
        $address = self::extractAddressValue($lines, ['address', 'residence', 'home address']);
        if ($address === '') $address = self::guessAddressFromLines($lines);
        return [
            'full_name' => $fullName,
            'address' => $address,
            'birthdate' => self::extractBirthdate($lines, $text),
            'id_number' => self::extractIdNumber($lines, $text, ''),
        ];
    }

    /**
     * @return array{0:list<string>,1:string}
     */
    private static function splitLines(string $rawText): array
    {
        $text = self::normalizeText($rawText);
        $lines = preg_split('/\R+/', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static fn ($l) => $l !== ''));
        return [$lines, $text];
    }

    private static function normalizeText(string $text): string
    {
        $text = str_replace(["\xEF\xBB\xBF", "\r"], ['', ''], $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        return trim($text);
    }

    /**
     * National-ID name: compose "Given [+ Middle] + Last" from the
     * Apelyido / Pangalan / Gitnang Apelyido component labels. Handles both
     * "LABEL: value" lines and bare labels with the value on the next line.
     * Never returns document headings.
     *
     * @param list<string> $lines
     */
    private static function extractNationalName(array $lines): string
    {
        $last = self::extractLabeledValue($lines, ['apelyido', 'last name', 'surname', 'family name']);
        $given = self::extractLabeledValue($lines, ['mga pangalan', 'given names', 'given name', 'first name', 'pangalan']);
        $middle = self::extractLabeledValue($lines, ['gitnang apelyido', 'middle name']);

        // Inline "LAST, FIRST MIDDLE" under a single component label already
        // embeds the whole name: use it alone to avoid duplicating parts.
        if (strpos($last, ',') !== false) {
            $whole = self::reorderCommaName($last);
            if ($whole !== '' && self::looksLikePersonName($whole)) return $whole;
            $last = trim(str_replace(',', ' ', $last));
        }
        if (strpos($given, ',') !== false) {
            // "FIRST, MIDDLE" typo shape: keep reading order, drop the comma.
            $given = trim(str_replace(',', ' ', $given));
        }

        $parts = [];
        foreach (['given' => $given, 'middle' => $middle, 'last' => $last] as $part) {
            $part = trim((string) $part);
            if ($part === '' || !self::looksLikeNamePart($part)) continue;
            $parts[] = $part;
        }
        if (count($parts) > 0) {
            return implode(' ', $parts);
        }

        // Single full-name label as a last resort before generic guessing.
        $single = self::reorderCommaName(
            self::extractLabeledValue($lines, ['full name', 'name', 'cardholder name'])
        );
        if ($single !== '' && self::looksLikePersonName($single)) return $single;

        return self::guessNameFromLines($lines);
    }

    /**
     * "LAST, FIRST MIDDLE" → "FIRST MIDDLE LAST". Values without a comma are
     * returned trimmed and unchanged.
     */
    private static function reorderCommaName(string $value): string
    {
        $value = trim($value);
        if ($value === '' || strpos($value, ',') === false) return $value;
        [$before, $after] = array_map('trim', explode(',', $value, 2) + [null, '']);
        if ($before === '' || $after === '') return $value;
        return trim(preg_replace('/\s+/', ' ', $after . ' ' . $before) ?? ($after . ' ' . $before));
    }

    /** A single name component: letters/spaces only, not a heading. */
    private static function looksLikeNamePart(string $part): bool
    {
        if (!preg_match("/^[A-Za-zÑñ'’\\.\\- ]+$/u", $part)) return false;
        if (self::isHeaderText($part)) return false;
        $words = preg_split('/\s+/', trim($part)) ?: [];
        // Every token must carry real letters ("--" or "." alone is OCR noise).
        $words = array_values(array_filter($words, static fn ($w) => (bool) preg_match('/[A-Za-zÑñ]/u', $w)));
        if (count($words) < 1 || count($words) > 5) return false;
        foreach ($words as $w) {
            if (strlen(trim($w, ".'’")) < 2) return false;
        }
        return true;
    }

    /** Full name: 2-6 name-like words, not a heading/label/address/date. */
    private static function looksLikePersonName(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || self::isHeaderText($value)) return false;
        if (self::isLabelLine($value) || self::isCompositeLabelLine($value)) return false;
        if (strpos($value, ':') !== false) return false;
        if (preg_match('/\d/', $value)) return false;
        if (preg_match('/\b(' . self::ADDRESS_KEYWORDS . ')\b/i', $value)) return false;
        if (self::containsDate($value)) return false;
        if (!preg_match("/^[A-Za-zÑñ'’\\.\\-, ]+$/u", $value)) return false;
        $words = preg_split('/\s+/', $value) ?: [];
        $words = array_values(array_filter($words, static fn ($w) => (bool) preg_match('/[A-Za-zÑñ]/u', trim($w, ".,'’"))));
        if (count($words) < 2 || count($words) > 6) return false;
        if (!self::looksLikeNamePart(str_replace(',', ' ', $value))) return false;
        return true;
    }

    private static function isHeaderText(string $line): bool
    {
        $lower = strtolower($line);
        foreach (self::DOCUMENT_HEADERS as $header) {
            if (strpos($lower, $header) !== false) return true;
        }
        return false;
    }

    private static function isLabelLine(string $line): bool
    {
        $lower = strtolower($line);
        foreach (self::FIELD_LABEL_HINTS as $hint) {
            if (preg_match('/\b' . preg_quote($hint, '/') . '\b/i', $lower)) return true;
        }
        return false;
    }

    /**
     * Composite label lines such as "Apelyido / Last Name": the whole line is
     * made of label words and separators, so the real value sits on the next
     * line. Without this, the guesser strips "/" and mistakes the joined
     * labels for a person's name.
     */
    private static function isCompositeLabelLine(string $line): bool
    {
        $lower = strtolower($line);
        if (!preg_match('/\b(apelyido|surname|last name|family name|pangalan|given names?|first name|middle name|full name|cardholder|holder|licensee|driver.?s name|address|residence|tirahan|birth|dob|id no|id number|license no)\b/i', $lower)) {
            return false;
        }
        $spaced = preg_replace('/[\/|:,\-–—().]+/', ' ', $lower) ?? $lower;
        $words = preg_split('/\s+/', $spaced) ?: [];
        $words = array_values(array_filter($words, static fn ($w) => $w !== ''));
        if ($words === []) return true;
        foreach ($words as $w) {
            if (!in_array($w, self::LABEL_LINE_WORDS, true)) return false;
        }
        return true;
    }

    /** Next-line value helper: blank when the next line starts another field. */
    private static function nextLineValue(array $lines, int $i): string
    {
        $next = trim($lines[$i + 1] ?? '');
        if ($next === '' || self::isLabelLine($next) || self::isCompositeLabelLine($next) || self::isHeaderText($next)) {
            return '';
        }
        return self::cleanValue($next);
    }

    /**
     * Extract "Label: value" (or "Label - value") from the ORIGINAL line so
     * the returned value keeps its real capitalization. A bare label line
     * takes its value from the next line when that line is not another label.
     *
     * @param list<string> $lines
     * @param list<string> $labels
     */
    private static function extractLabeledValue(array $lines, array $labels): string
    {
        // Longer labels first so "given names" wins over "names".
        $sorted = $labels;
        usort($sorted, static fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($lines as $i => $line) {
            foreach ($sorted as $label) {
                $q = preg_quote($label, '/');
                if (preg_match('/\b' . $q . '\b\s*[:\-–—]\s*(.+)$/iu', $line, $m)) {
                    $value = trim((string) $m[1]);
                    if ($value !== '' && !self::isLabelLine($value)) {
                        return self::cleanValue($value);
                    }
                    $next = trim($lines[$i + 1] ?? '');
                    if ($next !== '' && !self::isLabelLine($next)) {
                        return self::cleanValue($next);
                    }
                    return '';
                }
                // Label at line start without a colon, e.g. "Address 123 ...".
                if (preg_match('/^\s*' . $q . '\b\s+(.+)$/iu', $line, $m)) {
                    $value = trim((string) $m[1]);
                    if ($value !== '' && !self::isLabelLine($value)) {
                        return self::cleanValue($value);
                    }
                }
                // Bare or composite label on its own line ("Last Name" or
                // "Apelyido / Last Name"): the value sits directly below.
                if (preg_match('/^\s*' . $q . '\s*$/iu', $line)
                    || (preg_match('/\b' . $q . '\b/iu', $line) && self::isCompositeLabelLine($line))) {
                    return self::nextLineValue($lines, $i);
                }
            }
        }
        return '';
    }

    private static function cleanValue(string $value): string
    {
        $value = preg_replace('/^[\s:,\-]+/', '', $value) ?? $value;
        $value = preg_replace('/[\s,;]+$/', '', $value) ?? $value;
        $value = preg_replace('/\s{2,}/', ' ', $value) ?? $value;
        return trim($value);
    }

    /**
     * Address: labeled value PLUS following continuation lines, so multi-line
     * addresses keep house number, street, barangay, zone, city and province.
     * Stops at the next field label, a date line, or length limits.
     *
     * @param list<string> $lines
     * @param list<string> $labels
     */
    private static function extractAddressValue(array $lines, array $labels): string
    {
        $sorted = $labels;
        usort($sorted, static fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($lines as $i => $line) {
            $matched = false;
            $value = '';
            $valueIndex = $i;
            foreach ($sorted as $label) {
                $q = preg_quote($label, '/');
                if (preg_match('/\b' . $q . '\b\s*[:\-–—]\s*(.+)$/iu', $line, $m)) {
                    $value = trim((string) $m[1]);
                    $matched = true;
                    break;
                }
                if (preg_match('/^\s*' . $q . '\b\s+(.+)$/iu', $line, $m)) {
                    $value = trim((string) $m[1]);
                    $matched = true;
                    break;
                }
                if (preg_match('/^\s*' . $q . '\s*$/iu', $line)
                    || (preg_match('/\b' . $q . '\b/iu', $line) && self::isCompositeLabelLine($line))) {
                    $value = '';
                    $matched = true;
                    break;
                }
            }
            if (!$matched) continue;

            $parts = [];
            if ($value !== '' && !self::isLabelLine($value)) {
                $parts[] = self::cleanValue($value);
            } else {
                $next = self::nextLineValue($lines, $i);
                if ($next === '') return '';
                $parts[] = $next;
                $valueIndex = $i + 1;
            }

            // Continuation lines: accept address-keyword, house-number, or
            // place-name ("Sampaloc, Manila") remainders.
            for ($j = $valueIndex + 1; $j < count($lines) && count($parts) < 3; $j++) {
                $cand = trim($lines[$j]);
                if ($cand === '' || self::isLabelLine($cand) || self::isCompositeLabelLine($cand)) break;
                if (self::containsDate($cand)) break;
                if (preg_match('/\d{4}[\- ]\d{4}/', $cand)) break; // ID-number-like
                $combined = implode(', ', $parts);
                if (strlen($combined) + strlen($cand) > 220) break;
                if (!self::looksLikeAddressContinuation($cand)) break;
                $parts[] = self::cleanValue($cand);
            }

            $combined = implode(', ', array_filter($parts));
            $combined = preg_replace('/,\s*,+/', ',', $combined) ?? $combined;
            return trim($combined);
        }
        return '';
    }

    /**
     * @param list<string> $lines
     */
    private static function guessAddressFromLines(array $lines): string
    {
        foreach ($lines as $i => $line) {
            if (!preg_match('/\b(' . self::ADDRESS_KEYWORDS . ')\b/i', $line)) continue;
            if (self::isLabelLine($line) && !preg_match('/[:\-–—]/', $line)) continue;
            if (self::containsDate($line) && !preg_match('/\b(' . self::ADDRESS_KEYWORDS . ')\b/i', $line)) continue;
            $parts = [self::cleanValue(preg_replace('/^[A-Za-z ]*[:\-–—]\s*/', '', $line) ?? $line)];
            for ($j = $i + 1; $j < count($lines) && count($parts) < 3; $j++) {
                $cand = trim($lines[$j]);
                if ($cand === '' || self::isLabelLine($cand) || self::isCompositeLabelLine($cand)) break;
                if (self::containsDate($cand)) break;
                if (preg_match('/\d{4}[\- ]\d{4}/', $cand)) break;
                if (strlen(implode(', ', $parts)) + strlen($cand) > 220) break;
                if (!self::looksLikeAddressContinuation($cand)) break;
                $parts[] = self::cleanValue($cand);
            }
            $combined = trim(implode(', ', array_filter($parts)));
            if ($combined !== '') return $combined;
        }
        return '';
    }

    /**
     * An address continuation is an address-keyword line, a house-number
     * lead ("833 Sisa St..."), or a short place-name remainder
     * ("Sampaloc, Manila").
     */
    private static function looksLikeAddressContinuation(string $cand): bool
    {
        if (preg_match('/\b(' . self::ADDRESS_KEYWORDS . ')\b/i', $cand)) return true;
        if (preg_match('/^\d+\s+[A-Za-z]/', $cand)) return true;
        if (strpos($cand, ',') !== false
            && strlen($cand) <= 80
            && preg_match("/^[A-Za-zÑñ0-9 .,'’\-()]+$/u", $cand)) {
            return true;
        }
        return false;
    }

    /**
     * Birthdate from a birth-labeled line first; otherwise the first date on
     * a line that is NOT an issue/expiry/validity line. Uncertain → ''.
     *
     * @param list<string> $lines
     */
    private static function extractBirthdate(array $lines, string $text): string
    {
        foreach ($lines as $i => $line) {
            if (!preg_match('/\b(birth\s*date|birthdate|date\s+of\s+birth|dob|d\.o\.b|born(\s+on)?|kapanganakan|araw\s+ng\s+kapanganakan)\b/i', $line)) {
                continue;
            }
            if (preg_match(self::datePattern(), $line, $m)) {
                $date = self::normalizeDateString((string) $m[0]);
                if ($date !== '') return $date;
            }
            $next = trim($lines[$i + 1] ?? '');
            if ($next !== '' && !self::isLabelLine($next) && preg_match(self::datePattern(), $next, $m)) {
                $date = self::normalizeDateString((string) $m[0]);
                if ($date !== '') return $date;
            }
        }

        // Any date, except on lines that clearly belong to another date
        // (issue/expiry/validity labels, or the bare date line right below one).
        foreach ($lines as $idx => $line) {
            $prev = trim($lines[$idx - 1] ?? '');
            if (self::isOtherDateLine($line)
                || ($prev !== '' && self::isOtherDateLine($prev) && !self::isBirthLabelLine($prev))) {
                continue;
            }
            if (preg_match(self::datePattern(), $line, $m)) {
                $date = self::normalizeDateString((string) $m[0]);
                if ($date !== '') return $date;
            }
        }
        return '';
    }

    private static function isBirthLabelLine(string $line): bool
    {
        return (bool) preg_match('/\b(birth\s*date|birthdate|date\s+of\s+birth|dob|d\.o\.b|born(\s+on)?|kapanganakan|araw\s+ng\s+kapanganakan)\b/i', $line);
    }

    private static function isOtherDateLine(string $line): bool
    {
        return (bool) preg_match('/\b(expir|expiry|expiration|valid\s+(thru|until|till)|validity|issued?(\s+on|\s+date)?|date\s+issued|issue\s+date|registered|registration)\b/i', $line);
    }

    private static function datePattern(): string
    {
        $month = '(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';
        return '/\b(?:'
            . '(?:19|20)\d{2}[\/\\-.](?:0?[1-9]|1[0-2])[\/\-.](?:0?[1-9]|[12]\d|3[01])'
            . '|(?:0?[1-9]|1[0-2])[\/\-.](?:0?[1-9]|[12]\d|3[01])[\/\-.](?:19|20)\d{2}'
            . '|(?:0?[1-9]|[12]\d|3[01])[\/\-.](?:0?[1-9]|1[0-2])[\/\-.](?:19|20)\d{2}'
            . '|' . $month . '\.?\s+\d{1,2}(?:,)?\s+(?:19|20)\d{2}'
            . '|\d{1,2}\s+' . $month . '\.?,?\s+(?:19|20)\d{2}'
            . ')\b/i';
    }

    private static function containsDate(string $line): bool
    {
        return (bool) preg_match(self::datePattern(), $line);
    }

    private static function normalizeDateString(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') return '';

        // Explicit day-first numeric dates ("28/02/1985") that strtotime()
        // would misread as month-first or reject outright.
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.]\s*(\d{4})/', $raw, $m)) {
            $a = (int) $m[1];
            $b = (int) $m[2];
            $y = (int) $m[3];
            if ($a > 12 && $b >= 1 && $b <= 12 && checkdate($b, $a, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $b, $a);
            }
            // $a <= 12: Philippine convention is month-first, matching strtotime().
        }

        $ts = strtotime($raw);
        if ($ts === false) {
            return '';
        }
        $normalized = date('Y-m-d', $ts);
        // Sanity: registration is for living residents; reject absurd years.
        $year = (int) date('Y', $ts);
        $current = (int) date('Y');
        if ($year < 1900 || $year > $current) return '';
        return $normalized;
    }

    /**
     * ID number, with per-type patterns. Dates are stripped from the search
     * text first so a birthdate can never be returned as the ID number.
     *
     * @param list<string> $lines
     */
    private static function extractIdNumber(array $lines, string $text, string $idType): string
    {
        $labelSets = [
            'national_id' => ['psn', 'pcn', 'id number', 'id no', 'card no'],
            'postal_id' => ['postal id no', 'postal no', 'id number', 'id no', 'card no'],
            'drivers_license' => ['license no', "driver's license no", 'drivers license no', 'license number', 'dl no', 'id number', 'id no'],
            '' => ['id no', 'id number', 'id #', 'license no', 'license number'],
        ];
        $labels = $labelSets[$idType] ?? $labelSets[''];
        $labeled = self::extractLabeledValue($lines, $labels);
        if ($labeled !== '') {
            // A labeled value that is actually a date is a parser miss, not an ID.
            if (!self::containsDate($labeled)) {
                $candidate = self::sanitizeIdNumber($labeled);
                if ($candidate !== '' && self::looksLikeIdNumber($candidate, $idType)) return $candidate;
            }
        }

        // Type-specific patterns anywhere in the text.
        $typePatterns = [
            'national_id' => [
                '/\b\d{4}[\- ]\d{4}[\- ]\d{4}[\- ]\d{4}\b/', // PSN XXXX-XXXX-XXXX-XXXX
                '/\b\d{12,16}\b/',                            // unspaced PSN/PCN digits
            ],
            'drivers_license' => [
                '/\b[A-Z]\d{2}[\- ]\d{2}[\- ]\d{6}\b/i',      // N04-18-123456
                '/\b[A-Z]\d{2}[\- ]\d{6,8}\b/i',
            ],
            'postal_id' => [
                '/\b[A-Z]{1,3}\d{5,10}\b/',
                '/\b\d{6,12}\b/',
            ],
            '' => [],
        ];
        foreach ($typePatterns[$idType] ?? [] as $re) {
            if (preg_match($re, $text, $m)) {
                $candidate = self::sanitizeIdNumber((string) $m[0]);
                if ($candidate !== '' && self::looksLikeIdNumber($candidate, $idType)) return $candidate;
            }
        }

        // Generic fallback: longest digit-bearing token, dates removed first.
        $search = preg_replace(self::datePattern(), ' ', $text) ?? $text;
        $candidates = [];
        if (preg_match_all('/\b([A-Z]{0,3}\d[\d\- ]{4,}\d)\b/i', $search, $m)) {
            foreach ($m[1] as $c) {
                $s = self::sanitizeIdNumber((string) $c);
                if ($s !== '' && self::looksLikeIdNumber($s, $idType)) $candidates[] = $s;
            }
        }
        usort($candidates, static function ($a, $b) {
            $da = preg_match_all('/\d/', $a);
            $db = preg_match_all('/\d/', $b);
            if ($db !== $da) return $db <=> $da;
            return strlen($b) <=> strlen($a);
        });
        return $candidates[0] ?? '';
    }

    private static function looksLikeIdNumber(string $candidate, string $idType): bool
    {
        if (self::containsDate($candidate)) return false;
        $digits = preg_match_all('/\d/', $candidate);
        if ($idType === 'drivers_license') {
            if ($digits < 6) return false;
        } elseif ($digits < 5) {
            return false;
        }
        if (strlen($candidate) < 6 || strlen($candidate) > 24) return false;
        // A lone 4-digit year or short postal code is not an ID number.
        if (preg_match('/^\d{4}$/', $candidate)) return false;
        return true;
    }

    private static function sanitizeIdNumber(string $raw): string
    {
        $raw = trim($raw);
        $raw = preg_replace('/[^A-Za-z0-9\- ]+/', '', $raw) ?? $raw;
        $raw = preg_replace('/\s+/', ' ', $raw) ?? $raw;
        $raw = trim($raw);
        if (strlen($raw) < 6) return '';
        return $raw;
    }

    /**
     * @param list<string> $lines
     */
    private static function guessNameFromLines(array $lines): string
    {
        // Prefer lines that look like a name (mostly letters/spaces, 2-6 words).
        foreach ($lines as $line) {
            $clean = preg_replace("/[^A-Za-zÑñ'’ .,\-]/u", '', $line) ?? $line;
            $clean = trim(preg_replace('/\s{2,}/', ' ', $clean) ?? $clean);
            if ($clean === '' || !self::looksLikePersonName($clean)) continue;
            return $clean;
        }
        return '';
    }
}
