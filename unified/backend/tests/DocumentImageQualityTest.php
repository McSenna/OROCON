<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentImageQualityProcess.php';
$checks=0;
function qualityCheck(bool $ok,string $message):void{global $checks;$checks++;if(!$ok)throw new RuntimeException('FAIL '.$message);}
function fictionalImage(int $w=800,int $h=500,int $background=180,bool $text=true):string{
    $im=imagecreatetruecolor($w,$h);$bg=imagecolorallocate($im,$background,$background,$background);imagefill($im,0,0,$bg);
    if($text){$ink=imagecolorallocate($im,35,35,35);imagerectangle($im,30,30,$w-31,$h-31,$ink);
        for($y=65;$y<$h-30;$y+=30)imagestring($im,5,60,$y,'FICTIONAL TEST DATA NOT AN ID SAMPLE 0123456789',$ink);}
    ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);return $bytes;
}
$p=DocumentImageQuality::developmentPolicy();$clear=fictionalImage();$v=DocumentImageQuality::measure($clear,$p);
qualityCheck($v['decision']==='measured_checks_pass','clear fictional texture passes provisional measured checks');
qualityCheck($v['content_sha256']===hash('sha256',$clear)&&$v['calibrated']===false,'immutable bytes bound and calibration truthful');
qualityCheck($v['authenticity']==='not_assessed'&&$v['document_corners']==='not_established'&&$v['text_orientation']==='not_established','unsupported claims explicitly absent');
foreach([''=> 'invalid_image','not an image'=>'invalid_image',substr($clear,0,-12)=>'invalid_image',fictionalImage(80,50)=>'too_small',
    fictionalImage(800,500,5,false)=>'too_dark',fictionalImage(800,500,255,false)=>'too_bright']as $bytes=>$reason){
    qualityCheck(in_array($reason,DocumentImageQuality::measure($bytes,$p)['reasons'],true),'failure '.$reason);
}
$blur=imagecreatefromstring($clear);for($i=0;$i<35;$i++)imagefilter($blur,IMG_FILTER_GAUSSIAN_BLUR);ob_start();imagepng($blur);$b=ob_get_clean();imagedestroy($blur);
$blurred=DocumentImageQuality::measure($b,$p);
qualityCheck($blurred['metrics']['laplacian_variance']<$v['metrics']['laplacian_variance'],'real Gaussian blur lowers measured focus');
$strict=$p;$strict['laplacian_min']=($blurred['metrics']['laplacian_variance']+$v['metrics']['laplacian_variance'])/2;
qualityCheck(in_array('low_focus',DocumentImageQuality::measure($b,$strict)['reasons'],true),'configurable focus threshold rejects measured blur');
qualityCheck(DocumentImageQuality::measure($clear,$strict)['decision']==='measured_checks_pass','same threshold accepts sharper control');
$light=imagecreatefromstring($clear);imagefilledrectangle($light,250,80,550,330,0xffffff);ob_start();imagepng($light);$glare=ob_get_clean();imagedestroy($light);
qualityCheck(in_array('possible_reflection',DocumentImageQuality::measure($glare,$p)['review_hints'],true),'clipped highlight is a review hint not proven glare');
qualityCheck(in_array('framing_unconfirmed',DocumentImageQuality::measure(fictionalImage(800,500,150,false),$p)['review_hints'],true),'border ambiguity stays unconfirmed');
foreach(['min_short_edge'=>0,'sample_edge'=>513,'max_pixels'=>20000001,'mean_min'=>255,'calibrated'=>true,'laplacian_min'=>NAN,'extra'=>true]as $k=>$value){
    $denied=false;try{DocumentImageQuality::validatePolicy(array_replace($p,[$k=>$value]));}catch(RuntimeException){$denied=true;}qualityCheck($denied,'policy invalid '.$k);
}
$denied=false;try{DocumentImageQuality::validatePolicy($p,true);}catch(RuntimeException){$denied=true;}qualityCheck($denied,'provisional cannot authorize genuine');
$cal=$p;$cal['calibrated']=true;$cal['calibration_sha256']=str_repeat('a',64);qualityCheck(DocumentImageQuality::validatePolicy($cal,true)===$cal,'server calibrated artifact schema');
$child=DocumentImageQualityProcess::assess($clear,$p);
qualityCheck(json_encode($child)===json_encode($v),'actual fixed GD subprocess returns same measurements');
qualityCheck(DocumentImageQualityProcess::assess('corrupt',$p)['decision']==='retake_required','actual subprocess reports malformed input safely');
qualityCheck(DocumentImageQuality::measure($clear,$p)===$v,'deterministic repeated assessment');
// Reproduce the existing future-lab synthetic drawing, WITHOUT loading Setup.php
// (which owns DB startup). No database, lab or genuine document is involved.
$paper=imagecreatetruecolor(1500,900);imagefill($paper,0,0,0xffffff);
$lines=['SYNTHETIC NATIONAL ID - NOT AN ID','First Name: ANA','Last Name: SAMPLE','Date of Birth: 1990-01-23','PCN: 1234-5678-9012-3456','Address: SYNTHETIC STREET'];
imagettftext($paper,26,0,40,55,0,'C:/Windows/Fonts/arial.ttf','TEST DATA - NOT AN ID');
foreach($lines as $i=>$line)imagettftext($paper,26,0,40,125+$i*85,0,'C:/Windows/Fonts/arial.ttf',$line);
imagettftext($paper,24,0,40,815,0,'C:/Windows/Fonts/arial.ttf','FICTIONAL PERSON / NO ISSUER / SYNTHETIC LAYOUT');
ob_start();imagepng($paper);$paperBytes=ob_get_clean();imagedestroy($paper);
qualityCheck(DocumentImageQualityProcess::assess($paperBytes,$p)['decision']==='measured_checks_pass','existing white-paper synthetic OCR fixture remains compatible');
$jpegImage=imagecreatefromstring($clear);ob_start();imagejpeg($jpegImage,null,95);$jpeg=ob_get_clean();imagedestroy($jpegImage);
$j=DocumentImageQualityProcess::assess($jpeg,$p);qualityCheck($j['metrics']['exif_orientation']===1&&$j['metrics']['width']===800,'actual JPEG decoder and EXIF orientation contract');
qualityCheck(in_array('invalid_dimensions',DocumentImageQuality::measure(fictionalImage(2401,300),$p)['reasons'],true),'upload resolution matches bounded OCR normalizer');
$source=file_get_contents(__DIR__.'/../services/RegistrationIntakeEvidenceService.php');
qualityCheck(strpos($source,'DocumentImageQualityProcess::assess')<strpos($source,'IdentityUploadService::store'),'actual upload measures before storage');
qualityCheck(str_contains($source,"'INTAKE_QUALITY_'")&&str_contains($source,"'image_quality'=>\$quality"),'server rejection plus immutable operation provenance');
echo json_encode(['status'=>'PASS','checks'=>$checks,'fixtures'=>'generated fictional pixels only','real_GD_subprocess'=>true,'physical_camera'=>'NOT TESTED','calibration'=>'NOT APPROVED']),PHP_EOL;
