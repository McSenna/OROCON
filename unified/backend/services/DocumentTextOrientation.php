<?php
declare(strict_types=1);
require_once __DIR__.'/TesseractProcess.php';
final class DocumentTextOrientation
{
    public static function policy(array $p):void
    {
        if(array_keys($p)!==['min_confidence','required_rotate_degrees']||(!is_int($p['min_confidence'])&&!is_float($p['min_confidence']))
            ||!is_finite((float)$p['min_confidence'])||$p['min_confidence']<=0||$p['min_confidence']>100
            ||!in_array($p['required_rotate_degrees'],[0,90,180,270],true))throw new RuntimeException('INTAKE_TEXT_ORIENTATION_POLICY_REQUIRED');
    }
    public static function parse(string $stdout,array $p):array
    {
        self::policy($p);$out=['status'=>'unresolved','rotate_degrees'=>null,'confidence'=>null,'authenticity'=>'not_assessed'];
        if(strlen($stdout)>16384||preg_match_all('/^Rotate:\s*(0|90|180|270)\s*$/m',$stdout,$r)!==1
            ||preg_match_all('/^Orientation confidence:\s*([0-9]+(?:\.[0-9]+)?)\s*$/m',$stdout,$c)!==1)return $out;
        $confidence=(float)$c[1][0];if(!is_finite($confidence)||$confidence<0||$confidence>100)return $out;
        return array_replace($out,['status'=>$confidence<$p['min_confidence']?'unresolved':((int)$r[1][0]===$p['required_rotate_degrees']?'accepted':'retake_required'),
            'rotate_degrees'=>(int)$r[1][0],'confidence'=>$confidence]);
    }
    public static function assess(string $binary,string $image,float $deadline,array $p):array
    {
        self::policy($p);$r=TesseractProcess::run($binary,$image,false,min($deadline,microtime(true)+5),'osd');
        if($r['exit_code']!==0)return ['status'=>'unresolved','rotate_degrees'=>null,'confidence'=>null,'authenticity'=>'not_assessed'];
        return self::parse($r['stdout'],$p); // stderr and script/text never leave this boundary
    }
}
