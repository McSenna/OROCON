<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';

/** Trusted server composition, never a JSON body. Reuse B2 ownership/private
 * resolution and digest checks. No production implementation is enabled. */
interface RegistrationKycPortraitSource
{
    public function assertSyntheticDevelopment():void;
    public function authorizePortraitProcessing(int $userId,string $intakeId,int $revision):void;
    public function ownedSyntheticId(int $userId,string $intakeId,int $revision):array;
}

/** Actual GD crop, ONLY for explicitly fictional fixture layouts. A crop is not
 * face detection, document authentication, or approval of a genuine ID layout.
 * Input/output bytes stay private in memory; no filename, URL or client box. */
final class RegistrationKycPortrait
{
    public function __construct(private readonly ?RegistrationKycPortraitSource $source=null){}
    public function extract(int $userId,string $intakeId,int $revision):array
    {
        if($this->source===null)throw new RegistrationKycException('KYC_PORTRAIT_DISABLED',503);
        $this->source->assertSyntheticDevelopment();
        if($userId<1||!preg_match('/^[a-f0-9]{32}$/D',$intakeId)||$revision<1)
            throw new RegistrationKycException('KYC_PORTRAIT_CONTEXT',422);
        $this->source->authorizePortraitProcessing($userId,$intakeId,$revision);
        $e=$this->source->ownedSyntheticId($userId,$intakeId,$revision);
        if(($e['user_id']??null)!==$userId||($e['intake_id']??null)!==$intakeId
            ||($e['revision']??null)!==$revision||($e['synthetic_only']??null)!==true
            ||!is_string($e['evidence_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$e['evidence_id']))
            throw new RegistrationKycException('KYC_PORTRAIT_OWNERSHIP',404);
        // These describe OUR synthetic 800x500 canvases, never issued-card sides.
        $profiles=['synthetic-national-front'=>['national_id',[40,100,160,200]],
            'synthetic-driver-front'=>['drivers_license',[600,100,160,200]]];
        $profile=is_string($e['profile_id']??null)?($profiles[$e['profile_id']]??null):null;
        if($profile===null||($e['id_type']??null)!==$profile[0])
            throw new RegistrationKycException('KYC_PORTRAIT_PROFILE_UNSUPPORTED',503);
        $bytes=$e['bytes']??null;
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>4000000
            ||!is_string($e['sha256']??null)||!hash_equals($e['sha256'],hash('sha256',$bytes)))
            throw new RegistrationKycException('KYC_PORTRAIT_DIGEST',422);
        if(!function_exists('imagecreatefromstring')||!class_exists('finfo'))
            throw new RegistrationKycException('KYC_IMAGE_RUNTIME_UNAVAILABLE',503);
        $info=@getimagesizefromstring($bytes);
        if($info===false||$info[0]!==800||$info[1]!==500
            ||!in_array((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes),['image/png','image/jpeg'],true))
            throw new RegistrationKycException('KYC_PORTRAIT_IMAGE_INVALID',422);
        $image=@imagecreatefromstring($bytes);$crop=null;
        if($image===false)throw new RegistrationKycException('KYC_PORTRAIT_IMAGE_INVALID',422);
        try{
            [$x,$y,$w,$h]=$profile[1];$crop=imagecrop($image,['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]);
            if($crop===false)throw new RegistrationKycException('KYC_PORTRAIT_CROP_FAILED',503);
            ob_start();try{if(!imagepng($crop))throw new RuntimeException();$out=ob_get_contents();}finally{ob_end_clean();}
            if(!is_string($out)||$out==='')throw new RegistrationKycException('KYC_PORTRAIT_CROP_FAILED',503);
            return ['bytes'=>$out,'sha256'=>hash('sha256',$out),'mime'=>'image/png','width'=>$w,'height'=>$h,
                'source_evidence_id'=>$e['evidence_id'],'source_sha256'=>$e['sha256'],
                'profile_id'=>$e['profile_id'],'crop_box'=>[$x,$y,$w,$h],
                'synthetic_only'=>true,'face_detected'=>false,'authentic_document_layout_validated'=>false];
        }finally{imagedestroy($image);if($crop instanceof GdImage)imagedestroy($crop);}
    }
}
