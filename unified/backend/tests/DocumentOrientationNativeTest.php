<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DocumentTextOrientation.php';
$binary='C:\\Program Files\\Tesseract-OCR\\tesseract.exe';$font='C:\\Windows\\Fonts\\arial.ttf';
if(!is_file($binary)||!is_file($font)||!function_exists('imagettftext')){echo json_encode(['status'=>'NOT TESTED','reason'=>'existing Tesseract/font unavailable','downloads'=>0]),PHP_EOL;exit(0);}
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oro-osd-fictional-'.bin2hex(random_bytes(8));mkdir($dir,0700);$paths=[];$results=[];
try{
    $image=imagecreatetruecolor(900,1200);imagefill($image,0,0,0xffffff);
    for($i=0;$i<22;$i++)imagettftext($image,21,0,35,55+$i*50,0,$font,'Fictional orientation quality test. No identity data.');
    foreach([0,90]as $angle){$copy=$angle?imagerotate($image,$angle,0xffffff):$image;$path=$dir.DIRECTORY_SEPARATOR.'synthetic-'.$angle.'.png';imagepng($copy,$path);chmod($path,0600);$paths[]=$path;
        $r=DocumentTextOrientation::assess($binary,$path,microtime(true)+5,['min_confidence'=>.1,'required_rotate_degrees'=>0]);
        $results[]=['input_rotation'=>$angle,'actual_osd_status'=>$r['status'],'rotate_degrees'=>$r['rotate_degrees'],'confidence'=>$r['confidence']];
        if($angle)imagedestroy($copy);
    }imagedestroy($image);
    $established=$results[0]['actual_osd_status']==='accepted'&&$results[1]['actual_osd_status']==='retake_required';
    echo json_encode(['status'=>$established?'PASS':'PARTIAL','actual_Tesseract_executions'=>2,'fictional_text_only'=>true,
        'threshold'=>'test only, not card calibration','results'=>$results]),PHP_EOL;
}finally{foreach($paths as $p)unlink($p);rmdir($dir);}
