<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../services/IdentityUploadService.php';
class IdentityShortWrite extends IdentityUploadService {
    private static int $calls=0;
    protected static function writeChunk($handle,string $bytes): int|false {
        return self::$calls++===0?fwrite($handle,substr($bytes,0,10)):0;
    }
}
$base=sys_get_temp_dir() . '/oc5d_image_' . bin2hex(random_bytes(12)); $prior=getenv('OROCONNECT_TEST_UPLOAD_ROOT');
$owned=[]; $checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) { throw new RuntimeException('Image storage assertion failed: ' . $label); } $checks++; };
$image=imagecreatetruecolor(2,2); ob_start(); imagepng($image); $png=ob_get_clean(); imagedestroy($image);
try {
    mkdir($base,0700); file_put_contents($base . '/.htaccess','Require all denied'); putenv('OROCONNECT_TEST_UPLOAD_ROOT=' . $base);
    $before=glob($base . '/face_verify/*')?:[]; $failed=false;
    try { IdentityShortWrite::store(['bytes'=>$png,'extension'=>'png'],'face_verify'); }
    catch (IdentityUploadException $e) { $failed=$e->httpStatus===503; }
    $check($failed && (glob($base . '/face_verify/*')?:[])===$before,'short write deletes precisely its partial owned file');
    file_put_contents($base . '/id_verify','Synthetic storage obstruction');
    $failed=false; try { IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'id_verify'); }
    catch (IdentityUploadException $e) { $failed=$e->httpStatus===503; }
    $check($failed && file_get_contents($base . '/id_verify')==='Synthetic storage obstruction','directory/storage failure preserves existing unrelated file');
    $first=IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'profile_photos'); $owned[]=$first;
    $full=IdentityUploadService::resolve($first->reference,'profile_photos')['path'];
    $check(file_get_contents($full)===$png,'original bytes preserved by complete decoder');
    foreach ([substr($png,0,-10),'not an image','<?php echo 1; ?>',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')] as $bad) {
        $failed=false; try { $new=IdentityUploadService::store(['bytes'=>$bad,'extension'=>'png'],'profile_photos'); $owned[]=$new; }
        catch (IdentityUploadException $e) { $failed=$e->httpStatus===422; }
        $check($failed && is_file($full),'malformed/unsupported files rejected without historical changes');
    }
    // Test the per-edge and aggregate budgets separately, with valid header CRC.
    foreach ([[8001,1],[5000,5000]] as [$w,$h]) {
        $bomb=substr_replace($png,pack('NN',$w,$h),16,8); $bomb=substr_replace($bomb,pack('N',crc32(substr($bomb,12,17))),29,4);
        $failed=false; try { $new=IdentityUploadService::store(['bytes'=>$bomb,'extension'=>'png'],'profile_photos'); $owned[]=$new; }
        catch (IdentityUploadException $e) { $failed=true; }
        $check($failed,'approved dimension budget enforced before allocation');
    }
    foreach (['uploads/profile_photos_suffix/a.png','uploads/profile_photos/../face_verify/a.png','uploads/profile_photos/a.php','../a.png'] as $reference) {
        $check(IdentityUploadService::resolve($reference,'profile_photos')===null,'canonical directory boundary enforced');
    }
    $check(is_file($full),'prior file remains after all failures');
    echo "$checks isolated image decoder/path/write-failure checks passed.\n";
} finally {
    foreach ($owned as $image) { $image->discard(); }
    putenv($prior===false?'OROCONNECT_TEST_UPLOAD_ROOT':'OROCONNECT_TEST_UPLOAD_ROOT=' . $prior);
    if (is_dir($base)) {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) { $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); } rmdir($base);
    }
}
