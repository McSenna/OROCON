<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationManualReview.php';
require_once __DIR__.'/../integration/Authorization.php';

/** Explicit fictional localhost composition. No production/default activation. */
final class BasicRegistrationLocalRuntime implements BasicRegistrationReviewAuthority
{
    public function __construct(private readonly array $configuration){}
    public function capabilities():BasicRegistrationCapabilities
    {
        $c=$this->configuration;
        $demo=($c['localhost_demo']??null)===true;
        if($demo){require_once __DIR__.'/../config/LocalhostDemo.php';LocalhostDemo::validate($c);}
        if(($c['environment']??null)!=='isolated-development'||($c['production_enabled']??null)!==false||($c['provider_dispatch_enabled']??null)!==false||($c['mail_transport']??null)!=='fake'||($c['db_host']??null)!=='127.0.0.1'||(!$demo&&($c['db_port']??null)!==33975)||!is_array($c['basic_registration']??null))throw new RegistrationIntakePersistenceException('BASIC_LOCAL_ONLY_POLICY_REQUIRED',503);
        return new BasicRegistrationCapabilities($c['basic_registration'],true);
    }
    public function assertBoundary(PDO $db):void
    {
        $this->capabilities()->assertCurrent();Module01AProfile::verify($db);
        if(Module01AProfile::config()!==$this->configuration)throw new RegistrationIntakePersistenceException('BASIC_LOCAL_POLICY_CHANGED',503);
        require_once __DIR__.'/RegistrationMailAcceptance.php';$mailbox=RegistrationMailAcceptance::historicalMailboxHash($this->configuration);
        $foreign=($this->configuration['localhost_demo']??null)===true
            ?(int)$db->query("SELECT COUNT(*) FROM users WHERE LOWER(email) NOT LIKE '%@fixture.invalid' AND LOWER(email) NOT LIKE '%@gmail.com'")->fetchColumn()
            :RegistrationMailAcceptance::foreignUserCount($db,$mailbox);
        if($foreign!==0)throw new RegistrationIntakePersistenceException('BASIC_FICTIONAL_DATABASE_REQUIRED',503);
    }
    public function authorizeReviewer(PDO $db,int $actor):void
    {
        $this->assertBoundary($db);$this->capabilities()->assertReviewer($actor);
        if(!in_array($actor,$this->configuration['synthetic_reviewer_ids']??[],true))throw new RegistrationIntakePersistenceException('BASIC_REVIEW_FORBIDDEN',403);
    }
    public function verifyEvidence(PDO $db,array $intake,array $revision):void
    {
        $this->assertBoundary($db);$gate=new Module01AAuthorization();$codec=$gate->codec();$profile=$codec->profile($revision['profile_id'],$revision['id_type']);
        $gate->authorize($db,['user_id'=>(int)$intake['user_id']],$intake,$revision,'read');
        $receipt=json_decode($revision['submission_consent_json'],true,16,JSON_THROW_ON_ERROR);$notice=$gate->notices()['registration_submission'];
        if(($receipt['purpose']??null)!=='registration_submission'||($receipt['affirmative_action']??null)!==true||($receipt['revision']??null)!==(int)$intake['current_revision']||($receipt['notice_sha256']??null)!==$notice['sha256']||($receipt['notice_version']??null)!==$notice['version'])throw new RegistrationIntakePersistenceException('BASIC_SUBMISSION_CONSENT_REQUIRED');
        $q=$db->prepare('SELECT * FROM registration_intake_evidence WHERE revision_id=? ORDER BY side FOR UPDATE');$q->execute([$revision['id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$sides=array_column($rows,'side');$required=$profile['sides'];sort($sides);sort($required);
        if($sides!==$required)throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_INCOMPLETE');
        $set=$summary=[];$cipher=UnifiedDevelopment::identityCipher();
        foreach($rows as $e){
            if($e['retention_state']!=='retained'||$e['processed_at']===null||$e['recognized_type']!==$revision['id_type']||$e['parser_version']!==$revision['parser_version'])throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_NOT_CURRENT');
            $gate->authorizeContent(bin2hex($e['content_sha256']));
            IdentityUploadService::verifiedEvidence($e,['intake_id'=>$intake['public_id'],'revision'=>(int)$intake['current_revision'],'side'=>$e['side']],$cipher);
            $set[]=[$e['public_id'],$e['side'],bin2hex($e['content_sha256'])];
            $summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
        }
        if(!hash_equals(bin2hex($revision['evidence_set_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($set)))||!hash_equals(bin2hex($revision['extraction_result_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($summary))))throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_SNAPSHOT_CHANGED');
    }
    public function service(PDO $db):BasicRegistrationManualReview
    {$this->assertBoundary($db);return new BasicRegistrationManualReview($db,(new Module01AAuthorization())->codec(),$this);}
    /** Explicit authorized viewing; authenticated plaintext never becomes a public file. */
    public function evidence(PDO $db,int $actor,string $id,string $evidence):array
    {
        RegistrationIntakePersistenceData::hex($id,32);RegistrationIntakePersistenceData::hex($evidence,32);
        $this->authorizeReviewer($db,$actor);
        return (new RegistrationIntakeRepository($db,(new Module01AAuthorization())->codec()))->transaction(function()use($db,$actor,$id,$evidence):array{
            $this->authorizeReviewer($db,$actor);
            $q=$db->prepare("SELECT role,verification_status FROM users WHERE id=? FOR UPDATE");$q->execute([$actor]);$a=$q->fetch(PDO::FETCH_ASSOC);
            if(!$a||$a['role']!=='admin'||$a['verification_status']!=='verified')throw new RegistrationIntakePersistenceException('BASIC_REVIEW_FORBIDDEN',403);
            $q=$db->prepare('SELECT * FROM registration_intakes WHERE public_id=? AND user_id IS NOT NULL FOR UPDATE');$q->execute([$id]);$i=$q->fetch(PDO::FETCH_ASSOC);
            if(!$i||(int)$i['user_id']===$actor)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
            $q=$db->prepare('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? AND sealed_at IS NOT NULL');$q->execute([$i['id'],$i['current_revision']]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new RegistrationIntakePersistenceException('BASIC_REVIEW_SEALED_SNAPSHOT_REQUIRED',409);
            $this->verifyEvidence($db,$i,$r);
            $q=$db->prepare('SELECT * FROM registration_intake_evidence WHERE revision_id=? AND public_id=?');$q->execute([$r['id'],$evidence]);$e=$q->fetch(PDO::FETCH_ASSOC);
            if(!$e)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
            $bytes=IdentityUploadService::verifiedEvidence($e,['intake_id'=>$id,'revision'=>(int)$i['current_revision'],'side'=>$e['side']],UnifiedDevelopment::identityCipher());
            VerificationService::auditLogStrict($db,'basic_registration_evidence_viewed',$actor,(int)$i['user_id'],['intake_id'=>$id,'revision'=>(int)$i['current_revision'],'side'=>$e['side']]);
            return ['bytes'=>$bytes,'mime'=>$e['mime']];
        });
    }
}
