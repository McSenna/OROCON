<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../services/RegistrationNameInput.php';
require_once __DIR__.'/../services/RegistrationMasterlistLock.php';

if (PDO::getAvailableDrivers() !== []) throw new RuntimeException('Run with php -n; database drivers refused.');
$checks=0; $failed=0;
$check=static function(bool $ok,string $label)use(&$checks,&$failed):void{
    $checks++; if(!$ok){$failed++;echo "FAIL: $label\n";}
};
$names=['last_name'=>'Dela Cruz','first_name'=>'Ana','middle_name'=>'María','suffix'=>'Jr.'];
$row=$names+['id'=>1,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active'];
$classify=static fn(array $input,array $rows)=>ResidentMatchingService::classifyCandidates($input,$rows)['classification'];
$check($classify($names,[$row])==='possible_match','exact unique four names');
foreach(array_keys($names) as $field){
    foreach([strtolower($names[$field]),' '.$names[$field],$names[$field].' '] as $different){
        if($different===$names[$field])continue;
        $input=array_replace($names,[$field=>$different]);
        $check($classify($input,[$row])==='possible_match',"comparison ignores formatting in $field");
        [$validated,$errors]=RegistrationNameInput::validate($input);
        $check($errors===[] && $validated[$field]===$different,"validation preserves $field");
        $check(RegistrationMasterlistLock::nameLock('synthetic',$input)===RegistrationMasterlistLock::nameLock('synthetic',$names),"equivalent comparison shares lock for $field");
    }
}
$check($classify(array_replace($names,['middle_name'=>"Mari\u{0301}a"]),[$row])==='possible_match','Unicode composed/decomposed middle names normalize consistently');
$check($classify(array_replace($names,['suffix'=>'Jr']),[$row])==='possible_match','Jr and Jr. suffix variants normalize consistently');
foreach([['middle_name'=>null],['middle_name'=>'Other'],['suffix'=>null]] as $change)
    $check($classify(array_replace($names,$change),[$row])==='conflicting_identity','different or missing optional names require review without claiming');
$check($classify(array_replace($names,['first_name'=>"\u{0410}na"]),[$row])==='no_match','Unicode confusable is not equated');
$check($classify(array_replace($names,['last_name'=>" Dela\u{00A0}  Cruz "]),[$row])==='possible_match','Unicode and repeated whitespace compare equally');
$aaron=['first_name'=>'Aaron','middle_name'=>'Adamos','last_name'=>'Magayanes','suffix'=>null];
$official=array_replace($aaron,['id'=>2,'user_id'=>null,'first_name'=>'AARON','middle_name'=>'ADAMOS','last_name'=>'MAGAYANES','record_source'=>'existing_system','masterlist_status'=>'active']);
$before=$official;
$check($classify($aaron,[$official])==='possible_match','reported capitalization pattern produces a proposal');
$check($official===$before && $official['user_id']===null,'classification changes neither original formatting nor ownership');
$check($classify($aaron,[$official,array_replace($official,['id'=>3,'first_name'=>'Aaron'])])==='ambiguous_match','format-equivalent duplicates remain ambiguous');
$check($classify($aaron,[array_replace($official,['user_id'=>42])])==='already_linked','case variants never claim an owned resident');
$check($classify($names+['barangay'=>'Other','purok'=>'Other'],[$row+['barangay'=>'First','purok'=>'First']])==='possible_match','locations ignored');
$check($classify($names,[])==='no_match','no candidate');
$check($classify($names,[$row,array_replace($row,['id'=>2])])==='ambiguous_match','duplicate candidate');
$check($classify($names,[array_replace($row,['user_id'=>9])])==='already_linked','linked candidate');
$check($classify($names,[$row,array_replace($row,['id'=>2,'user_id'=>9])])==='ambiguous_match','linked plus unlinked ambiguous');
foreach([null,''] as $middle)foreach([null,''] as $suffix){
    $optional=array_replace($names,['middle_name'=>$middle,'suffix'=>$suffix]);
    $check($classify($optional,[array_replace($row,['middle_name'=>'','suffix'=>null])])==='possible_match','optional NULL empty equivalence');
    $check(RegistrationMasterlistLock::fourNames($optional)===RegistrationMasterlistLock::fourNames(array_replace($optional,['middle_name'=>'','suffix'=>''])),'optional same lock');
}
$check($classify(array_replace($names,['suffix'=>'None']),[array_replace($row,['suffix'=>null])])==='conflicting_identity','literal None suffix is never a blank alias');
$check($classify(array_replace($names,['suffix'=>'none']),[array_replace($row,['suffix'=>null])])==='conflicting_identity','lowercase literal none suffix is never a blank alias');
$check($classify(array_replace($names,['suffix'=>'.']),[array_replace($row,['suffix'=>null])])==='conflicting_identity','punctuation-only suffix is never a blank alias');
$check($classify(array_replace($names,['suffix'=>' ']),[array_replace($row,['suffix'=>null])])==='possible_match','whitespace-only optional suffix is blank for comparison');
$check($classify(array_replace($names,['middle_name'=>'M.','suffix'=>'Junior']),[array_replace($row,['middle_name'=>'María','suffix'=>'Jr.'])])==='possible_match','middle initial and Jr punctuation normalize without fuzzy matching');
$check($classify(array_replace($names,['last_name'=>'Dela-Cruz','first_name'=>'Ana-María']),[array_replace($row,['last_name'=>'Dela Cruz','first_name'=>'Ana María'])])==='possible_match','common hyphen/apostrophe punctuation variants normalize consistently');
$check($classify(array_replace($names,['first_name'=>'Anā']),[array_replace($row,['first_name'=>'Ana'])])==='no_match','Unicode letter substitutions are never equated');
foreach(['first_name','last_name'] as $field)foreach([null,''] as $value)
    $check($classify(array_replace($names,[$field=>$value]),[array_replace($row,[$field=>$value])])==='no_match','required blank never matches');
foreach([['first_name'=>[]],['middle_name'=>false],['suffix'=>0],['last_name'=>"\xFF"]] as $bad)
    $check(RegistrationNameInput::validate($bad)[1]!==[],'invalid typed or UTF-8 input refused');
echo "$checks comparison/name-preservation checks; $failed failed.\n";exit($failed?1:0);
