<?php
declare(strict_types=1);

namespace OroConnectRegistrationSynthetic {
    function header(string $header): void {}
    function flush(): void {}
    function ob_get_level(): int { return 0; }
    function error_log(string $message): bool { $GLOBALS['registrationMemory']->logs[]=$message;return true; }
    function getDatabase(): \PDO { $GLOBALS['registrationMemory']->io[]='database';return $GLOBALS['registrationMemory']; }
    function oroconnect_is_development(): bool { return false; }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void { throw new Response($status,$ok,$message,$data); }
    function jsonValidationFailed(string $message,array $errors=[],array $data=[],int $status=422): void { jsonResponse(false,$message,$data,$status); }
    function oroconnect_report_controller_exception(\Throwable $e,string $context=''): void {
        if($e instanceof Response)throw $e;
        $GLOBALS['registrationMemory']->lastFailure=[get_class($e),basename($e->getFile()),$e->getLine()];
        throw new Response(500,false,'Operation failed.',[]);
    }
    function oroconnect_log_controller_exception(\Throwable $e,string $context=''): void {}
    final class Response extends \RuntimeException {
        public function __construct(public int $status,public bool $ok,public string $publicMessage,public array $data){parent::__construct();}
    }
    final class SyntheticDocumentFile {
        public function discard(): void { $GLOBALS['registrationMemory']->events[]='discard-document'; }
        public function retain(): void { $GLOBALS['registrationMemory']->events[]='retain-document'; }
    }
    // Image-upload boundary is doubled here. Actual decoder/path failures are
    // exercised by IdentityStorageValidationTest, included in the safe runner.
    final class FaceVerificationController {
        public static function createRegistrationSubmission(\PDO $pdo,int $id,?array $match=null,?array &$files=null):array {
            $pdo->io[]='evidence';
            $files=[];
            if($pdo->fault==='identity')throw new \IdentityUploadException('Synthetic invalid identity upload.');
            if($pdo->fault==='document') {
                $files=[new SyntheticDocumentFile(),new SyntheticDocumentFile()];
                try { \IdentityDocumentValidator::requireMatch('NAME: TEST SAMPLE','national_id'); }
                catch (\IdentityDocumentException $e) { throw new \IdentityUploadException($e->getMessage(),422); }
            }
            $log=$pdo->insertRow('face_verification_logs',['user_id'=>$id,'verification_status'=>'pending','matched_resident_id'=>$match['resident_id'],
                'masterlist_match_status'=>$match['status']]);
            return ['verification_log_id'=>$log,'selfie_path'=>'synthetic/selfie','government_id_path'=>'synthetic/id'];
        }
    }
    final class ResidentEnrichmentService {
        public static function enrichFromSnapshot(\PDO $pdo,int $resident,array $snapshot,array $context):void {
            if($context['mode']!=='propose' || $context['approval_method']!=='automatic')throw new \RuntimeException('Unsafe enrichment.');
            $pdo->proposals[]=$context;
        }
    }
    final class MailService { public static function sendWelcomeEmail(string $email,string $name,int $id):void { $GLOBALS['registrationMemory']->capture('email',$email); } }
    final class SMSService { public static function send(mixed ...$args):bool { $GLOBALS['registrationMemory']->capture('sms',(string)$args[0]);return true; } }
    final class ResidentNotificationService {
        public static function notify(mixed ...$args):void {
            $pdo=$GLOBALS['registrationMemory'];$pdo->capture('in_app',(string)$args[1]);
            // End the success path before the controller's process exit.
            throw new Response(200,true,'committed',[]);
        }
    }
}

namespace {
    if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
    require_once __DIR__.'/../services/IdentityDocumentValidator.php';
    // Load only reviewed declaration-only services. Never import the controller's
    // database/provider configuration, functional bootstrap or private settings.
    foreach (['DemoAccountPolicy','RegistrationNameInput','RegistrationMasterlistLock','RegistrationAutoApprovalPolicy',
        'RegistrationSubmissionService','VerificationService','IdentityUploadException'] as $service) {
        require_once __DIR__.'/../services/'.$service.'.php';
    }
    function getDatabase(): PDO { $GLOBALS['registrationMemory']->io[]='database';return $GLOBALS['registrationMemory']; }
    function oroconnect_rate_limit_allow(mixed ...$args): bool { $GLOBALS['registrationMemory']->io[]='throttle';return true; }
    // Quota storage is isolated here; its real algorithm has a dedicated suite
    // and native MariaDB/HTTP acceptance. Keep this suite's registration focus.
    final class RegistrationRateLimiter {
        public static function check(PDO $pdo,string $email,string $ip,string $operation): array { $GLOBALS['registrationMemory']->io[]='throttle';return ['ok'=>true,'status'=>200,'retry_after'=>0]; }
    }
    $otpSource=file_get_contents(__DIR__.'/../services/RegistrationEmailOtpService.php');
    $otpSource=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$otpSource);
    eval($otpSource);
    require_once __DIR__.'/../staging/StagingPdoProvider.php';

    final class RegistrationMemoryStatement extends PDOStatement {
        private array $rows=[];private int $affected=0;private array $bound=[];
        public function __construct(private RegistrationMemoryPdo $pdo,private string $sql){}
        public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR):bool{$this->bound[$param]=$value;return true;}
        public function execute(?array $params=null):bool{[$this->rows,$this->affected]=$this->pdo->run($this->sql,$params??$this->bound);return true;}
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return array_shift($this->rows)??false;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->rows):$this->rows;}
        public function fetchColumn(int $column=0):mixed{$row=array_shift($this->rows);return $row===null?false:(array_values($row)[$column]??null);}
        public function rowCount():int{return $this->affected;}
    }
    final class RegistrationMemoryPdo extends PDO {
        public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_PERSISTENT=>false,default=>throw new LogicException('UNEXPECTED_MODEL_ATTRIBUTE')};}
        public array $lastFailure=[];
        public array $tables=[];public array $events=[];public array $notifications=[];public array $proposals=[];public array $io=[];
        public array $logs=[];public string $metadataFault='';public string $fault='';public bool $otpAvailable=true;private bool $transaction=false;private array $baseline=[];private int $last=10;
        public function __construct(){}
        public function reset(array $rows,string $fault=''):void{
            $this->lastFailure=[];
            $this->tables=['users'=>[],'residents'=>array_column($rows,null,'id'),'face_verification_logs'=>[],'registration_submissions'=>[],
                'admin_action_audit_logs'=>[],'verification_review_logs'=>[],'verification_timelines'=>[]];
            $this->events=[];$this->logs=[];$this->notifications=[];$this->proposals=[];$this->io=[];$this->fault=$fault;$this->otpAvailable=true;$this->transaction=false;
        }
        public function insertRow(string $table,array $row):int{$id=++$this->last;$this->tables[$table][$id]=['id'=>$id]+$row;return $id;}
        public function lastInsertId(?string $name=null):string|false{return (string)$this->last;}
        public function beginTransaction():bool{$this->baseline=[$this->tables,$this->otpAvailable];$this->transaction=true;$this->events[]='begin';return true;}
        public function inTransaction():bool{return $this->transaction;}
        public function commit():bool{if($this->fault==='commit')return false;$this->transaction=false;$this->events[]='commit';return true;}
        public function rollBack():bool{[$this->tables,$this->otpAvailable]=$this->baseline;$this->transaction=false;$this->events[]='rollback';return true;}
        public function capture(string $channel,string $recipient):void{
            $this->io[]='notification';
            if($this->transaction || !in_array('commit',$this->events,true))throw new RuntimeException('Notification before confirmed commit.');
            $this->notifications[]=['channel'=>$channel,'recipient'=>$recipient];
        }
        public function prepare(string $query,array $options=[]):PDOStatement|false{return new RegistrationMemoryStatement($this,$query);}
        public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
        public function run(string $raw,array $params):array{
            $this->io[]='sql';
            $sql=preg_replace('/\s+/',' ',trim($raw));$p=[];foreach($params as $k=>$v)$p[ltrim((string)$k,':')]=$v;
            if(str_contains($sql,'CURRENT_USER()'))return [[['database_name'=>$this->metadataFault==='database'?'oroconnect_db':'oroconnect_acceptance_local','port'=>$this->metadataFault==='port'?3306:3317,'data_directory'=>$this->metadataFault==='datadir'?'C:/other':'C:/xampp/oroconnect-staging/mariadb/data','account'=>$this->metadataFault==='account'?'root@localhost':'oroconnect_acceptance_app@localhost']],0];
            if($sql==='SELECT DATABASE()')return [[['db'=>'oroconnect_acceptance_local']],0];
            // Explicit legacy-only membership model; no live DB is consulted.
            if($sql==='SELECT id FROM registration_intakes WHERE user_id=? LIMIT 1')return [[],0];
            if(str_contains($sql,'information_schema.TABLES'))return [array_map(static fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>'InnoDB'],array_keys(RegistrationAutoApprovalConfiguration::SCHEMA)),0];
            if(str_contains($sql,'information_schema.COLUMNS')){
                $rows=[];foreach(RegistrationAutoApprovalConfiguration::SCHEMA as $t=>$fields)foreach($fields as $c)$rows[]=['TABLE_NAME'=>$t,'COLUMN_NAME'=>$c,'COLUMN_TYPE'=>"enum('pending','verified','auto_approved')",'IS_NULLABLE'=>'YES'];return [$rows,0];
            }
            if(str_contains($sql,'information_schema.STATISTICS'))return [$this->metadataFault==='index'?[]:[['INDEX_NAME'=>'unique_value','COLUMN_NAME'=>str_contains($sql,"TABLE_NAME='residents'")?'user_id':'email','SEQ_IN_INDEX'=>1]],0];
            if(str_contains($sql,'information_schema.triggers'))return [[['n'=>0]],0];
            if(str_contains($sql,'GET_LOCK')){$this->events[]='lock';return [[['lock'=>$this->fault==='lock'?0:1]],0];}
            if(str_contains($sql,'RELEASE_LOCK')){$this->events[]='unlock';return [[['lock'=>1]],0];}
            if(str_contains($sql,'rate_limit_events'))return str_starts_with($sql,'SELECT')?[[['n'=>1]],0]:[[],1];
            if(str_contains($sql,'registration_email_otps')){
                if(str_starts_with($sql,'SELECT'))return [$this->otpAvailable && $this->fault!=='otp'?[['id'=>1,'otp_hash'=>'oc04:'.hash('sha256',str_repeat('a',64)).':synthetic']]:[],0];
                $this->otpAvailable=false;return [[],1];
            }
            if(preg_match('/^INSERT INTO (\w+) \((.*?)\) VALUES /',$sql,$m)){
                if($m[1]==='admin_action_audit_logs' && $this->fault==='audit')throw new RuntimeException('Synthetic private audit failure.');
                $this->insertRow($m[1],$p);return [[],1];
            }
            if(str_starts_with($sql,'UPDATE residents SET user_id')){
                $id=$p['id'];$r=&$this->tables['residents'][$id];
                if($r['user_id']!==null)return [[],0];
                foreach($this->tables['residents'] as $other)if($other['user_id']===$p['user_id'])throw new RuntimeException('Unique user link conflict.');
                $r['user_id']=$p['user_id'];return [[],1];
            }
            if(str_starts_with($sql,'UPDATE users')){$this->tables['users'][$p['id']]['verification_status']='verified';return [[],1];}
            if(str_starts_with($sql,'UPDATE face_verification_logs')){$this->tables['face_verification_logs'][$p['id']]['verification_status']='auto_approved';return [[],1];}
            if(str_contains($sql,'FROM residents')){
                if(str_contains($sql,'WHERE first_name'))return [array_values($this->tables['residents']),0];
                if($this->fault==='candidate_deadlock'){$this->rollBack();$this->fault='';throw new RuntimeException('Synthetic transaction abort.');}
                if($this->fault==='candidate_lock'){$this->fault='';throw new RuntimeException('Synthetic lock wait failure.');}
                if(str_contains($sql,'WHERE user_id'))return [array_values(array_filter($this->tables['residents'],static fn($r)=>$r['user_id']===$p['user_id'])),0];
                return [isset($this->tables['residents'][$p['id']])?[$this->tables['residents'][$p['id']]]:[],0];
            }
            if(str_contains($sql,'FROM users WHERE email'))return [$this->fault==='duplicate_email'?[['id'=>99]]:[],0];
            if(str_contains($sql,'SELECT user_id FROM face_verification_logs'))return [[['user_id'=>$this->tables['face_verification_logs'][$p['id']]['user_id']]],0];
            if(str_contains($sql,'FROM registration_submissions'))return [array_values(array_filter($this->tables['registration_submissions'],static fn($r)=>$r['verification_log_id']===$p['verification_log_id'])),0];
            throw new RuntimeException('Unexpected synthetic SQL.');
        }
    }

    // Execute the current controller source in a namespace, following the
    // repository's database-free controller-test pattern. Only I/O boundaries
    // above are doubled; matching, policy, OTP consumption, snapshot and linking
    // use the real services. This never loads a native PDO driver or a config file.
    foreach(['RegistrationNameInput','RegistrationMasterlistLock','RegistrationEmailOtpService','RegistrationAutoApprovalPolicy',
        'ResidentMatchingService','RegistrationSubmissionService','VerificationService','IdentityUploadException'] as $class)
        class_alias($class,'OroConnectRegistrationSynthetic\\'.$class);
    $source=file_get_contents(__DIR__.'/../controllers/AuthController.php');
    $source=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$source);
    eval('namespace OroConnectRegistrationSynthetic; use \\PDO; use \\PDOException; use \\Throwable; use \\RuntimeException;'.$source);
    $pdo=new RegistrationMemoryPdo();$GLOBALS['registrationMemory']=$pdo;
    StagingPdoProvider::install($pdo);
    putenv('OROCONNECT_ENV=staging');putenv('OROCONNECT_STAGING_PROFILE=staging-v1');putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=staging');
    define('OROCONNECT_STAGING_ACTIVE',true);
    require_once __DIR__.'/../staging/StagingBootstrap.php';
    $config=new ReflectionProperty(StagingBootstrap::class,'activeConfig');
    if(RegistrationAutoApprovalPolicy::isEnabled($pdo))throw new RuntimeException('Staging flag without completed bootstrap enabled approval.');
    // Model completed bootstrap without reading/provisioning private storage.
    $config->setValue(null,['mail_capture_root'=>'synthetic','sms_capture_root'=>'synthetic','synthetic_sms_recipients'=>[],
        'capture_manifest'=>['run_id'=>str_repeat('a',64),'recipients'=>['applicant@synthetic.invalid'],
            'not_before'=>0,'expires_at'=>600,'retention_seconds'=>120,'max_messages'=>16],
        'notification_mode'=>'private-file-capture-v1']);
    $names=['first_name'=>'Ana','middle_name'=>'María','last_name'=>'Dela Cruz','suffix'=>'Jr.'];
    $row=$names+['id'=>1,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending'];
    $checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;};
    $check(RegistrationAutoApprovalPolicy::isEnabled($pdo),'explicit modeled completed staging profile accepted');
    $check(!RegistrationAutoApprovalPolicy::isEnabled(new RegistrationMemoryPdo()),'uninstalled PDO refused');
    foreach(['database','port','datadir','account','index'] as $fault){$pdo->metadataFault=$fault;$check(!RegistrationAutoApprovalPolicy::isEnabled($pdo),'staging metadata mismatch closes approval');}
    $pdo->metadataFault='';
    putenv('OROCONNECT_ENV=production');$check(!RegistrationAutoApprovalPolicy::isEnabled($pdo),'production cannot activate staging mode');putenv('OROCONNECT_ENV=staging');
    putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=disabled');$check(!RegistrationAutoApprovalPolicy::isEnabled($pdo),'staging explicit disable honored');putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=staging');
    $validPayload=$names+['email'=>'applicant@synthetic.invalid','password'=>'synthetic-password','phone_number'=>'09000000000',
        'id_type'=>'national_id','registration_challenge_id'=>'1','registration_attempt_id'=>str_repeat('a',64)];
    $invalidPayloads=[['missing both',['name'=>'Legacy Display Name']+array_diff_key($validPayload,$names),['first_name','last_name']]];
    foreach (['first_name','last_name'] as $field) {
        $missing=$validPayload;unset($missing[$field]);$invalidPayloads[]=[$field.' absent',$missing,[$field]];
        foreach (['null'=>null,'empty'=>'','space'=>' ','tabs'=>"\t\r\n",'Unicode whitespace'=>"\u{00A0}\u{2003}\u{3000}",
            'next line'=>"\u{0085}",'line separator'=>"\u{2028}",'paragraph separator'=>"\u{2029}",
            'boolean'=>false,'integer'=>0,'float'=>1.5,'array'=>[],'object'=>new stdClass(),'UTF-8'=>"\xFF",'length'=>str_repeat('A',101),
            'Unicode length'=>str_repeat("\u{00E9}",101),'control'=>"bad\x01name"] as $label=>$invalid) {
            $invalidPayloads[]=[$field.' '.$label,array_replace($validPayload,[$field=>$invalid]),[$field]];
        }
    }
    foreach ($invalidPayloads as [$label,$payload,$fields]) {
        $pdo->reset([$row]);$before=$pdo->tables;$_SERVER['REQUEST_METHOD']='POST';$_POST=$payload;
        ob_start();try { \OroConnectRegistrationSynthetic\AuthController::register();throw new RuntimeException('Missing validation response.'); }
        catch (\OroConnectRegistrationSynthetic\Response $response) {}finally{if(ob_get_level()>0)ob_end_clean();}
        $check($response->status===422 && !$response->ok,$label.' returns HTTP 422');
        $errors=$response->data['errors']??[];$actual=array_keys($errors);sort($actual);sort($fields);
        $check($actual===$fields && count(array_filter($errors,static fn($message)=>is_string($message) && $message!==''))===count($fields),$label.' exposes field errors outside development');
        $check($pdo->io===[] && $pdo->events===[],$label.' performs no database, throttle or evidence I/O');
        $check($pdo->tables===$before && $pdo->otpAvailable && $pdo->notifications===[] && $pdo->proposals===[],$label.' preserves all state and sends nothing');
    }
    $cases=[['exact',[],[$row],'',true],['no candidate',[],[],'',false],['duplicate',[],[$row,array_replace($row,['id'=>2])],'',false],
        ['linked',[],[array_replace($row,['user_id'=>99])],'',false],['blank optional',['middle_name'=>null,'suffix'=>''],[array_replace($row,['middle_name'=>'','suffix'=>null])],'',true],
        ['failed identity',[],[$row],'identity',false],['failed document classification',[],[$row],'document',false],['failed OTP',[],[$row],'otp',false],['duplicate email',[],[$row],'duplicate_email',false],['audit rollback',[],[$row],'audit',false],
        ['commit rollback',[],[$row],'commit',false],['lock denied',[],[$row],'lock',false],
        ['candidate lock failure',[],[$row],'candidate_lock',false],
        ['candidate transaction abort',[],[$row],'candidate_deadlock',false],
        ['required first-name limit',['first_name'=>str_repeat("\u{00E9}",100)],[],'',false],
        ['required last-name limit',['last_name'=>str_repeat('Z',100)],[],'',false],
        ['omitted optional names',[],[array_replace($row,['middle_name'=>'','suffix'=>null])],'',true],
        ['raw names preserved',['first_name'=>"  aNa  \u{00C9}  ",'last_name'=>" O'Neil-Santos ",'middle_name'=>" Mari\u{0301}a ",'suffix'=>' Jr. '],[],'',false]];
    foreach($names as $field=>$value)foreach([$value.'x',strtolower($value),' '.$value,$value.' '] as $different)if($different!==$value)$cases[]=[$field.' difference',[$field=>$different],[$row],'',false];
    $cases[]=['Unicode difference',['middle_name'=>"Mari\u{0301}a"],[$row],'',false];
    $aaron=['first_name'=>'Aaron','middle_name'=>'Adamos','last_name'=>'Magayanes','suffix'=>null];
    $official=$aaron+['id'=>1,'user_id'=>null,'record_source'=>'existing_system','masterlist_status'=>'active','verification_status'=>'pending'];
    $official=array_replace($official,['first_name'=>'AARON','middle_name'=>'ADAMOS','last_name'=>'MAGAYANES']);
    $cases[]=['reported capitalization pattern',$aaron,[$official],'',false];
    $cases[]=['reported whitespace pattern',array_replace($aaron,['first_name'=>'  Aaron  ']),[$official],'',false];
    $cases[]=['normalized ambiguous names',$aaron,[$official,array_replace($official,['id'=>2,'first_name'=>'Aaron'])],'',false];
    $cases[]=['normalized owned candidate',$aaron,[array_replace($official,['user_id'=>99])],'',false];
    $cases[]=['missing submitted middle',array_replace($aaron,['middle_name'=>null]),[$official],'',false];
    $cases[]=['different submitted middle',$aaron,[array_replace($official,['middle_name'=>'Other'])],'',false];
    foreach($cases as [$label,$override,$rows,$fault,$approve]){
        $pdo->reset($rows,$fault);
        $_SERVER['REQUEST_METHOD']='POST';$_POST=array_replace($names,['email'=>'applicant@synthetic.invalid','password'=>'synthetic-password','phone_number'=>'09000000000',
            'id_type'=>'national_id','registration_challenge_id'=>'1','registration_attempt_id'=>str_repeat('a',64),'purok'=>'Different'],$override);
        if ($label==='omitted optional names') unset($_POST['middle_name'],$_POST['suffix']);
        ob_start();try{\OroConnectRegistrationSynthetic\AuthController::register();throw new RuntimeException('Missing response.');}
        catch(\OroConnectRegistrationSynthetic\Response $response){}finally{if(ob_get_level()>0)ob_end_clean();}
        $users=array_values($pdo->tables['users']);$approved=$users!==[] && $users[0]['verification_status']==='verified';
        $check($approved===$approve,$label.' approval outcome '.json_encode($pdo->lastFailure));
        if($fault==='duplicate_email') $check($response->status===409 && $pdo->tables['residents']===array_column($rows,null,'id'),$label.' refuses duplicate account and preserves residents');
        if($fault==='' && !$approve) {
            $classification=ResidentMatchingService::classifyCandidates($_POST,$rows)['classification'];
            $check(count($users)===1 && $users[0]['verification_status']==='pending',$label.' account requires administrator approval');
            if($classification!==ResidentMatchingService::NO_MATCH) {
                $check($pdo->tables['residents']===array_column($rows,null,'id'),$label.' creates no duplicate resident or unauthorized link');
                $saved=array_values($pdo->tables['face_verification_logs'])[0];
                $check($saved['masterlist_match_status']===$classification && count($pdo->tables['registration_submissions'])===1,$label.' retains match classification and evidence snapshot');
            }
        }
        if($fault==='document') {
            $check($response->status===422,'invalid document returns registration HTTP 422');
            $check(count(array_filter($pdo->events,static fn($event)=>$event==='discard-document'))===2
                && !in_array('retain-document',$pdo->events,true)
                && array_search('rollback',$pdo->events,true)<array_search('discard-document',$pdo->events,true),'owned images discarded only after confirmed rollback');
        }
        foreach($users as $user)$check($user['role']==='resident',$label.' resident role');
        if($fault!=='' && $fault!=='candidate_lock'){
            $check($users===[] && $pdo->notifications===[] && $pdo->otpAvailable,$label.' leaves no partial account or notification and restores OTP');
        }else{
            $check(count($pdo->notifications)===3,$label.' captures mail SMS and in-app only after commit');
            $audit=array_values($pdo->tables['admin_action_audit_logs'])[0];$metadata=json_decode($audit['metadata_json'],true,512,JSON_THROW_ON_ERROR);
            $check($metadata['decision']===($approve?'approved':'pending_manual_review'),$label.' sanitized audit decision');
            $check(array_keys($metadata)===['decision','method','match_classification','reason_codes','identity_assurance'],$label.' audit allowlist');
            $check(!str_contains($audit['metadata_json'],'applicant@') && !str_contains($audit['metadata_json'],'09000000000'),$label.' no contact data in audit');
            $snapshot=array_values($pdo->tables['registration_submissions'])[0];
            foreach($names as $field=>$_)$check(in_array($field,['middle_name','suffix'],true)
                ? ($snapshot[$field]??'')===($_POST[$field]??'') : $snapshot[$field]===($_POST[$field]??null),$label.' snapshot preserves '.$field);
            $check(!$approve || ($pdo->tables['residents'][1]['verification_status']==='pending' && count($pdo->proposals)===1),$label.' preserves independent identity review');
        }
        $check(!$pdo->inTransaction(),$label.' transaction closed');
    }
    foreach(['linkMasterlistResident','syncNameOnlyAccountApproval'] as $method){
        try{$method==='linkMasterlistResident'?VerificationService::$method($pdo,99,1):VerificationService::$method($pdo,99,'Synthetic');$check(false,'requires transaction');}
        catch(LogicException){$check(true,'helper refuses outside transaction');}
    }
    echo "$checks synthetic controller/transaction checks passed (modeled I/O; no database drivers).\n";
}
