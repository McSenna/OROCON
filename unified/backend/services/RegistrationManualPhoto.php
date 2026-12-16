<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationManualPhotoPolicy.php';
require_once __DIR__.'/RegistrationIntakeRepository.php';
require_once __DIR__.'/IdentityUploadService.php';
require_once __DIR__.'/IdentityRequestLimits.php';
require_once __DIR__.'/VerificationService.php';

/** One immutable ordinary face photograph per revision; no face-analysis code. */
final class RegistrationManualPhoto
{
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly RegistrationIntakeEvidenceAuthorization $gate,private readonly IdentityEvidenceCipher $cipher){}
    private static function fail(string $code,int $status=409):never
    {throw new RegistrationIntakePersistenceException($code,$status);}
    /** Distinct AAD domain while retaining the existing encrypted file/key service. */
    public static function binding(string $intake,int $revision):array
    {
        RegistrationIntakePersistenceData::hex($intake,32);
        if($revision<1||$revision>10)self::fail('MANUAL_PHOTO_REVISION_INVALID',422);
        return ['intake_id'=>substr(hash('sha256','oroconnect-manual-photo-v1:'.$intake),0,32),'revision'=>$revision,'side'=>'front'];
    }
    public static function applies(array $policy,array $revision):bool
    {
        $created=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',(string)($revision['created_at']??''),new DateTimeZone('UTC'));
        if(!$created)$created=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($revision['created_at']??''),new DateTimeZone('UTC'));
        if(!$created)self::fail('MANUAL_PHOTO_REVISION_TIME_REQUIRED',503);
        return $created->getTimestamp()>=$policy['effective_at'];
    }
    public function upload(array $scope,array $fields,array $files,array $server):array
    {
        $this->gate->assertBoundary($this->db);$policy=RegistrationManualPhotoPolicy::current();
        if($policy===null)self::fail('MANUAL_PHOTO_DISABLED',503);
        $keys=['intake_id','revision','request_id','capture_source','notice_version','notice_sha256','accepted'];
        if(array_diff(array_keys($fields),$keys)||array_diff($keys,array_keys($fields)))self::fail('MANUAL_PHOTO_FIELDS_INVALID',422);
        foreach(['intake_id','request_id']as $key)RegistrationIntakePersistenceData::hex($fields[$key],32);
        if(!is_string($fields['revision'])||!preg_match('/^(?:[1-9]|10)$/D',$fields['revision'])||$fields['capture_source']!=='camera'
            ||$fields['accepted']!=='true'||$fields['notice_version']!==$policy['notice_version']||$fields['notice_sha256']!==$policy['notice_sha256'])
            self::fail('MANUAL_PHOTO_CONSENT_REQUIRED',422);
        if(!is_string($server['CONTENT_LENGTH']??null)||!ctype_digit($server['CONTENT_LENGTH'])
            ||(int)$server['CONTENT_LENGTH']>IdentityRequestLimits::MAX_MULTIPART_BYTES
            ||IdentityRequestLimits::exceeded($server,(string)ini_get('post_max_size')))self::fail('MANUAL_PHOTO_TOO_LARGE',413);
        if(array_keys($files)!==['image']||!is_array($files['image']))self::fail('MANUAL_PHOTO_IMAGE_REQUIRED',422);
        $stored=null;$repo=new RegistrationIntakeRepository($this->db,$this->codec);
        try{
            $result=$repo->transaction(function()use($scope,$fields,$files,$policy,&$stored):array{
                $this->gate->assertBoundary($this->db);$i=(new RegistrationIntakeRepository($this->db,$this->codec))->owned($scope,$fields['intake_id']);
                $q=$this->db->prepare('SELECT *,draft_expires_at>UTC_TIMESTAMP(6) AS usable FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');$q->execute([$i['id'],(int)$fields['revision']]);$r=$q->fetch(PDO::FETCH_ASSOC);
                if(!$r||!$r['usable']||$r['sealed_at']!==null||(int)$i['current_revision']!==(int)$fields['revision']||!in_array($i['workflow_state'],['draft','needs_input'],true))self::fail('MANUAL_PHOTO_DRAFT_REQUIRED');
                if(!self::applies($policy,$r))self::fail('MANUAL_PHOTO_POLICY_NOT_APPLICABLE');
                $this->gate->authorize($this->db,$scope,$i,$r,'upload');
                $q=$this->db->prepare("SELECT id FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='review' LIMIT 1 FOR UPDATE");$q->execute([$i['id'],$r['revision']]);
                if($q->fetchColumn()!==false)self::fail('MANUAL_PHOTO_REVIEW_ALREADY_STARTED');
                $q=$this->db->prepare('SELECT id FROM registration_intake_manual_photos WHERE revision_id=? FOR UPDATE');$q->execute([$r['id']]);if($q->fetchColumn()!==false)self::fail('MANUAL_PHOTO_ALREADY_PRESENT');
                $image=IdentityUploadService::inspect($files['image'],4000000,false);
                if(($files['image']['type']??null)!==$image['mime'])self::fail('MANUAL_PHOTO_MIME_MISMATCH',422);
                $this->gate->authorizeContent($image['hash']);
                $stored=IdentityUploadService::store($image,'id_verify',$this->cipher,self::binding($fields['intake_id'],(int)$r['revision']));
                $id=bin2hex(random_bytes(16));$q=$this->db->prepare("INSERT INTO registration_intake_manual_photos(public_id,revision_id,storage_reference,mime,byte_count,content_sha256,notice_version,notice_sha256,capture_source,created_at) VALUES(?,?,?,?,?,UNHEX(?),?,UNHEX(?),'camera',UTC_TIMESTAMP(6))");
                $q->execute([$id,$r['id'],$stored->reference,$image['mime'],strlen($image['bytes']),$image['hash'],$policy['notice_version'],$policy['notice_sha256']]);
                $result=['photo_id'=>$id,'intake_id'=>$fields['intake_id'],'revision'=>(int)$r['revision'],'content_sha256'=>$image['hash'],'manual_review_only'=>true,'automated_processing'=>false];
                // Guest ownership is already locked above. Record the guest
                // operation without inventing an administrator actor account.
                $q=$this->db->prepare("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,'manual_photo_upload',UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),'manual_photo_stored',?)");
                $q->execute([$i['id'],$r['revision'],hash('sha256',$fields['request_id']),hash('sha256',$image['hash'].':'.$policy['notice_sha256']),RegistrationIntakePersistenceData::json($result)]);
                return $result;
            });$stored->retain();return $result;
        }catch(Throwable $e){
            if($stored!==null){if($e instanceof RegistrationIntakePersistenceException&&$e->reason==='RECONCILIATION_REQUIRED')$stored->retain();elseif(!$stored->discard())self::fail('RECONCILIATION_REQUIRED',503);}
            throw $e;
        }
    }
    /** Called under the existing locked revision in review, OTP, submit and staff approval. */
    public static function snapshot(PDO $db,array $revision,string $intake,bool $required=true):?array
    {
        $p=RegistrationManualPhotoPolicy::current();if($p===null||!self::applies($p,$revision))return null;
        if(!$db->inTransaction())throw new LogicException('MANUAL_PHOTO_TRANSACTION_REQUIRED');
        $q=$db->prepare('SELECT * FROM registration_intake_manual_photos WHERE revision_id=? FOR UPDATE');$q->execute([$revision['id']]);$photo=$q->fetch(PDO::FETCH_ASSOC);
        if(!$photo){if($required)self::fail('MANUAL_PHOTO_REQUIRED');return null;}
        if(!$required&&$photo['retention_state']==='purged')return ['photo_id'=>$photo['public_id'],'manual_review_only'=>true,'retention_state'=>'purged'];
        self::bytes($photo,$intake,(int)$revision['revision']);
        if($photo['notice_version']!==$p['notice_version']||!hash_equals(bin2hex($photo['notice_sha256']),$p['notice_sha256']))self::fail('MANUAL_PHOTO_NOTICE_CHANGED');
        return ['photo_id'=>$photo['public_id'],'content_sha256'=>bin2hex($photo['content_sha256']),'notice_sha256'=>bin2hex($photo['notice_sha256']),'manual_review_only'=>true];
    }
    public static function bytes(array $photo,string $intake,int $revision):string
    {
        if(!in_array($photo['retention_state']??null,['retained','held'],true))self::fail('MANUAL_PHOTO_NOT_RETAINED');
        $binding=self::binding($intake,$revision);
        require_once __DIR__.'/RegistrationRecoveryRuntime.php';
        RegistrationRecoveryRuntime::assertReadable($photo,$binding);
        $bytes=IdentityUploadService::readEncrypted($photo['storage_reference'],UnifiedDevelopment::identityCipher(),$binding);
        if(strlen($bytes)!==(int)$photo['byte_count']||!hash_equals(bin2hex($photo['content_sha256']),hash('sha256',$bytes))||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$photo['mime'])self::fail('MANUAL_PHOTO_CONTENT_CHANGED',503);
        return $bytes;
    }
}
