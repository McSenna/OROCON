<?php
declare(strict_types=1);
require_once __DIR__.'/../services/RegistrationIntakeAutofill.php';
final class RegistrationIntakeDFixture
{
    public static function notices():array
    {
        $result=[];
        foreach(['upload_ocr','registration_submission'] as $purpose) {
            $body='SYNTHETIC DEVELOPMENT FIXTURE ONLY. Not an approved privacy notice. Fictional information only. Purpose: '.$purpose.'. No production permission or submission is enabled.';
            $result[$purpose]=['version'=>'synthetic-d-'.$purpose.'-v1','sha256'=>hash('sha256',$body),'body'=>$body];
        }
        return $result;
    }
    public static function codec(bool $postal=false):RegistrationIntakePersistenceData
    {
        $n=self::notices();
        return new RegistrationIntakePersistenceData(['field_version'=>'synthetic-field-v1','profile_version'=>'synthetic-profile-v1','parser_version'=>RegistrationIntakeOcrParser::VERSION,
            'upload_notice'=>['version'=>$n['upload_ocr']['version'],'sha256'=>$n['upload_ocr']['sha256']],
            'submission_notice'=>['version'=>$n['registration_submission']['version'],'sha256'=>$n['registration_submission']['sha256']],
            'profiles'=>['synthetic-national-front'=>['id_type'=>'national_id','sides'=>['front']],
                'synthetic-driver-front'=>['id_type'=>'drivers_license','sides'=>['front']]]
                +($postal?['synthetic-postal-provisional'=>['id_type'=>'postal_id','sides'=>['front']]]:[])]);
    }
    public static function ack(string $purpose):stdClass
    {$n=self::notices()[$purpose];return (object)['notice_version'=>$n['version'],'notice_sha256'=>$n['sha256'],'accepted'=>true];}
    public static function text():string
    {return "TEST DATA - NOT AN ID\nSYNTHETIC NATIONAL ID - NOT AN ID\nFirst Name: ANA\nLast Name: SAMPLE\nDate of Birth: 1990-01-23\nPCN: 1234-5678-9012-3456\nAddress: SYNTHETIC STREET\n";}
    public static function data():array
    {
        $eid=str_repeat('b',32);
        $p=RegistrationIntakeOcrParser::parse(self::text(),'synthetic-national-front','national_id',$eid,'front',new DateTimeImmutable('2026-11-29'));
        $p04=['intake_id'=>str_repeat('a',32),'revision'=>1,'extraction_id'=>str_repeat('c',32),'evidence_id'=>$eid,'side'=>'front','outcome'=>$p['outcome'],'recognized_type'=>'national_id','authenticity_verified'=>false,
            'fields'=>$p['fields'],'completeness'=>['label'=>$p['completeness_label'],'method'=>'field_completeness_v1','calibrated'=>false,'engine_confidence'=>null],
            'issues'=>$p['issues'],'parser_version'=>RegistrationIntakeOcrParser::VERSION,'processing_time_ms'=>1,'state'=>'draft'];
        return ['autofill'=>RegistrationIntakeAutofill::prepare($p04),'notices'=>self::notices()];
    }
}
if(PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__ && ($argv[1]??'')==='export')echo json_encode(RegistrationIntakeDFixture::data(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
