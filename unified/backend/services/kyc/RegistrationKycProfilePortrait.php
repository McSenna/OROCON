<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycProvider.php';

interface RegistrationKycDocumentSource
{
    /** Must check current auth/ownership/revision, D04 purpose authorization, real
     * processing approval and private B2 reference. Never a client path or box. */
    public function ownedDocument(int $userId,string $intakeId,int $revision):array;
}

/** Controlled profile registry. EMPTY by default: no government layout invented.
 * Real profile acceptance needs explicit issued variant, approved validation report,
 * portrait region/orientation and calibrated quality policy. OCR alone isn't enough.
 */
final class RegistrationKycProfilePortrait
{
    public function __construct(private readonly array $profiles=[],private readonly ?RegistrationKycDocumentSource $source=null,
        private readonly ?RegistrationKycProvider $detector=null){}
    public function extract(int $userId,string $intakeId,int $revision):array
    {
        if($this->source===null||$this->detector===null)throw new RegistrationKycException('KYC_PORTRAIT_DISABLED',503);
        if($userId<1||!preg_match('/^[a-f0-9]{32}$/D',$intakeId)||$revision<1)throw new RegistrationKycException('KYC_PORTRAIT_CONTEXT',422);
        $e=$this->source->ownedDocument($userId,$intakeId,$revision);
        if(($e['user_id']??null)!==$userId||($e['intake_id']??null)!==$intakeId||($e['revision']??null)!==$revision)
            throw new RegistrationKycException('KYC_PORTRAIT_OWNERSHIP',404);
        $p=is_string($e['profile_id']??null)?($this->profiles[$e['profile_id']]??null):null;
        if(!is_array($p)||($p['id_type']??null)!==($e['id_type']??null)
            ||!in_array($p['id_type']??null,['national_id','postal_id','drivers_license'],true)
            ||!in_array($p['side']??null,['front','back'],true)||($e['side']??null)!==$p['side']
            ||($p['layout_approved']??null)!==true||($p['quality_calibrated']??null)!==true
            ||!is_string($p['validation_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['validation_sha256'])
            ||($p['synthetic_only']??null)!==($e['synthetic_only']??null)||!is_bool($e['synthetic_only']??null))
            throw new RegistrationKycException('KYC_PORTRAIT_PROFILE_UNSUPPORTED',503);
        if(!$e['synthetic_only']&&!$this->detector instanceof AwsRekognitionKycProvider)
            throw new RegistrationKycException('KYC_GENUINE_ADAPTER_REQUIRED',503);
        $bytes=$e['bytes']??null;
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>4000000||!is_string($e['sha256']??null)
            ||!hash_equals($e['sha256'],hash('sha256',$bytes))||($e['normalization']??null)!=='server_upright_v1')
            throw new RegistrationKycException('KYC_PORTRAIT_DIGEST',422);
        if(!function_exists('imagecreatefromstring')||!class_exists('finfo'))throw new RegistrationKycException('KYC_IMAGE_RUNTIME_UNAVAILABLE',503);
        $i=@getimagesizefromstring($bytes);
        if(!$i||$i[0]<1||$i[1]<1||$i[0]>2400||$i[1]>2400||!in_array((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),['image/png','image/jpeg'],true))
            throw new RegistrationKycException('KYC_PORTRAIT_IMAGE_INVALID',422);
        foreach(['min_width','min_height','min_portrait_width','min_portrait_height','ratio_min','ratio_max','brightness_min','brightness_max','edge_energy_min'] as $key)
            if((!is_int($p[$key]??null)&&!is_float($p[$key]??null))||!is_finite((float)$p[$key])||$p[$key]<0)throw new RegistrationKycException('KYC_PROFILE_QUALITY_UNCONFIGURED',503);
        if($p['min_width']<1||$p['min_height']<1||$p['min_portrait_width']<1||$p['min_portrait_height']<1||$p['ratio_min']<=0||$p['ratio_min']>$p['ratio_max']
            ||$p['brightness_min']>$p['brightness_max']||$p['brightness_max']>255)throw new RegistrationKycException('KYC_PROFILE_QUALITY_UNCONFIGURED',503);
        if($i[0]<$p['min_width']||$i[1]<$p['min_height']||$i[0]/$i[1]<$p['ratio_min']||$i[0]/$i[1]>$p['ratio_max'])
            throw new RegistrationKycException('KYC_DOCUMENT_ORIENTATION_OR_SIZE',422);
        $region=self::box($p['portrait_region']??null);$image=@imagecreatefromstring($bytes);$crop=null;
        if(!$image)throw new RegistrationKycException('KYC_PORTRAIT_IMAGE_INVALID',422);
        try{
            $faces=$this->detector->faces($bytes)['FaceDetails']??null;
            if(!is_array($faces)||count($faces)!==1)throw new RegistrationKycException('KYC_SINGLE_FACE_REQUIRED');
            $b=self::box($faces[0]['BoundingBox']??null);
            if($b['Left']<$region['Left']||$b['Top']<$region['Top']
                ||$b['Left']+$b['Width']>$region['Left']+$region['Width']||$b['Top']+$b['Height']>$region['Top']+$region['Height'])
                throw new RegistrationKycException('KYC_PORTRAIT_OUTSIDE_APPROVED_REGION');
            $x=(int)floor($b['Left']*$i[0]);$y=(int)floor($b['Top']*$i[1]);$w=(int)ceil($b['Width']*$i[0]);$h=(int)ceil($b['Height']*$i[1]);
            if($x+$w>$i[0]||$y+$h>$i[1]||$w<$p['min_portrait_width']||$h<$p['min_portrait_height'])throw new RegistrationKycException('KYC_PORTRAIT_CROP_INVALID');
            $crop=imagecrop($image,['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]);if(!$crop)throw new RegistrationKycException('KYC_PORTRAIT_CROP_INVALID');
            $quality=self::quality($crop);
            if($quality['brightness']<$p['brightness_min']||$quality['brightness']>$p['brightness_max']||$quality['edge_energy']<$p['edge_energy_min'])
                throw new RegistrationKycException('KYC_PORTRAIT_QUALITY_UNCERTAIN');
            ob_start();try{imagepng($crop);$out=ob_get_contents();}finally{ob_end_clean();}
            return ['bytes'=>$out,'sha256'=>hash('sha256',$out),'source_evidence_id'=>$e['evidence_id'],
                'source_sha256'=>$e['original_sha256']??$e['sha256'],'profile_id'=>$e['profile_id'],'profile_validation_sha256'=>$p['validation_sha256'],
                'width'=>$w,'height'=>$h,'mime'=>'image/png','crop_box'=>[$x,$y,$w,$h],'quality'=>$quality,
                'synthetic_only'=>$e['synthetic_only'],'document_authenticity_verified'=>false];
        }finally{imagedestroy($image);if($crop instanceof GdImage)imagedestroy($crop);}
    }
    private static function box(mixed $b):array
    {
        if(!is_array($b)||count($b)!==4||array_diff(array_keys($b),['Left','Top','Width','Height'])!==[])throw new RegistrationKycException('KYC_PORTRAIT_BOX_INVALID');
        foreach($b as $v)if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>1)throw new RegistrationKycException('KYC_PORTRAIT_BOX_INVALID');
        if($b['Width']<=0||$b['Height']<=0||$b['Left']+$b['Width']>1||$b['Top']+$b['Height']>1)throw new RegistrationKycException('KYC_PORTRAIT_BOX_INVALID');return $b;
    }
    /** Real bounded pixel metrics. Edge energy is NOT a universal blur score or PAD. */
    private static function quality(GdImage $image):array
    {
        $small=imagescale($image,64,64);if(!$small)throw new RegistrationKycException('KYC_PORTRAIT_QUALITY_UNCERTAIN');
        try{$sum=0.0;$energy=0.0;$prior=[];
            for($y=0;$y<64;$y++){ $line=[];for($x=0;$x<64;$x++){$c=imagecolorsforindex($small,imagecolorat($small,$x,$y));$v=.299*$c['red']+.587*$c['green']+.114*$c['blue'];$sum+=$v;$line[]=$v;
                if($x)$energy+=abs($v-$line[$x-1]);if($y)$energy+=abs($v-$prior[$x]);}$prior=$line;}
            return ['brightness'=>$sum/4096,'edge_energy'=>$energy/8064];
        }finally{imagedestroy($small);}
    }
}
