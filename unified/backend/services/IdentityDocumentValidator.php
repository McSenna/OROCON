<?php
declare(strict_types=1);

require_once __DIR__ . '/OCRService.php';
require_once __DIR__ . '/IdentityUploadException.php';

final class IdentityDocumentException extends RuntimeException
{
    public readonly int $httpStatus;
    public function __construct(public readonly string $outcome, string $message, public readonly ?string $recognizedType = null)
    {
        $this->httpStatus = 422;
        parent::__construct($message);
    }
}

/** Conservative OCR-content screening, NEVER authenticity or ownership verification. */
final class IdentityDocumentValidator
{
    public const TYPES = ['national_id', 'postal_id', 'drivers_license'];
    private const LABELS = [
        'last' => 'apelyido(?:\s*/\s*last name)?|last name|surname',
        'given' => 'mga pangalan(?:\s*/\s*given names)?|given names?|first name',
        'middle' => 'gitnang apelyido(?:\s*/\s*middle name)?|middle name',
        'name' => 'full name|cardholder name|holder name|licensee|name',
        'birth' => 'petsa ng kapanganakan(?:\s*/\s*date of birth)?|date of birth|birth\s*date|dob',
        'address' => 'tirahan(?:\s*/\s*address)?|home address|mailing address|address',
        'postal_number' => 'postal reference number|prn|postal id no\.?|postal id number',
        'license_number' => "driver'?s license no\\.?|license number|license no\\.?|dl no\\.?",
    ];

    /** No client-extracted values or selected-type hints participate in classification. */
    public static function requireMatch(string $raw, string $selected): array
    {
        if (!in_array($selected, self::TYPES, true)) {
            throw new IdentityDocumentException('invalid_id_type', 'Select National ID, Postal ID or Driver\'s License.');
        }
        if (trim($raw) === '') {
            throw new IdentityDocumentException('document_unreadable', 'Unable to read the ID. Retake a clear photo with all ID text visible.');
        }
        if (strlen($raw) > 100000 || preg_match('//u', $raw) !== 1) {
            throw new IdentityDocumentException('document_ambiguous', 'The document could not be recognized reliably. Retake it or ask barangay staff for assistance.');
        }
        $text = preg_replace('/\s+/u', ' ', strtoupper(str_replace(['’', '‘'], "'", $raw))) ?? '';
        $titles = [
            'national_id' => (bool) preg_match('/\b(?:PAMBANSANG PAGKAKAKILANLAN|PHILIPPINE IDENTIFICATION CARD)\b/', $text),
            'postal_id' => (bool) preg_match('/\bPOSTAL (?:ID(?:ENTITY|ENTIFICATION)?(?: CARD)?)\b/', $text),
            'drivers_license' => (bool) preg_match("/\\bDRIVER'?S? LICEN[CS]E\\b/", $text),
        ];
        $issuers = [
            'national_id' => (bool) preg_match('/\b(?:REPUBLIKA NG PILIPINAS|REPUBLIC OF THE PHILIPPINES)\b/', $text),
            'postal_id' => (bool) preg_match('/\b(?:PHLPOST|PHILIPPINE POSTAL(?: CORPORATION)?)\b/', $text),
            'drivers_license' => (bool) preg_match('/\b(?:LAND TRANSPORTATION OFFICE|DEPARTMENT OF TRANSPORTATION)\b/', $text),
        ];
        $found = array_keys(array_filter($titles));
        if (count($found) > 1) {
            throw new IdentityDocumentException('document_ambiguous', 'Multiple ID types were detected. Photograph only one ID or ask barangay staff for assistance.');
        }
        if ($found === []) {
            $unsupported = (bool) preg_match('/\b(?:PASSPORT|STUDENT ID|SCHOOL ID|UMID|PHILHEALTH|VOTER.?S IDENTIFICATION)\b/', $text);
            throw new IdentityDocumentException($unsupported ? 'document_unsupported' : 'document_not_id',
                $unsupported ? 'This document type is not supported. Use National ID, Postal ID or Driver\'s License.'
                    : 'A supported government ID could not be identified. Use a clear photo of the ID, not a selfie or ordinary photo.');
        }
        $recognized = $found[0];
        $birth = self::value($raw, 'birth');
        $last = self::value($raw, 'last');
        $given = self::value($raw, 'given');
        $name = $recognized === 'national_id' ? '' : self::value($raw, 'name');
        if (!$issuers[$recognized] || $birth === '' || ($name === '' && ($last === '' || $given === ''))) {
            throw new IdentityDocumentException('document_ambiguous', 'ID headings or required fields are unclear. Retake the full ID or ask barangay staff for assistance.', $recognized);
        }
        if ($recognized !== $selected) {
            $labels = ['national_id' => 'National ID', 'postal_id' => 'Postal ID', 'drivers_license' => "Driver's License"];
            throw new IdentityDocumentException('document_type_mismatch', 'This appears to be '.$labels[$recognized].'. Select '.$labels[$recognized].' or photograph the selected ID.', $recognized);
        }
        // Labeled fields only: no parser fallback to random names, dates or numbers.
        if ($name === '') {
            $name = trim($given.' '.self::value($raw, 'middle').' '.$last);
        } elseif (str_contains($name, ',')) {
            [$surname, $rest] = explode(',', $name, 2);
            $name = trim($rest.' '.$surname);
        }
        $name = preg_replace('/\s+/u', ' ', $name) ?? '';
        $date = self::birthdate($birth);
        $number = match ($recognized) {
            'national_id' => self::cardNumber($raw),
            'postal_id' => self::value($raw, 'postal_number'),
            'drivers_license' => self::value($raw, 'license_number'),
        };
        $number = strtoupper($number);
        $validNumber = match ($recognized) {
            'national_id' => strlen(preg_replace('/\D/', '', $number) ?? '') === 16,
            // PRN formats vary by issuance. This is a bounded labeled token,
            // not a claim of issuer validation, checksum or current validity.
            'postal_id' => (bool) preg_match('/^[A-Z0-9][A-Z0-9 -]{5,23}$/D', $number) && preg_match_all('/\d/', $number) >= 6,
            'drivers_license' => (bool) preg_match('/^[A-Z]\d{2}[ -]\d{2}[ -]\d{6}$/D', $number),
        };
        $address = self::value($raw, 'address');
        if (!self::personValue($name) || $date === '' || !$validNumber || ($recognized === 'postal_id' && $address === '')) {
            throw new IdentityDocumentException('document_fields_incomplete', 'Required ID details are missing or unclear. Retake the ID or ask barangay staff for assistance.', $recognized);
        }
        $first = '';
        $middle = '';
        $last = '';
        $suffix = '';
        if ($recognized === 'national_id') {
            $first = self::value($raw, 'given');
            $middle = self::value($raw, 'middle');
            $last = self::value($raw, 'last');
        } elseif (str_contains($name, ',')) {
            [$last, $rest] = array_map('trim', explode(',', $name, 2));
            $parts = preg_split('/\s+/u', trim($rest)) ?: [];
            if (count($parts) >= 1) {
                $first = array_shift($parts) ?? '';
                if ($parts !== []) $middle = implode(' ', $parts);
            }
        }

        $suffixMatch = [];
        if (preg_match('/\b(JR\.?|SR\.?|II|III|IV)$/iu', $name, $suffixMatch)) {
            $suffix = strtoupper(rtrim($suffixMatch[1], '.'));
        }

        $sex = '';
        if (preg_match('/(?:sex|gender)\s*(?:[:\-]\s*|\s+)(male|female|m|f)\b/iu', $raw, $sexMatch)) {
            $sex = strtoupper($sexMatch[1]) === 'F' ? 'Female' : (in_array(strtoupper($sexMatch[1]), ['MALE', 'M'], true) ? 'Male' : '');
        }

        return [
            'full_name' => $name,
            'first_name' => $first,
            'middle_name' => $middle,
            'last_name' => $last,
            'suffix' => $suffix,
            'sex' => $sex,
            'address' => $address,
            'birthdate' => $date,
            'id_number' => $number,
            'identification_type' => $recognized,
        ];
    }

    private static function personValue(string $value): bool
    {
        return strlen($value) <= 180 && (bool) preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .,'’\\-]+$/uD", $value)
            && !preg_match('/\b(?:synthetic sample|not a real|identification|republic|postal|license|address|birth|sample document)\b/i', $value);
    }

    private static function cardNumber(string $raw): string
    {
        // OCR may insert spaces inside a printed group. Never repair letters
        // into digits, join lines, truncate a longer number or use a PSN.
        preg_match_all('/(?<![A-Z0-9])\d[\d \t-]*\d(?![A-Z0-9])/i', $raw, $matches);
        $numbers=[];
        foreach ($matches[0] as $candidate) {
            $digits=preg_replace('/[^0-9]/', '', $candidate) ?? '';
            if (strlen($candidate)<=40 && strlen($digits)===16) $numbers[]=implode('-',str_split($digits,4));
        }
        $numbers=array_values(array_unique($numbers));
        return count($numbers)===1 ? $numbers[0] : '';
    }

    private static function value(string $raw, string $field): string
    {
        $lines = preg_split('/\R/u', $raw) ?: [];
        $all = implode('|', self::LABELS);
        foreach ($lines as $i => $line) {
            if (!preg_match('~^\s*(?:'.self::LABELS[$field].')\s*(?:[:\-]\s*|$)(.*)$~iu', $line, $m)) continue;
            $value = trim($m[1]);
            if ($value === '') $value = trim($lines[$i + 1] ?? '');
            if ($value === '' || strlen($value) > 240 || preg_match('~^\s*(?:'.$all.')\s*(?:[:\-]|$)~iu', $value)) return '';
            return $value;
        }
        return '';
    }

    private static function birthdate(string $value): string
    {
        // Ambiguous all-numeric dates are a retake/manual-assistance outcome.
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/D', $value, $m)) {
            $a = (int) $m[1]; $b = (int) $m[2]; $y = (int) $m[3];
            if ($a <= 12 && $b <= 12 && $a !== $b) return '';
            [$month, $day] = $a > 12 ? [$b, $a] : [$a, $b];
            if (!checkdate($month, $day, $y)) return '';
            $value = sprintf('%04d-%02d-%02d', $y, $month, $day);
        }
        $parsed = date_parse($value);
        if ($parsed['warning_count'] || $parsed['error_count'] || !$parsed['year'] || !$parsed['month'] || !$parsed['day']
            || !checkdate($parsed['month'], $parsed['day'], $parsed['year'])) return '';
        $date = sprintf('%04d-%02d-%02d', $parsed['year'], $parsed['month'], $parsed['day']);
        return $date >= '1900-01-01' && $date <= date('Y-m-d') ? $date : '';
    }

    /** Re-extract from the exact private upload; client OCR claims confer no trust. */
    public static function inspectStored(IdentityUploadService $image, string $selected): array
    {
        $resolved = IdentityUploadService::resolve($image->reference, 'id_verify');
        if ($resolved === null) throw new IdentityUploadException('Protected ID storage is unavailable. Please retry later.', 503);
        try { $raw = OCRService::runOCR($resolved['path']); }
        catch (OCRRuntimeException $e) {
            error_log('[registration ID] OCR runtime unavailable category='.$e->category);
            throw new IdentityUploadException('ID reading is temporarily unavailable. Your registration was not completed. Please retry later.', 503);
        }
        try { return self::requireMatch($raw, $selected); }
        catch (IdentityDocumentException $e) { throw new IdentityUploadException($e->getMessage(), 422); }
    }
}
