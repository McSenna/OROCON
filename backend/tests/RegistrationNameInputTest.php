<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (PDO::getAvailableDrivers() !== []) { fwrite(STDERR,"Use php -n without native database drivers.\n"); exit(2); }
require_once __DIR__.'/../services/RegistrationNameInput.php';
require_once __DIR__.'/../services/ResidentCreateService.php';

final class RegistrationLockMemoryStatement extends PDOStatement
{
    public function __construct(private RegistrationLockMemoryPdo $owner,private string $sql) {}
    public function execute(?array $params=null): bool { $this->owner->calls[]=[$this->sql,$params??[]];return true; }
    public function fetchColumn(int $column=0): mixed { return $this->owner->resultFor($this->sql); }
}
final class RegistrationLockMemoryPdo extends PDO
{
    public array $calls=[];public ?string $denyLock=null;private ?array $last=null;
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false { $this->last=[$query,[]];return new RegistrationLockMemoryStatement($this,$query); }
    public function resultFor(string $sql): string { $params=$this->calls[array_key_last($this->calls)][1]??[];$name=$params[':name']??'';
        if(str_contains($sql,'GET_LOCK')&&$name===$this->denyLock)return '0';return '1'; }
}

$cases = [
    [['first_name'=>'Ana','middle_name'=>'','last_name'=>'Dela Cruz','suffix'=>'Jr.'], []],
    [['first_name'=>str_repeat('A',100),'last_name'=>'Valid'], []],
    [['first_name'=>str_repeat('A',101),'last_name'=>'Valid'], ['first_name']],
    [['first_name'=>'Ana','last_name'=>'Valid','suffix'=>str_repeat('X',21)], ['suffix']],
    [['first_name'=>['array'],'last_name'=>'Valid'], ['first_name']],
    [['first_name'=>'Ana','last_name'=>'Valid','middle_name'=>"bad\x01name"], ['middle_name']],
    [['first_name'=>'Ana','last_name'=>"\xFF"], ['last_name']],
    [[], ['first_name','last_name']],
    [['name'=>'Legacy Display Name'], ['first_name','last_name']],
];
foreach (['first_name','last_name'] as $field) {
    $valid=['first_name'=>'Ana','last_name'=>'Dela Cruz'];
    $missing=$valid;unset($missing[$field]);$cases[]=[$missing,[$field]];
    foreach ([null,'',' ',"\t\r\n","\u{00A0}\u{2003}\u{3000}","\u{0085}","\u{2028}","\u{2029}",false,true,0,12,1.5,[],new stdClass(),"\xFF",str_repeat('A',101),str_repeat("\u{00E9}",101)] as $invalid) {
        $cases[]=[array_replace($valid,[$field=>$invalid]),[$field]];
    }
}
$failed=0;
foreach($cases as [$input,$expected]) {
    [$normalized,$errors]=RegistrationNameInput::validate($input);
    $actual=array_keys($errors);sort($actual);sort($expected);
    if($actual!==$expected){echo "FAIL: structured registration-name validation mismatch.\n";$failed++;}
    else echo "PASS: structured registration-name validation.\n";
}
$raw=['first_name'=>"  aNa  \u{00C9}  ",'middle_name'=>" Mari\u{0301}a ",'last_name'=>" O'Neil-Santos ",'suffix'=>' Jr. '];
[$values,$errors]=RegistrationNameInput::validate($raw);
if ($errors!==[] || $values!==$raw) { echo "FAIL: valid raw names changed.\n";$failed++; }
else echo "PASS: case, spacing, punctuation and Unicode preserved exactly.\n";
foreach ([[],['middle_name'=>null,'suffix'=>null],['middle_name'=>'','suffix'=>''],['middle_name'=>' ','suffix'=>'None']] as $optional) {
    $input=array_replace(['first_name'=>str_repeat("\u{00E9}",100),'last_name'=>str_repeat('Z',100)],$optional);
    [$values,$errors]=RegistrationNameInput::validate($input);
    $expected=$input;
    foreach (['middle_name','suffix'] as $field) if (array_key_exists($field,$expected) && $expected[$field]==='') $expected[$field]=null;
    ksort($values);ksort($expected);
    if ($errors!==[] || $values!==$expected) { echo "FAIL: optional names or 100-character boundary changed.\n";$failed++; }
    else echo "PASS: optional names and character-length boundary preserved.\n";
}
$row=['first_name'=>' Ana  Marie ','middle_name'=>'Q','last_name'=>'Dela Cruz','suffix'=>'Jr.'];
$registrationLock=RegistrationMasterlistLock::nameLock('oroconnect_func_test',$row);
$adminLock='oc_resident_create_'.substr(hash('sha256',"oroconnect_func_test\0".json_encode(ResidentCreateService::fourNames($row),JSON_THROW_ON_ERROR)),0,44);
if($registrationLock!==$adminLock){echo "FAIL: registration and Admin Add Resident do not share a lock identity.\n";$failed++;}
else echo "PASS: registration and Admin Add Resident share a lock identity.\n";
$names=RegistrationMasterlistLock::registrationLocks('oroconnect_func_test',$row);
if($names!==[OfficialMasterlistImportService::IMPORT_LOCK_NAME,$registrationLock]){echo "FAIL: registration lock ordering does not exclude import and namesake creation.\n";$failed++;}
else echo "PASS: registration lock ordering excludes import and namesake creation.\n";
$authSource=file_get_contents(__DIR__.'/../controllers/AuthController.php');
$lockAt=strpos($authSource,'RegistrationMasterlistLock::acquire($pdo, $databaseName, $matchInput)');
$beginAt=strpos($authSource,'$pdo->beginTransaction();',$lockAt===false?0:$lockAt);
if($lockAt===false||$beginAt===false||$lockAt>$beginAt){echo "FAIL: matching mutex must be acquired before registration transaction reads.\n";$failed++;}
else echo "PASS: matching mutex is acquired before the registration transaction.\n";
$memoryPdo=new RegistrationLockMemoryPdo();
$held=RegistrationMasterlistLock::acquire($memoryPdo,'oroconnect_func_test',$row);
if($held!==$names||array_map(static fn($call)=>$call[1][':name'],$memoryPdo->calls)!==$names){echo "FAIL: lock acquisition did not take the import and namesake mutexes in order.\n";$failed++;}
else echo "PASS: lock acquisition takes import and namesake mutexes in order.\n";
if(!RegistrationMasterlistLock::release($memoryPdo,$held)||array_slice(array_map(static fn($call)=>$call[1][':name'],$memoryPdo->calls),-2)!==array_reverse($names)){echo "FAIL: lock release did not occur in reverse order.\n";$failed++;}
else echo "PASS: lock release is reverse ordered.\n";
$contended=new RegistrationLockMemoryPdo();$contended->denyLock=$registrationLock;
try { RegistrationMasterlistLock::acquire($contended,'oroconnect_func_test',$row);echo "FAIL: lock contention was accepted.\n";$failed++; }
catch(RuntimeException $e) {
    $released=false;foreach($contended->calls as [$sql,$params])if(str_contains($sql,'RELEASE_LOCK')&&($params[':name']??null)===OfficialMasterlistImportService::IMPORT_LOCK_NAME)$released=true;
    if(!$released){echo "FAIL: partial lock acquisition was not unwound.\n";$failed++;}else echo "PASS: lock contention refuses and unwinds earlier locks.\n";
}
echo (count($cases)+11)." validation and lock checks; $failed failures.\n";
exit($failed?1:0);
