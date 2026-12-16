<?php
/** Database-free decoder/owned-file checks. Fixed isolated directory; no real evidence access. */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../services/ComplaintEvidenceService.php';
$root=realpath(dirname(__DIR__) . '/uploads_func_test');
if ($root===false || !is_file($root . '/.htaccess')) throw new RuntimeException('Isolated upload directory unavailable.');
putenv('OROCONNECT_TEST_UPLOAD_ROOT=' . $root);
$checks=0; $objects=[];
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$img=imagecreatetruecolor(4,4); ob_start(); imagepng($img); $png=ob_get_clean(); ob_start(); imagejpeg($img); $jpg=ob_get_clean(); imagedestroy($img);
try {
    foreach ([['png',$png,'image/png'],['jpg',$jpg,'image/jpeg']] as [$ext,$bytes,$mime]) {
        $one=ComplaintEvidenceService::store(['bytes'=>$bytes,'extension'=>$ext]); $objects[]=$one;
        $two=ComplaintEvidenceService::store(['bytes'=>$bytes,'extension'=>$ext]); $objects[]=$two;
        $check($one->reference!==$two->reference,'same-name same-content ' . $ext . ' storage never overwrites a prior file');
        $file=ComplaintEvidenceService::resolve($one->reference);
        $check($file['mime']===$mime && getimagesize($file['path'])!==false,'full decoder produces a valid normalized ' . $ext);
        $original=hash_file('sha256',$file['path']); $two->discard();
        $check(hash_file('sha256',$file['path'])===$original,'discard touches only the exact file owned by that operation');
    }
    foreach ([['png',''],['jpg',substr($jpg,0,-2)],['png',substr($png,0,-8)],['png',substr_replace($png,'broken',45,6)],['jpg','<?php echo 1; ?>']] as [$ext,$bytes]) {
        $blocked=false; try { $bad=ComplaintEvidenceService::store(['bytes'=>$bytes,'extension'=>$ext]); $objects[]=$bad; } catch (ComplaintWorkflowException $e) { $blocked=$e->httpStatus===422; }
        $check($blocked,'decoder rejects empty, truncated, corrupt or executable bytes');
    }
    $bomb=substr_replace($png,pack('NN',100000,100000),16,8);
    $bomb=substr_replace($bomb,pack('N',crc32(substr($bomb,12,17))),29,4);
    $blocked=false; try { $bad=ComplaintEvidenceService::store(['bytes'=>$bomb,'extension'=>'png']); $objects[]=$bad; } catch (ComplaintWorkflowException $e) { $blocked=true; }
    $check($blocked,'oversized pixel dimensions fail before image allocation');
    foreach (['../uploads_suffix/photo.jpg','uploads/../private.jpg','uploads/../../config/database.php','uploads/file.php','complaint_evidence/../../private.jpg','C:/private.jpg'] as $ref) {
        $blocked=false; try { ComplaintEvidenceService::resolve($ref); } catch (ComplaintWorkflowException $e) { $blocked=$e->httpStatus===404; }
        $check($blocked,'unsafe or non-image database reference rejected');
    }
    $blocked=false; try { ComplaintEvidenceService::inspect(['error'=>UPLOAD_ERR_PARTIAL,'name'=>'photo.jpg','tmp_name'=>'','size'=>4]); } catch (ComplaintWorkflowException $e) { $blocked=true; }
    $check($blocked,'partial upload error is rejected before storage');
} finally { foreach ($objects as $object) $object->discard(); }
echo "$checks database-free decoder/path/cleanup checks passed.\n";
