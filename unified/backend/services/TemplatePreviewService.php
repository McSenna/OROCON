<?php
/**
 * Protected template-based previews. The source image is embedded unchanged;
 * only dynamic text is added by the template-specific coordinate map.
 */

declare(strict_types=1);
require_once __DIR__.'/DocumentTemplateAdmission.php';

final class DocumentPrintLayoutException extends RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('Stored text cannot be printed legibly in the official template. Review the indicated field and print layout.');
    }
}

final class TemplatePreviewService
{
    private const CLEARANCE_TEMPLATE = __DIR__ . '/../templates/barangay-clearance.jpg';
    private const CLEARANCE_PDF_TEMPLATE = __DIR__ . '/../templates/barangay-clearance.pdf';
    private const CLEARANCE_WIDTH = 1448;
    private const CLEARANCE_HEIGHT = 2046;
    private const PDF_WIDTH = 595.0;
    private const PDF_HEIGHT = 842.0;

    /** @var array<string, array{x:float,y:float,size:float,max:float}> */
    private const CLEARANCE_PDF_COORDINATES = [
        'full_name' => ['x' => 318.0, 'y' => 659.0, 'size' => 10.0, 'max' => 250.0],
        'address' => ['x' => 318.0, 'y' => 631.0, 'size' => 9.5, 'max' => 250.0],
        'birthdate' => ['x' => 318.0, 'y' => 603.0, 'size' => 9.5, 'max' => 250.0],
        'place_of_birth' => ['x' => 318.0, 'y' => 575.0, 'size' => 9.5, 'max' => 250.0],
        'gender' => ['x' => 318.0, 'y' => 547.0, 'size' => 9.5, 'max' => 250.0],
        'civil_status' => ['x' => 318.0, 'y' => 519.0, 'size' => 9.5, 'max' => 250.0],
        'height' => ['x' => 318.0, 'y' => 491.0, 'size' => 9.5, 'max' => 250.0],
        'weight' => ['x' => 318.0, 'y' => 463.0, 'size' => 9.5, 'max' => 250.0],
        'educational_attainment' => ['x' => 381.0, 'y' => 431.0, 'size' => 9.0, 'max' => 187.0],
        'purpose' => ['x' => 318.0, 'y' => 403.0, 'size' => 9.5, 'max' => 250.0],
        'issue_day' => ['x' => 316.0, 'y' => 267.0, 'size' => 9.0, 'max' => 36.0],
        'issue_month' => ['x' => 380.0, 'y' => 267.0, 'size' => 9.0, 'max' => 74.0],
    ];

    /** @var array<string, array{x:float,y:float,size:float,max:float}> */
    private const CERTIFICATION_PDF_COORDINATES = [
        'full_name' => ['x' => 314.0, 'y' => 582.0, 'size' => 9.5, 'max' => 168.0],
        'age' => ['x' => 493.0, 'y' => 582.0, 'size' => 9.5, 'max' => 30.0],
        'house_no' => ['x' => 380.0, 'y' => 562.0, 'size' => 9.5, 'max' => 42.0],
        'purok' => ['x' => 447.0, 'y' => 562.0, 'size' => 9.5, 'max' => 42.0],
        'purpose' => ['x' => 203.0, 'y' => 402.0, 'size' => 9.5, 'max' => 310.0],
        'issue_day' => ['x' => 257.0, 'y' => 346.0, 'size' => 9.0, 'max' => 36.0],
        'issue_month' => ['x' => 337.0, 'y' => 346.0, 'size' => 9.0, 'max' => 118.0],
    ];

    /** @var array<string, array{x:float,y:float,size:float,max:float}> */
    private const INDIGENCY_PDF_COORDINATES = [
        'full_name' => ['x' => 326.0, 'y' => 555.0, 'size' => 9.5, 'max' => 205.0],
        'age' => ['x' => 540.0, 'y' => 555.0, 'size' => 9.5, 'max' => 25.0],
        'house_no' => ['x' => 465.0, 'y' => 532.0, 'size' => 9.5, 'max' => 42.0],
        'purok' => ['x' => 548.0, 'y' => 532.0, 'size' => 9.5, 'max' => 28.0],
        'purpose' => ['x' => 203.0, 'y' => 376.0, 'size' => 9.5, 'max' => 310.0],
        'issue_day' => ['x' => 257.0, 'y' => 331.0, 'size' => 9.0, 'max' => 36.0],
        'issue_month' => ['x' => 337.0, 'y' => 331.0, 'size' => 9.0, 'max' => 118.0],
    ];

    /** @var array<string, array{x:float,y:float,size:float,max:float}> */
    private const BUSINESS_PDF_COORDINATES = [
        'business_name' => ['x' => 330.0, 'y' => 634.0, 'size' => 9.5, 'max' => 245.0],
        'business_location' => ['x' => 330.0, 'y' => 605.0, 'size' => 9.5, 'max' => 245.0],
        'owner_manager' => ['x' => 330.0, 'y' => 577.0, 'size' => 9.5, 'max' => 245.0],
        'postal_address' => ['x' => 330.0, 'y' => 548.0, 'size' => 9.5, 'max' => 245.0],
        'issue_day' => ['x' => 291.0, 'y' => 464.0, 'size' => 9.0, 'max' => 25.0],
        'issue_month' => ['x' => 365.0, 'y' => 464.0, 'size' => 9.0, 'max' => 96.0],
        'new_mark' => ['x' => 469.0, 'y' => 665.0, 'size' => 10.0, 'max' => 20.0],
        'renewal_mark' => ['x' => 519.0, 'y' => 665.0, 'size' => 10.0, 'max' => 20.0],
    ];

    /** @var array<string, array{x:int,y:int,size:int,max:int}> */
    private const CLEARANCE_COORDINATES = [
        'full_name' => ['x' => 775, 'y' => 445, 'size' => 24, 'max' => 610],
        'address' => ['x' => 775, 'y' => 512, 'size' => 23, 'max' => 610],
        'birthdate' => ['x' => 775, 'y' => 580, 'size' => 23, 'max' => 610],
        'place_of_birth' => ['x' => 775, 'y' => 648, 'size' => 23, 'max' => 610],
        'gender' => ['x' => 775, 'y' => 716, 'size' => 23, 'max' => 610],
        'civil_status' => ['x' => 775, 'y' => 784, 'size' => 23, 'max' => 610],
        'height' => ['x' => 775, 'y' => 852, 'size' => 23, 'max' => 610],
        'weight' => ['x' => 775, 'y' => 920, 'size' => 23, 'max' => 610],
        'educational_attainment' => ['x' => 925, 'y' => 997, 'size' => 22, 'max' => 455],
        'purpose' => ['x' => 775, 'y' => 1065, 'size' => 23, 'max' => 610],
        'issue_day' => ['x' => 770, 'y' => 1398, 'size' => 20, 'max' => 90],
        'issue_month' => ['x' => 925, 'y' => 1398, 'size' => 20, 'max' => 180],
    ];

    /** @param array<string, string> $values @return array{content:string,mime:string,issue_date:string} */
    public static function renderBarangayClearance(array $values, \DateTimeImmutable $issueDate): array
    {
        if (!is_file(self::CLEARANCE_TEMPLATE)) {
            throw new \RuntimeException('Barangay Clearance template is unavailable.');
        }
        $image = file_get_contents(self::CLEARANCE_TEMPLATE);
        if ($image === false) {
            throw new \RuntimeException('Barangay Clearance template could not be read.');
        }

        $texts = [
            'full_name' => $values['full_name'] ?? '',
            'address' => $values['address'] ?? '',
            'birthdate' => self::formatBirthdate($values['birthdate'] ?? ''),
            'place_of_birth' => $values['place_of_birth'] ?? '',
            'gender' => $values['gender'] ?? '',
            'civil_status' => $values['civil_status'] ?? '',
            'height' => $values['height'] ?? '',
            'weight' => self::formatWeight($values['weight'] ?? ''),
            'educational_attainment' => $values['educational_attainment'] ?? '',
            'purpose' => $values['purpose'] ?? '',
            'issue_day' => $issueDate->format('j'),
            'issue_month' => $issueDate->format('F'),
        ];
        $nodes = [];
        foreach ($texts as $field => $text) {
            $coordinate = self::CLEARANCE_COORDINATES[$field];
            $lengthAttributes = self::fitAttributes($text, $coordinate);
            $nodes[] = sprintf(
                '<text x="%d" y="%d" font-family="Arial, Helvetica, sans-serif" font-size="%d" font-weight="500" fill="#111111"%s>%s</text>',
                $coordinate['x'],
                $coordinate['y'],
                $coordinate['size'],
                $lengthAttributes,
                self::escapeXml($text)
            );
        }

        $svg = sprintf(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xlink=\"http://www.w3.org/1999/xlink\" width=\"%d\" height=\"%d\" viewBox=\"0 0 %d %d\"><image href=\"data:image/jpeg;base64,%s\" xlink:href=\"data:image/jpeg;base64,%s\" width=\"%d\" height=\"%d\" preserveAspectRatio=\"none\"/>%s</svg>",
            self::CLEARANCE_WIDTH,
            self::CLEARANCE_HEIGHT,
            self::CLEARANCE_WIDTH,
            self::CLEARANCE_HEIGHT,
            base64_encode($image),
            base64_encode($image),
            self::CLEARANCE_WIDTH,
            self::CLEARANCE_HEIGHT,
            implode('', $nodes)
        );

        return ['content' => $svg, 'mime' => 'image/svg+xml', 'issue_date' => $issueDate->format('Y-m-d')];
    }

    /** @param array<string, string> $values @return array{content:string,mime:string,issue_date:string} */
    public static function renderBarangayClearancePdf(array $values, \DateTimeImmutable $issueDate): array
    {
        if (!is_file(self::CLEARANCE_PDF_TEMPLATE)) {
            throw new \RuntimeException('Barangay Clearance PDF template is unavailable.');
        }
        $source = file_get_contents(self::CLEARANCE_PDF_TEMPLATE);
        if ($source === false || !str_starts_with($source, '%PDF-')) {
            throw new \RuntimeException('Barangay Clearance PDF template could not be read.');
        }
        DocumentTemplateAdmission::forRuntime('barangay-clearance.pdf',$source);

        $texts = [
            'full_name' => $values['full_name'] ?? '',
            'address' => $values['address'] ?? '',
            'birthdate' => self::formatBirthdate($values['birthdate'] ?? ''),
            'place_of_birth' => $values['place_of_birth'] ?? '',
            'gender' => $values['gender'] ?? '',
            'civil_status' => $values['civil_status'] ?? '',
            'height' => $values['height'] ?? '',
            'weight' => self::formatWeight($values['weight'] ?? ''),
            'educational_attainment' => $values['educational_attainment'] ?? '',
            'purpose' => $values['purpose'] ?? '',
            'issue_day' => $issueDate->format('j'),
            'issue_month' => $issueDate->format('F'),
        ];
        return self::renderIncrementalPdf($source, $texts, self::CLEARANCE_PDF_COORDINATES, $issueDate);
    }

    /** @param array<string, string> $values @return array{content:string,mime:string,issue_date:string} */
    public static function renderCertificationPdf(array $values, \DateTimeImmutable $issueDate): array
    {
        $template = __DIR__ . '/../templates/certification.pdf';
        if (!is_file($template)) {
            throw new \RuntimeException('Certification PDF template is unavailable.');
        }
        $source = file_get_contents($template);
        if ($source === false || !str_starts_with($source, '%PDF-')) {
            throw new \RuntimeException('Certification PDF template could not be read.');
        }
        DocumentTemplateAdmission::forRuntime('certification.pdf',$source);

        return self::renderIncrementalPdf($source, [
            'full_name' => $values['full_name'] ?? '',
            'age' => $values['age'] ?? '',
            'house_no' => $values['house_no'] ?? '',
            'purok' => $values['purok'] ?? '',
            'purpose' => $values['purpose'] ?? '',
            'issue_day' => $issueDate->format('j'),
            'issue_month' => $issueDate->format('F'),
        ], self::CERTIFICATION_PDF_COORDINATES, $issueDate);
    }

    /** @param array<string, string> $values @return array{content:string,mime:string,issue_date:string} */
    public static function renderIndigencyPdf(array $values, \DateTimeImmutable $issueDate): array
    {
        $template = __DIR__ . '/../templates/certificate-of-indigency.pdf';
        if (!is_file($template)) {
            throw new \RuntimeException('Certificate of Indigency PDF template is unavailable.');
        }
        $source = file_get_contents($template);
        if ($source === false || !str_starts_with($source, '%PDF-')) {
            throw new \RuntimeException('Certificate of Indigency PDF template could not be read.');
        }
        DocumentTemplateAdmission::forRuntime('certificate-of-indigency.pdf',$source);
        return self::renderIncrementalPdf($source, [
            'full_name' => $values['full_name'] ?? '',
            'age' => $values['age'] ?? '',
            'house_no' => $values['house_no'] ?? '',
            'purok' => $values['purok'] ?? '',
            'purpose' => $values['purpose'] ?? '',
            'issue_day' => $issueDate->format('j'),
            'issue_month' => $issueDate->format('F'),
        ], self::INDIGENCY_PDF_COORDINATES, $issueDate);
    }

    /** @param array<string,string> $values @return array{content:string,mime:string,issue_date:string} */
    public static function renderBusinessClearancePdf(array $values, \DateTimeImmutable $issueDate): array
    {
        $template = __DIR__ . '/../templates/barangay-business-clearance.pdf';
        if (!is_file($template)) throw new \RuntimeException('Business Clearance PDF template is unavailable.');
        $source = file_get_contents($template);
        if ($source === false || !str_starts_with($source, '%PDF-')) throw new \RuntimeException('Business Clearance PDF template could not be read.');
        DocumentTemplateAdmission::forRuntime('barangay-business-clearance.pdf',$source);
        $applicationType = strtolower((string) ($values['application_type'] ?? ''));
        return self::renderIncrementalPdf($source, [
            'business_name' => $values['business_name'] ?? '',
            'business_location' => $values['business_location'] ?? '',
            'owner_manager' => $values['owner_manager'] ?? '',
            'postal_address' => $values['postal_address'] ?? '',
            'issue_day' => $issueDate->format('j'),
            'issue_month' => $issueDate->format('F'),
            'new_mark' => $applicationType === 'new' ? 'X' : '',
            'renewal_mark' => $applicationType === 'renewal' ? 'X' : '',
        ], self::BUSINESS_PDF_COORDINATES, $issueDate);
    }

    /** @param array<string,string> $texts @param array<string,array{x:float,y:float,size:float,max:float}> $coordinates */
    /** A conspicuous unapproved review copy; the retained approval PDF is unchanged. */
    public static function draftReviewCopy(string $pdf,bool $demonstration=false): string
    {
        if (!str_starts_with($pdf, '%PDF-') || !str_contains($pdf, '/Contents [5 0 R 8 0 R]')) throw new RuntimeException('Unsupported generated PDF layout.');
        $label=$demonstration?'DEMONSTRATION - NOT FOR ISSUANCE':'DRAFT - NOT FOR ISSUANCE';
        $watermark="q 0.78 g BT /F2 28 Tf 0.707 0.707 -0.707 0.707 55 220 Tm ($label) Tj ET Q\n";
        $out=rtrim($pdf)."\n";$offset3=strlen($out);
        $out.="3 0 obj\n<< /Type /Page /MediaBox [0 0 595 842] /Resources << /XObject << /X0 4 0 R >> /Font << /F1 9 0 R /F2 11 0 R >> >> /Contents [5 0 R 8 0 R 10 0 R] /Parent 2 0 R >>\nendobj\n";
        $offset10=strlen($out);$out.="10 0 obj\n<< /Length ".strlen($watermark)." >>\nstream\n".$watermark."endstream\nendobj\n";
        $offset11=strlen($out);$out.="11 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";$xref=strlen($out);
        return $out."xref\n3 1\n".sprintf('%010d 00000 n ',$offset3)."\n10 2\n".sprintf('%010d 00000 n ',$offset10)."\n".sprintf('%010d 00000 n ',$offset11)."\ntrailer\n<< /Size 12 /Root 1 0 R /Prev ".self::findPreviousXrefOffset($pdf)." >>\nstartxref\n$xref\n%%EOF\n";
    }

    private static function renderIncrementalPdf(string $source, array $texts, array $coordinates, \DateTimeImmutable $issueDate): array
    {
        $commands = [];
        foreach ($texts as $field => $text) {
            $coordinate = $coordinates[$field];
            $text = str_replace(["\r", "\n"], ['', ' '], $text);
            if (!mb_check_encoding($text, 'UTF-8')) throw new DocumentPrintLayoutException($field);
            $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
            if (mb_convert_encoding($encoded, 'UTF-8', 'Windows-1252') !== $text) throw new DocumentPrintLayoutException($field);
            $scale = self::pdfTextScale($encoded, $coordinate);
            if ($scale < 55.0) throw new DocumentPrintLayoutException($field);
            $commands[] = sprintf(
                'BT /F1 %.2F Tf %.2F Tz 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
                $coordinate['size'], $scale, $coordinate['x'], $coordinate['y'], self::escapePdfText($encoded)
            );
        }
        $overlay = implode("\n", $commands) . "\n";
        $fontObject = "9 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";
        $overlayObject = "8 0 obj\n<< /Length " . strlen($overlay) . " >>\nstream\n" . $overlay . "endstream\nendobj\n";
        $pageObject = "3 0 obj\n<< /Type /Page /MediaBox [0 0 595 842] /Resources << /XObject << /X0 4 0 R >> /Font << /F1 9 0 R >> >> /Contents [5 0 R 8 0 R] /Parent 2 0 R >>\nendobj\n";
        $output = rtrim($source) . "\n";
        $offsets = [];
        $offsets[8] = strlen($output); $output .= $overlayObject;
        $offsets[9] = strlen($output); $output .= $fontObject;
        $offsets[3] = strlen($output); $output .= $pageObject;
        $xrefOffset = strlen($output);
        $output .= "xref\n0 10\n0000000000 65535 f \n";
        for ($object = 1; $object <= 9; $object++) {
            $offset = $offsets[$object] ?? self::findPdfObjectOffset($source, $object);
            $output .= sprintf("%010d 00000 n \n", $offset);
        }
        $output .= "trailer\n<< /Size 10 /Root 1 0 R /Prev " . self::findPreviousXrefOffset($source) . " >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
        return ['content' => $output, 'mime' => 'application/pdf', 'issue_date' => $issueDate->format('Y-m-d')];
    }

    private static function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array{x:int,y:int,size:int,max:int} $coordinate */
    private static function fitAttributes(string $text, array $coordinate): string
    {
        $estimatedWidth = mb_strlen($text) * $coordinate['size'] * 0.56;
        if ($text === '' || $estimatedWidth <= $coordinate['max']) {
            return '';
        }

        return sprintf(' textLength="%d" lengthAdjust="spacingAndGlyphs"', $coordinate['max']);
    }

    private static function formatBirthdate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === trim($value)
            ? $date->format('F j, Y')
            : $value;
    }

    private static function formatWeight(string $value): string
    {
        return preg_replace_callback(
            '/^(\d+)(?:\.0+)?\s*(.*)$/',
            static fn (array $match): string => trim($match[1] . ' ' . $match[2]),
            trim($value)
        ) ?? $value;
    }

    /** @param array{x:float,y:float,size:float,max:float} $coordinate */
    private static function pdfTextScale(string $text, array $coordinate): float
    {
        static $widths = null;
        if ($widths === null) {
            // Exact core-font metrics from the existing PDF dependency.
            require __DIR__ . '/../vendor/tecnickcom/tcpdf/fonts/helvetica.php';
            $widths = $cw;
        }
        $units = 0;
        foreach (str_split($text) as $character) $units += $widths[ord($character)] ?? 513;
        $estimatedWidth = $units * $coordinate['size'] / 1000;
        return $estimatedWidth > $coordinate['max'] && $estimatedWidth > 0
            ? floor($coordinate['max'] / $estimatedWidth * 10000.0) / 100.0
            : 100.0;
    }

    private static function escapePdfText(string $value): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $value);
    }

    private static function findPreviousXrefOffset(string $source): int
    {
        if (preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/s', $source, $match) !== 1) {
            throw new \RuntimeException('PDF template xref offset could not be found.');
        }
        return (int) $match[1];
    }

    private static function findPdfObjectOffset(string $source, int $object): int
    {
        $pattern = '/(?:^|\n)' . $object . ' 0 obj\b/';
        if (preg_match($pattern, $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            throw new \RuntimeException('PDF template object could not be located.');
        }
        return (int) $match[0][1] + ($match[0][0][0] === "\n" ? 1 : 0);
    }
}
