<?php
declare(strict_types=1);
namespace OroConnectIdentityInspectionTest {
    function is_uploaded_file(string $path): bool { return $path===($GLOBALS['inspectionOwnedFile']??null); }
}
namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    require_once __DIR__.'/../services/IdentityUploadException.php';
    require_once __DIR__.'/../services/ComplaintWorkflowException.php';
    foreach (['ComplaintEvidenceService'=>'final class ComplaintEvidenceService','IdentityUploadService'=>'class IdentityUploadService'] as $file=>$declaration) {
        $source=file_get_contents(__DIR__.'/../services/'.$file.'.php');
        // Execute the actual inspection methods. Only PHP's HTTP-upload-origin
        // boundary is substituted for this test's exclusive synthetic file.
        eval('namespace OroConnectIdentityInspectionTest; use finfo; use RuntimeException; use Throwable; use IdentityUploadException; use ComplaintWorkflowException; '.substr($source,strpos($source,$declaration)));
    }
    $checks=0;
    $check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
    $directory=sys_get_temp_dir().'/oc_ocr_inspect_'.bin2hex(random_bytes(12));
    if (!mkdir($directory,0700)) throw new RuntimeException('Synthetic inspection directory unavailable.');
    $path=$directory.'/synthetic-image.bin'; $GLOBALS['inspectionOwnedFile']=$path;
    $image=imagecreatetruecolor(2,2); ob_start(); imagepng($image); $png=ob_get_clean(); ob_start(); imagejpeg($image); $jpg=ob_get_clean(); imagedestroy($image);
    $inspect=static function(string $bytes,string $name,int $limit=5_000_000,array $extra=[]) use ($path): array {
        file_put_contents($path,$bytes); clearstatcache(true,$path);
        return OroConnectIdentityInspectionTest\IdentityUploadService::inspect(array_replace(['error'=>UPLOAD_ERR_OK,'name'=>$name,'tmp_name'=>$path,'size'=>strlen($bytes),'type'=>'image/jpeg'],$extra),$limit);
    };
    try {
        foreach ([[$png,'synthetic.png','image/png'],[$jpg,'synthetic.jpg','image/jpeg']] as [$bytes,$name,$mime]) {
            $result=$inspect($bytes,$name);
            $check($result['bytes']===$bytes && $result['mime']===$mime,'actual content MIME and bytes retained for '.$mime);
        }
        foreach ([[$png,'wrong.jpg'],[$jpg,'wrong.png'],['not an image','fake.jpg'],[$jpg.'<?php echo 1; ?>','polyglot.jpg'],[$png,'../escape.png']] as [$bytes,$name]) {
            try { $inspect($bytes,$name); $check(false,'invalid content/name accepted'); }
            catch (IdentityUploadException $e) { $check($e->httpStatus===422,'invalid content/name is 422'); }
        }
        // Valid JPEG comment segments give exact decimal byte boundaries,
        // without increasing pixel allocation or using identity documents.
        $pad=static function(string $jpeg,int $target): string {
            $remaining=$target-strlen($jpeg); $comments='';
            while ($remaining>0) {
                $length=min(60004,$remaining);
                if ($remaining-$length>0 && $remaining-$length<4) $length-=4;
                if ($length<4) throw new LogicException('Invalid synthetic padding.');
                $comments.="\xff\xfe".pack('n',$length-2).str_repeat('x',$length-4); $remaining-=$length;
            }
            return substr($jpeg,0,2).$comments.substr($jpeg,2);
        };
        foreach ([1_000_000,4_000_000,5_000_000] as $bytes) {
            $jpeg=$pad($jpg,$bytes); $decoded=imagecreatefromstring($jpeg);
            $check($decoded!==false,'synthetic padded JPEG fully decodes at '.$bytes); imagedestroy($decoded);
            $result=$inspect($jpeg,'synthetic.jpg',$bytes===4_000_000?4_000_000:5_000_000);
            $check(strlen($result['bytes'])===$bytes,'exact application boundary accepted at '.$bytes);
        }
        foreach ([[4_000_001,4_000_000],[5_000_001,5_000_000]] as [$bytes,$limit]) {
            try { $inspect($pad($jpg,$bytes),'synthetic.jpg',$limit); $check(false,'oversized accepted'); }
            catch (IdentityUploadException $e) { $check($e->httpStatus===413,'actual oversized file rejected as 413'); }
        }
        foreach ([UPLOAD_ERR_PARTIAL=>422,UPLOAD_ERR_NO_FILE=>422,UPLOAD_ERR_NO_TMP_DIR=>503,UPLOAD_ERR_CANT_WRITE=>503] as $error=>$status) {
            try { $inspect($jpg,'synthetic.jpg',5_000_000,['error'=>$error]); $check(false,'failed upload accepted'); }
            catch (IdentityUploadException $e) { $check($e->httpStatus===$status,'upload failure status preserved'); }
        }
        echo "$checks database-free synthetic JPEG/PNG inspection checks passed. No HTTP upload, database or subprocess.\n";
    } finally { if (is_file($path)) unlink($path); rmdir($directory); unset($GLOBALS['inspectionOwnedFile']); }
}
