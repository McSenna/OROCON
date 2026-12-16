<?php
declare(strict_types=1);
/** Bounded upright normalization of already validated owned JPEG/PNG. No layout,
 * authenticity or biometric claim. Ambiguous/malformed EXIF is rejected.
 */
final class RegistrationDocumentImage
{
    public static function upright(#[SensitiveParameter]string $bytes):string
    {
        if(strlen($bytes)<1||strlen($bytes)>4000000||!function_exists('imagecreatefromstring'))throw new RuntimeException('ID_IMAGE_RUNTIME_OR_SIZE');
        $size=@getimagesizefromstring($bytes);
        if(!$size||$size[0]<1||$size[1]<1||$size[0]>2400||$size[1]>2400||!in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true))throw new RuntimeException('ID_IMAGE_DIMENSIONS');
        $orientation=$size[2]===IMAGETYPE_JPEG?self::orientation($bytes):1;
        $image=@imagecreatefromstring($bytes);if(!$image)throw new RuntimeException('ID_IMAGE_INVALID');
        try{
            if(in_array($orientation,[2,4,5,7],true)&&!imageflip($image,IMG_FLIP_HORIZONTAL))throw new RuntimeException('ID_IMAGE_ORIENTATION');
            $angle=match($orientation){3,4=>180,5,8=>90,6,7=>-90,default=>0};
            if($angle){$rotated=imagerotate($image,$angle,0);if(!$rotated)throw new RuntimeException('ID_IMAGE_ORIENTATION');imagedestroy($image);$image=$rotated;}
            ob_start();try{if(!imagepng($image))throw new RuntimeException('ID_IMAGE_NORMALIZATION');$out=ob_get_contents();}finally{ob_end_clean();}
            if(!is_string($out)||strlen($out)>4000000)throw new RuntimeException('ID_IMAGE_NORMALIZATION_LIMIT');return $out;
        }finally{imagedestroy($image);}
    }
    public static function orientation(string $bytes):int
    {
        if(!str_starts_with($bytes,"\xff\xd8"))throw new RuntimeException('ID_IMAGE_INVALID');$offset=2;$found=null;$length=strlen($bytes);
        for($segments=0;$offset+4<=$length&&$segments<512;$segments++){
            if(ord($bytes[$offset])!==255)throw new RuntimeException('ID_EXIF_INVALID');
            while($offset<$length&&ord($bytes[$offset])===255)$offset++;
            if($offset>=$length)throw new RuntimeException('ID_EXIF_INVALID');$marker=ord($bytes[$offset++]);
            if(in_array($marker,[0xda,0xd9],true))break;
            if(in_array($marker,[0x01,0xd8],true)||($marker>=0xd0&&$marker<=0xd7))continue;
            if($offset+2>$length)throw new RuntimeException('ID_EXIF_INVALID');$n=unpack('n',substr($bytes,$offset,2))[1];
            if($n<2||$offset+$n>$length)throw new RuntimeException('ID_EXIF_INVALID');$data=substr($bytes,$offset+2,$n-2);$offset+=$n;
            if($marker!==0xe1||!str_starts_with($data,"Exif\0\0"))continue;
            $t=substr($data,6);$little=str_starts_with($t,'II');
            if(strlen($t)<8||(!$little&&!str_starts_with($t,'MM')))throw new RuntimeException('ID_EXIF_INVALID');
            $read=static function(int $o,int $size)use($t,$little):int{if($o<0||$o+$size>strlen($t))throw new RuntimeException('ID_EXIF_INVALID');return unpack($size===2?($little?'v':'n'):($little?'V':'N'),substr($t,$o,$size))[1];};
            if($read(2,2)!==42)throw new RuntimeException('ID_EXIF_INVALID');$ifd=$read(4,4);$count=$read($ifd,2);
            if($count>256)throw new RuntimeException('ID_EXIF_INVALID');
            for($i=0;$i<$count;$i++){$at=$ifd+2+12*$i;$tag=$read($at,2);
                if($at+12>strlen($t))throw new RuntimeException('ID_EXIF_INVALID');if($tag!==0x0112)continue;
                if($read($at+2,2)!==3||$read($at+4,4)!==1||$found!==null)throw new RuntimeException('ID_EXIF_INVALID');
                $found=$read($at+8,2);if($found<1||$found>8)throw new RuntimeException('ID_EXIF_INVALID');
            }
        }
        return $found??1;
    }
}
