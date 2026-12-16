<?php
/** Fixed-code decoder subprocess: no uploaded path, shell or network access. */
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
set_error_handler(static function(): never { throw new RuntimeException('Invalid image data.'); });
try {
    // Exit 3 means a missing decoder dependency; exit 2 is invalid image data.
    if (!function_exists('imagecreatefromstring') || !function_exists('imagedestroy')) exit(3);
    $bytes=stream_get_contents(STDIN,5242881);
    if ($bytes==='' || strlen($bytes)>5242880) exit(2);
    if (($argv[1]??'')==='--document-quality') {
        require_once __DIR__.'/DocumentImageQuality.php';
        if(!is_string($argv[2]??null)||strlen($argv[2])>8192)exit(2);
        $policy=json_decode(base64_decode($argv[2],true),true,4,JSON_THROW_ON_ERROR);
        fwrite(STDOUT,json_encode(DocumentImageQuality::measure($bytes,$policy),JSON_THROW_ON_ERROR));exit(0);
    }
    $info=getimagesizefromstring($bytes);
    $original=in_array($argv[1]??'',['--identity-original','--profile-original'],true);
    $allowed=($argv[1]??'')==='--profile-original'?[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP]:[IMAGETYPE_JPEG,IMAGETYPE_PNG];
    if (!$info || !in_array($info[2],$allowed,true) || $info[0]<1 || $info[1]<1 || $info[0]>8000 || $info[1]>8000 || $info[0]*$info[1]>20000000) exit(2);
    // Decoders can recover truncated JPEGs; insist on the real terminal marker too.
    if ($info[2]===IMAGETYPE_JPEG && !str_ends_with($bytes,"\xff\xd9")) exit(2);
    if ($info[2]===IMAGETYPE_PNG && !str_ends_with($bytes,"\0\0\0\0IEND\xaeB`\x82")) exit(2);
    if ($info[2]===IMAGETYPE_WEBP && (substr($bytes,0,4)!=='RIFF' || substr($bytes,8,4)!=='WEBP' || (unpack('V',substr($bytes,4,4))[1]??0)+8!==strlen($bytes))) exit(2);
    $image=imagecreatefromstring($bytes);
    if (!$image) exit(2);
    if ($original) { imagedestroy($image); fwrite(STDOUT,$bytes); exit(0); }
    ob_start();
    if ($info[2]===IMAGETYPE_PNG) { imagealphablending($image,false); imagesavealpha($image,true); $ok=imagepng($image,null,6); }
    else $ok=imagejpeg($image,null,90);
    $normalized=ob_get_clean(); imagedestroy($image);
    if (!$ok || $normalized==='' || strlen($normalized)>5242880) exit(2);
    fwrite(STDOUT,$normalized);
} catch (Throwable $e) { exit(2); }
