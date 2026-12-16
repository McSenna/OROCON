<?php
/**
 * OROCONNECT - official masterlist XLSX export data and packaging.
 *
 * DB-RECOVERY-13E: exports eligible official resident rows (active official
 * masterlist records) with approved live values only. Pending, rejected,
 * conflicting, or superseded enrichment proposals are tracked outside the
 * residents table and are never read here, so they cannot leak into official
 * values. Only the fourteen whitelisted columns are selected: no login
 * credentials, OTPs, ID numbers, OCR data, images, paths, tokens, or audit
 * metadata can leave through this path.
 *
 * Barangay value provenance: the recovered source workbook
 * (masterlist-import/Barangay Oro Site Residents 2026.xlsx, sheet1 data
 * rows) carries the literal value BARANGAY 34-ORO SITE; the residents table
 * has no barangay column (single-barangay system), so that verified literal
 * is emitted for every row.
 *
 * Packaging is dependency-free on purpose (vendor/ has no spreadsheet
 * library and ZipArchive is unavailable): real XLSX (stored-ZIP of
 * SpreadsheetML parts built with XMLWriter). Every cell is an inline string,
 * so values are byte-preserved (leading zeros intact) and can never evaluate
 * as spreadsheet formulas.
 */

declare(strict_types=1);

final class MasterlistExportService
{
    public const OFFICIAL_BARANGAY_NAME = 'BARANGAY 34-ORO SITE';

    public const HEADERS = [
        'Barangay', 'Purok', 'LastName', 'FirstName', 'MiddleName', 'ExtName',
        'Birthdate', 'PlaceOfBirth', 'Gender', 'Address', 'HouseNo',
        'ContactNumber', 'MasterlistStatus', 'VerificationState',
    ];

    /**
     * Eligible official rows with live (approved) values, deterministic order.
     * Read-only SELECT of whitelisted columns only.
     *
     * @return list<array<string, string>>
     */
    public static function fetchRows(PDO $pdo,array $filters=[]): array
    {
        $where='';$args=[];
        foreach(['purok'=>100,'q'=>150,'status'=>20]as $key=>$max){
            $v=$filters[$key]??'';if(!is_string($v)||preg_match('//u',$v)!==1||mb_strlen($v)>$max)throw new InvalidArgumentException('Invalid masterlist filter.');
            $v=trim($v);if($key==='status'&&$v!==''&&$v!=='all'&&!in_array($v,['active','inactive','moved_out','deceased'],true))throw new InvalidArgumentException('Invalid masterlist status.');
            if($v===''||($key==='status'&&$v==='all'))continue;
            if($key==='q'){$where.=" AND (first_name LIKE ? ESCAPE '=' OR last_name LIKE ? ESCAPE '=' OR middle_name LIKE ? ESCAPE '=' OR contact_number LIKE ? ESCAPE '=' OR address LIKE ? ESCAPE '=' OR purok LIKE ? ESCAPE '=')";$term='%'.strtr($v,['='=>'==','%'=>'=%','_'=>'=_']).'%';$args=array_merge($args,array_fill(0,6,$term));}
            else{$where.=' AND '.($key==='status'?'masterlist_status':'purok').'=?';$args[]=$v;}
        }
        $stmt = $pdo->prepare(
            "SELECT purok, last_name, first_name, middle_name, suffix,
                    birthdate, place_of_birth, gender, address, house_no,
                    contact_number, masterlist_status, verification_status
              FROM residents
              WHERE masterlist_status = 'active'
                AND record_source IN ('admin_entry', 'existing_system')".$where."
              ORDER BY last_name ASC, first_name ASC, middle_name ASC, suffix ASC, id ASC"
        );
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = [
                self::OFFICIAL_BARANGAY_NAME,
                self::cellText($row['purok'] ?? null),
                self::cellText($row['last_name'] ?? null),
                self::cellText($row['first_name'] ?? null),
                self::cellText($row['middle_name'] ?? null),
                self::cellText($row['suffix'] ?? null),
                self::cellText($row['birthdate'] ?? null),
                self::cellText($row['place_of_birth'] ?? null),
                self::cellText($row['gender'] ?? null),
                self::cellText($row['address'] ?? null),
                self::cellText($row['house_no'] ?? null),
                self::cellText($row['contact_number'] ?? null),
                self::cellText($row['masterlist_status'] ?? null),
                self::cellText($row['verification_status'] ?? null),
            ];
        }

        return $rows;
    }

    public static function cellText(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        return trim((string) $value);
    }

    /**
     * Build a real XLSX workbook (stored ZIP, inline-string cells).
     *
     * @param list<array<string, string>> $rows Data rows (without the header).
     */
    public static function buildXlsx(array $rows): string
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->startElement('cols');
        foreach ([18, 12, 16, 16, 16, 10, 12, 18, 10, 28, 10, 16, 14, 14] as $index => $width) {
            $writer->startElement('col');
            $writer->writeAttribute('min', (string) ($index + 1));
            $writer->writeAttribute('max', (string) ($index + 1));
            $writer->writeAttribute('width', (string) $width);
            $writer->writeAttribute('customWidth', '1');
            $writer->endElement();
        }
        $writer->endElement();
        $writer->startElement('sheetData');
        $rowNumber = 0;
        foreach ([self::HEADERS, ...$rows] as $cells) {
            $rowNumber++;
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $rowNumber);
            foreach ($cells as $columnIndex => $text) {
                if ($text === '') {
                    continue;
                }
                $writer->startElement('c');
                $writer->writeAttribute('r', self::columnLetter($columnIndex) . $rowNumber);
                $writer->writeAttribute('t', 'inlineStr');
                $writer->startElement('is');
                $writer->startElement('t');
                $writer->text($text);
                $writer->endElement();
                $writer->endElement();
                $writer->endElement();
            }
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();
        $sheet = $writer->outputMemory();

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Masterlist" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        return self::storedZip($files);
    }

    private static function columnLetter(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letters = chr(65 + $remainder) . $letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    /**
     * Minimal stored (uncompressed) ZIP writer. Stored entries are fully
     * valid ZIP/XLSX; compression is omitted to avoid new dependencies.
     *
     * @param array<string, string> $files path => bytes
     */
    private static function storedZip(array $files): string
    {
        $now = getdate();
        $dosTime = (($now['hours'] << 11) | ($now['minutes'] << 5) | (int) ($now['seconds'] / 2)) & 0xFFFF;
        $dosDate = ((($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday']) & 0xFFFF;

        $local = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $data) {
            $crc = crc32($data) & 0xFFFFFFFF;
            $size = strlen($data);
            $localHeader = pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0);
            $local .= $localHeader . $name . $data;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 0x031E, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;
            $offset += strlen($localHeader) + strlen($name) + $size;
        }
        $count = count($files);
        $centralSize = strlen($central);

        return $local . $central
            . pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, $centralSize, $offset, 0);
    }
}
