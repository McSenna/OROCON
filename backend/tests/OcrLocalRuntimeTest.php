<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
// Explicit offline native test: fixed installed Tesseract, generated GD images,
// private temporary files, no app bootstrap, credentials, HTTP, SQL or providers.
require_once __DIR__.'/../services/OCRService.php';
$binary='C:/Program Files/Tesseract-OCR/tesseract.exe';
if (!is_file($binary)) throw new RuntimeException('Local Tesseract prerequisite unavailable; do not substitute an unreviewed binary.');
$prior=getenv('TESSERACT_PATH');
$directory=sys_get_temp_dir().'/oc_ocr_native_'.bin2hex(random_bytes(12));
if (!mkdir($directory,0700)) throw new RuntimeException('Synthetic OCR directory unavailable.');
$id=$directory.'/synthetic-sample.png'; $blank=$directory.'/synthetic-blank.png';
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
try {
    putenv('TESSERACT_PATH='.$binary);
    $image=imagecreatetruecolor(600,260); $white=imagecolorallocate($image,255,255,255); $black=imagecolorallocate($image,0,0,0); imagefill($image,0,0,$white);
    $lines=['SYNTHETIC SAMPLE - NOT A REAL ID','REPUBLIC OF THE PHILIPPINES','LAST NAME: SYNTHETIC','GIVEN NAMES: TEST','MIDDLE NAME: RESIDENT','ADDRESS: 1 TEST STREET LEGAZPI CITY','DATE OF BIRTH: 01 JAN 2000','PSN: 1234-5678-9012-3456'];
    foreach ($lines as $row=>$line) imagestring($image,5,15,12+$row*28,$line,$black);
    $large=imagescale($image,1800,780,IMG_NEAREST_NEIGHBOUR); imagepng($large,$id); imagedestroy($large); imagedestroy($image);
    $text=OCRService::runOCR($id);
    $check(trim($text)!=='','real native OCR returns text for a synthetic image');
    $fields=OCRService::parseText($text,'national_id');
    $check(count(array_filter($fields,static fn(string $value): bool=>trim($value)!==''))>=2,'real OCR output reaches parser with at least two fields');
    $image=imagecreatetruecolor(600,260); imagefill($image,0,0,imagecolorallocate($image,255,255,255)); imagepng($image,$blank); imagedestroy($image);
    $check(OCRService::runOCR($blank)==='','real blank image remains empty text, not an infrastructure error');
    $failed=TesseractProcess::run($binary,$directory.'/synthetic-missing.png',false,microtime(true)+5.0);
    $check($failed['exit_code']!==0 && $failed['stdout']==='' && $failed['stderr']!=='','real failure exit and stderr remain separate from OCR stdout');
    echo "$checks offline native Tesseract/GD/parser checks passed using synthetic samples. No OCR content logged.\n";
} finally {
    foreach ([$id,$blank] as $path) if (is_file($path)) unlink($path);
    rmdir($directory); putenv($prior===false?'TESSERACT_PATH':'TESSERACT_PATH='.$prior);
}
