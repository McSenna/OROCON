<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
/** Generated 2x2 RGB PNG with valid chunk checksums; no resident image data. */
function syntheticIdentityPng(): string {
    $chunk=static fn(string $type,string $bytes): string=>pack('N',strlen($bytes)) . $type . $bytes . pack('N',crc32($type . $bytes));
    $row="\0" . str_repeat("\x0c\x53\x31",2);
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR',pack('NNCCCCC',2,2,8,2,0,0,0)) . $chunk('IDAT',gzcompress($row . $row)) . $chunk('IEND','');
}
