<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/RegistrationIntakeOcr.php';
require_once __DIR__.'/../services/RegistrationIntakeAutofill.php';
$checks=0;$failures=[];
$check=function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
$deny=function(callable $fn,string $code)use($check):void{try{$fn();$check(false,$code);}catch(RegistrationIntakePersistenceException $e){$check($e->reason===$code,$code);$check($e->getMessage()===$code,'safe fixed error');}};
$eid=str_repeat('a',32);$now=new DateTimeImmutable('2026-11-29',new DateTimeZone('Asia/Manila'));
$base="TEST DATA - NOT AN ID\nSYNTHETIC NATIONAL ID - NOT AN ID\nFirst Name: ANA\nLast Name: SAMPLE\nDate of Birth: 1990-01-23\nPCN: 1234-5678-9012-3456\nAddress: SYNTHETIC STREET\n";
$parse=fn($text)=>RegistrationIntakeOcrParser::parse($text,'synthetic-national-front','national_id',$eid,'front',$now);
$good=$parse($base);
$check($good['fields']['id_number']['value']==='1234567890123456','grouped PCN normalization');
$check($good['fields']['full_name']['value']===null,'never concatenate missing full name');
$check($good['fields']['suffix']['quality']==='missing','missing optional suffix');
$check($good['fields']['first_name']['source']===['evidence_id'=>$eid,'side'=>'front','label'=>'First Name','line'=>3],'exact line label and evidence provenance');
$check($good['outcome']==='content_recognized','supported complete synthetic labels');
$check(!array_key_exists('confidence',$good) && !array_key_exists('raw_text',$good),'no raw or fake confidence');
foreach(['李','Ñ','José','A','Dela Cruz','O’Example','Á'] as $name) {
    $result=$parse(str_replace('ANA',$name,$base));
    $check($result['fields']['first_name']['value']===$name,'Unicode name preserved');
}
foreach([['1990-01-23','1990-01-23'],['23/01/1990','1990-01-23'],['01/23/1990','1990-01-23'],['2000-02-29','2000-02-29']] as [$raw,$expected])
    $check($parse(str_replace('1990-01-23',$raw,$base))['fields']['birthdate']['value']===$expected,'unambiguous date');
foreach(['01/02/1990','1990-02-30','1900-02-29','9999-01-01','00/12/1990','Jan-ish 1990','0000-01-01'] as $date) {
    $result=$parse(str_replace('1990-01-23',$date,$base));
    $check($result['fields']['birthdate']['value']===null && $result['fields']['birthdate']['quality']==='ambiguous','invalid or ambiguous date withheld');
    $check($result['outcome']==='review_required','uncertainty requires review');
}
foreach(['123456789012','12345678901234567','1234-5678-9012-345O','1234/5678/9012/3456'] as $number)
    $check($parse(str_replace('1234-5678-9012-3456',$number,$base))['fields']['id_number']['value']===null,'invalid or private PSN-length number not accepted');
$result=$parse($base."PCN: 9999-9999-9999-9999\n");
$check($result['fields']['id_number']['quality']==='ambiguous' && $result['fields']['id_number']['value']===null,'conflicting numbers no winning choice');
$result=$parse($base."First Name: OTHER\nDate of Birth: 1991-01-23\n");
$check($result['fields']['first_name']['value']===null && $result['fields']['birthdate']['value']===null,'conflicting names and dates withheld');
$check($parse($base."First Name: ANA\n")['fields']['first_name']['quality']==='observed','identical repeated label deterministic');
$check($parse($base."First Name: Ana\n")['fields']['first_name']['quality']==='observed','case-only comparison is not a semantic conflict');
$check($parse($base."First Name: Ana\n")['fields']['first_name']['value']==='ANA','case comparison preserves first observed spelling/source');
$check($parse(str_replace('First Name: ANA','First Name'."\n".'ANA',$base))['fields']['first_name']['value']==='ANA','bounded next line labeled value');
$check($parse(str_replace('First Name: ANA','First Name',$base))['fields']['first_name']['quality']==='missing','next label never consumed as value');
$check($parse(str_replace('ANA',str_repeat('A',101),$base))['fields']['first_name']['quality']==='ambiguous','name field length bound');
$check($parse(str_replace('SYNTHETIC STREET',str_repeat('A',2001),$base))['fields']['address']['quality']==='ambiguous','address bound');
$check($parse(str_replace('First Name: ANA','First Name:   ANA   EXAMPLE  ',$base))['fields']['first_name']['value']==='ANA EXAMPLE','explicit whitespace normalization');
foreach(['passport','NATIONAL_ID','national_id '] as $type)$deny(fn()=>RegistrationIntakeOcrParser::parse($base,'synthetic-national-front',$type,$eid,'front'),'INTAKE_OCR_PROFILE_UNSUPPORTED');
$deny(fn()=>RegistrationIntakeOcrParser::parse($base,'arbitrary-layout','national_id',$eid,'front'),'INTAKE_OCR_PROFILE_UNSUPPORTED');
$deny(fn()=>RegistrationIntakeOcrParser::parse($base,'synthetic-national-front','national_id',$eid,'back'),'INTAKE_OCR_PROFILE_UNSUPPORTED');
$deny(fn()=>$parse('unlabeled non-document text'),'INTAKE_OCR_TYPE_MISMATCH');
$deny(fn()=>$parse(str_replace('NATIONAL ID','POSTAL ID',$base)),'INTAKE_OCR_TYPE_MISMATCH');
foreach(["\xff",$base."\x00",str_repeat('X',1048577),str_repeat("\n",513),$base.str_repeat('X',4097)] as $bad)$deny(fn()=>$parse($bad),'INTAKE_OCR_OUTPUT_INVALID');
$postal=RegistrationIntakeOcrParser::parse("SYNTHETIC POSTAL ID - NOT AN ID\nFull Name: FICTIONAL EXAMPLE\nPRN: TEST123456\nDOB: 1990-01-23",'synthetic-postal-provisional','postal_id',$eid,'front',$now);
$check($postal['fields']['full_name']['value']==='FICTIONAL EXAMPLE' && $postal['fields']['first_name']['value']===null,'postal full name never split');
$check(in_array('postal_layout_provisional',$postal['issues'],true) && $postal['outcome']==='review_required','Postal always provisional');
$driver=RegistrationIntakeOcrParser::parse("SYNTHETIC DRIVER'S LICENSE - NOT AN ID\nFull Name: SAMPLE, ANA\nLicense Number: A01-23-456789",'synthetic-driver-front','drivers_license',$eid,'front',$now);
$check($driver['fields']['full_name']['value']==='SAMPLE, ANA' && $driver['fields']['last_name']['value']==='SAMPLE' && $driver['fields']['first_name']['value']==='ANA' && $driver['fields']['middle_name']['quality']==='missing','driver explicit comma splits only SURNAME, GIVEN (v18 policy); no guessing beyond it');
$check($driver['fields']['id_number']['value']==='A01-23-456789','driver identifier separators retained');
$compound=RegistrationIntakeOcrParser::parse("SYNTHETIC DRIVER'S LICENSE - NOT AN ID\nFull Name: SAMPLE, ANA MARIA REYES\nLicense Number: A01-23-456789",'synthetic-driver-front','drivers_license',$eid,'front',$now);
$check($compound['fields']['first_name']['value']===null&&$compound['fields']['middle_name']['value']===null&&$compound['fields']['last_name']['value']==='SAMPLE','compound given names require manual completion rather than guessing first/middle boundaries');
$check($parse($base)===$parse($base),'deterministic parse');
$dto=$good+['intake_id'=>str_repeat('b',32),'revision'=>1,'extraction_id'=>str_repeat('c',32),'evidence_id'=>$eid,'parser_version'=>RegistrationIntakeOcrParser::VERSION];
$autofill=RegistrationIntakeAutofill::prepare($dto);
$check($autofill['resident_confirmation_required']===true && $autofill['automatic_activation']===false && $autofill['authenticity_verified']===false,'autofill cannot approve');
$check(!isset($autofill['suggested_values']->email) && !isset($autofill['suggested_values']->password),'no invented credentials or contacts');
$dto['fields']['first_name']['quality']='ambiguous';$dto['fields']['first_name']['value']=null;
$check(!isset(RegistrationIntakeAutofill::prepare($dto)['suggested_values']->first_name),'ambiguous field never autofilled');
final class CNoConnectionPDO extends PDO {
    public function __construct(){}
    public function getAttribute(int $a):mixed{return match($a){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false};}
}
$disabled=new RegistrationIntakeOcr(new CNoConnectionPDO(),new RegistrationIntakePersistenceData([
 'field_version'=>'test','profile_version'=>'test','parser_version'=>RegistrationIntakeOcrParser::VERSION,
 'upload_notice'=>['version'=>'NOT-APPROVED','sha256'=>str_repeat('a',64)],'submission_notice'=>['version'=>'NOT-APPROVED','sha256'=>str_repeat('b',64)],
 'profiles'=>['synthetic-national-front'=>['id_type'=>'national_id','sides'=>['front']]]]));
$deny(fn()=>$disabled->extract([],new stdClass()),'INTAKE_OCR_DISABLED');
echo json_encode(['suite'=>'Group C pure parser/autofill/default-deny','checks'=>$checks,'failures'=>$failures,'real_tesseract'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
exit($failures===[]?0:1);
