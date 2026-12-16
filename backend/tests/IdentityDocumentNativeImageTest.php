<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
require_once __DIR__.'/../services/IdentityDocumentValidator.php';
require_once __DIR__.'/support/SyntheticIdDocuments.php';
// Offline only: generated illustrations/text cards, GD, fixed installed binary.
// No authentic IDs, people, database, app bootstrap or network dependencies.
$binary=PHP_OS_FAMILY==='Windows'?'C:/Program Files/Tesseract-OCR/tesseract.exe':'/usr/bin/tesseract';
$font=PHP_OS_FAMILY==='Windows'?'C:/Windows/Fonts/arial.ttf':'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
if (!is_file($binary) || !extension_loaded('gd') || !is_file($font)) throw new RuntimeException('Native GD/Tesseract/font prerequisites missing.');
$directory=sys_get_temp_dir().'/oc_document_'.bin2hex(random_bytes(12));
if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create private synthetic fixture directory.');
$prior=getenv('TESSERACT_PATH'); $checks=0; $files=[];
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
$render=static function(string $label,string $text,string $kind='card',bool $jpeg=false) use ($directory,$font,&$files): string {
    $image=imagecreatetruecolor(680,470);
    $white=imagecolorallocate($image,255,255,255); $black=imagecolorallocate($image,0,0,0); imagefill($image,0,0,$white);
    if ($kind==='face') {
        imagefilledellipse($image,340,270,150,190,imagecolorallocate($image,215,175,135));
        imagefilledellipse($image,315,245,10,10,$black); imagefilledellipse($image,365,245,10,10,$black);
        imagearc($image,340,290,60,30,0,180,$black);
    } elseif ($kind==='landscape') {
        imagefilledrectangle($image,0,150,679,469,imagecolorallocate($image,100,170,200));
        imagefilledpolygon($image,[0,469,340,180,679,469],imagecolorallocate($image,80,130,70));
    }
    foreach (explode("\n",$text) as $row=>$line) imagettftext($image,17,0,15,30+$row*31,$black,$font,$line);
    if ($kind==='blurred') {
        $small=imagescale($image,68,47,IMG_BILINEAR_FIXED);
        imagedestroy($image); $image=imagescale($small,680,470,IMG_BILINEAR_FIXED); imagedestroy($small);
        imagefilter($image,IMG_FILTER_GAUSSIAN_BLUR);
    }
    $large=imagescale($image,2040,1410,IMG_NEAREST_NEIGHBOUR);
    $path=$directory.'/'.$label.($jpeg?'.jpg':'.png'); $files[]=$path;
    $jpeg?imagejpeg($large,$path,94):imagepng($large,$path);
    imagedestroy($large); imagedestroy($image);
    return $path;
};
try {
    putenv('TESSERACT_PATH='.$binary);
    foreach (syntheticIdDocuments() as $type=>$text) {
        foreach ([false,true] as $jpeg) {
            $raw=OCRService::runOCR($render($type.($jpeg?'-jpeg':'-png'),$text,'card',$jpeg));
            try { $data=IdentityDocumentValidator::requireMatch($raw,$type); }
            catch (IdentityDocumentException $e) {
                $reader=new ReflectionMethod(IdentityDocumentValidator::class,'value');
                $birth=$reader->invoke(null,$raw,'birth'); $parsed=date_parse($birth);
                preg_match('/^.*(?:PCN|PSN).*$/mi',$raw,$line);
                preg_match_all('/\d+/', $line[0]??'', $groups);
                throw new RuntimeException('Native fixture '.$type.($jpeg?' JPEG':' PNG').' refused: '.$e->outcome
                    .'; name_label='.(int)($reader->invoke(null,$raw,'last')!=='' || $reader->invoke(null,$raw,'name')!=='')
                    .'; birth_label='.(int)($birth!=='').'; date_errors='.$parsed['error_count'].'; date_warnings='.$parsed['warning_count']
                    .'; card_number_shape='.(int)(bool)preg_match('/\d{4}[ -]?\d{4}[ -]?\d{4}[ -]?\d{4}/',$raw)
                    .'; number_group_lengths='.json_encode(array_map('strlen',$groups[0]))
                    .'; nonalphanumeric_bytes='.bin2hex(preg_replace('/[A-Za-z0-9]/','',$line[0]??'')));
            }
            $check($data['full_name']==='TEST RESIDENT SAMPLE' && $data['birthdate']==='2000-01-01','real OCR and classifier '.$type);
            foreach (array_diff(IdentityDocumentValidator::TYPES,[$type]) as $wrong) {
                try { IdentityDocumentValidator::requireMatch($raw,$wrong); throw new RuntimeException('Native mismatch accepted.'); }
                catch (IdentityDocumentException $e) { $check($e->outcome==='document_type_mismatch' && $e->httpStatus===422,'real OCR selected-type mismatch'); }
            }
        }
    }
    foreach (['face'=>['SYNTHETIC FACE ONLY - NOT AN ID','face'], 'photo'=>['SYNTHETIC LANDSCAPE - NOT AN ID','landscape'],
        'unreadable'=>['','card'], 'unsupported'=>["SYNTHETIC SAMPLE - NOT A REAL ID\nPASSPORT\nNAME: TEST RESIDENT SAMPLE",'card'],
        'generic-text'=>["SYNTHETIC SAMPLE - NOT A REAL ID\nNAME: TEST RESIDENT SAMPLE\nDATE OF BIRTH: 01 JAN 2000\nID NUMBER: 1234567890123456",'card'],
        'blurred-national'=>[syntheticIdDocuments()['national_id'],'blurred']] as $label=>[$text,$kind]) {
        $raw=OCRService::runOCR($render($label,$text,$kind));
        try { IdentityDocumentValidator::requireMatch($raw,'national_id'); throw new RuntimeException('Native non-ID accepted.'); }
        catch (IdentityDocumentException $e) { $check(in_array($e->outcome,['document_not_id','document_unreadable','document_unsupported','document_ambiguous','document_fields_incomplete'],true),'real OCR rejects '.$label); }
    }
    echo "$checks offline real Tesseract/GD document-classification checks passed on 12 generated synthetic images. No document contents logged.\n";
} finally {
    foreach ($files as $path) if (is_file($path)) unlink($path);
    rmdir($directory); putenv($prior===false?'TESSERACT_PATH':'TESSERACT_PATH='.$prior);
}
