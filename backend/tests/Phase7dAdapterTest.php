<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/support/Phase7dRun.php';
// No native PDO constructor, functional bootstrap, HTTP or real SQL execution.
final class D7Statement extends PDOStatement {
    private array $result=[];private int $affected=0;
    public function __construct(private D7Pdo $db,private string $sql,array $rows=[]){$this->result=$rows;}
    public function execute(?array $params=null):bool{
        if(str_starts_with($this->sql,'INSERT INTO residents')){
            ++$this->db->inserts;if($this->db->failInsert=== $this->db->inserts)throw new RuntimeException('Injected insertion fault');
            $id=++$this->db->last;$this->db->rows['residents'][$id]=['id'=>$id,'first_name'=>$params[0],'middle_name'=>$params[1],'last_name'=>$params[2],'suffix'=>$params[3],
                'user_id'=>null,'contact_number'=>'09000000000','record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending'];$this->affected=1;
            if(count($params)===7)$this->db->rows['residents'][$id]+=array_combine(['address','house_no','birthdate'],array_slice($params,4));
            if($this->db->sentinelMismatch&&count($params)===7)$this->db->rows['residents'][$id]['address']='truncated-model-value';
        }elseif(str_starts_with($this->sql,'DELETE')){
            if(!preg_match('/^DELETE FROM `([a-z_]+)` WHERE id=\?$/D',$this->sql,$m)||!in_array($m[1],Phase7dPlan::DELETE_ORDER,true))throw new RuntimeException('Non-exact deletion refused');
            ++$this->db->deletes;if($this->db->failDelete===$this->db->deletes)throw new RuntimeException('Injected delete fault');
            $id=$params[0];$this->affected=isset($this->db->rows[$m[1]][$id])?1:0;
            if($this->db->zeroAffected)$this->affected=0;else unset($this->db->rows[$m[1]][$id]);
        }
        elseif($this->sql==="SELECT id FROM rate_limit_events WHERE scope='auth_login' AND subject_key=? LIMIT 1"){
            $this->result=[];foreach($this->db->rows['rate_limit_events'] as $r)
                if(strcasecmp(rtrim($r['scope'],' '),'auth_login')===0&&strcasecmp(rtrim($r['subject_key'],' '),$params[0])===0){$this->result=[['id'=>$r['id']]];break;}
        }
        elseif(str_starts_with($this->sql,'SELECT id FROM'))$this->result=[];
        elseif(!str_contains(strtolower($this->sql),'information_schema.key_column_usage'))throw new RuntimeException('Unknown model statement');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>reset($r),$this->result):$this->result;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->result[0]??false;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->result[0]??[])[$column]??false;}
    public function rowCount():int{return $this->affected;}
}
final class D7Pdo extends PDO {
    public array $rows,$saved=[];public int $last=100,$inserts=0,$deletes=0,$failInsert=0,$rollbacks=0,$failDelete=0;
    public bool $tx=false,$commitFalse=false,$commitThrows=false,$rollbackFalse=false,$zeroAffected=false;
    public bool $sentinelMismatch=false;
    public function __construct(){$this->rows=array_fill_keys(Phase7dPlan::TABLES,[]);$this->rows['admin_action_audit_logs'][88]=['id'=>88,'action_type'=>'existing_unrelated'];}
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false{
        if(str_contains($sql,'@@datadir'))$r=[['db'=>'oroconnect_func_test','port'=>3307,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/']];
        elseif(str_contains($sql,'tx_isolation'))$r=[['isolation_level'=>'REPEATABLE-READ']];
        elseif(str_contains($sql,'AS unsafe'))$r=[['unsafe'=>0]];
        elseif(str_contains($sql,'information_schema.tables')){$keys=array_keys($this->rows);sort($keys);$r=array_map(static fn($t)=>['table_name'=>$t],$keys);}
        elseif(preg_match('/SELECT \* FROM `([a-z_]+)`/',$sql,$m))$r=array_values($this->rows[$m[1]]);
        elseif(str_contains($sql,'FROM residents'))$r=[]; // No matching preexisting candidates.
        else throw new RuntimeException('Unknown model query');return new D7Statement($this,$sql,$r);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new D7Statement($this,$sql);}
    public function lastInsertId(?string $name=null):string|false{return (string)$this->last;}
    public function beginTransaction():bool{$this->saved=$this->rows;$this->tx=true;return true;}
    public function inTransaction():bool{return $this->tx;}
    public function exec(string $sql):int|false{if(!$this->tx)throw new RuntimeException('Original transaction missing');return 0;}
    public function commit():bool{$this->tx=false;if($this->commitThrows)throw new RuntimeException('Lost acknowledgment');return !$this->commitFalse;}
    public function rollBack():bool{++$this->rollbacks;if($this->rollbackFalse)return false;$this->rows=$this->saved;$this->tx=false;return true;}
}
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Phase7D adapter assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$root=sys_get_temp_dir().'/phase7d_model_'.bin2hex(random_bytes(8));mkdir($root,0700);$owned=[];
$make=static function(D7Pdo $db,bool $pendingOnly=false,bool $forgedPin=false,bool $approvedOnly=false)use($root,&$owned):array{
    $dir=$root.'/case-'.count($owned);mkdir($dir);mkdir($dir.'/uploads');mkdir($dir.'/uploads/face_verify');mkdir($dir.'/uploads/id_verify');mkdir($dir.'/run');$owned[]=$dir;
    $pin=['row_baseline_sha256'=>$forgedPin?str_repeat('0',64):hash('sha256',json_encode(FixtureDatabaseState::hashes($db->rows),JSON_THROW_ON_ERROR)),
        'upload_manifest_sha256'=>hash('sha256',json_encode(Phase7dPlan::fileMap($dir.'/uploads'),JSON_THROW_ON_ERROR))];
    return [new Phase7dRun($db,$dir.'/run',$dir.'/uploads',str_repeat('a',32),$pendingOnly,($pendingOnly||$approvedOnly)?$pin:null,$approvedOnly),$dir];
};
// Model a confirmed complete HTTP graph to execute the real cleanup adapter in memory.
$completed=static function(D7Pdo $db,Phase7dRun $run,string $dir):void{
    $get=static fn($name)=>(new ReflectionProperty($run,$name))->getValue($run);
    $set=static function($name,$value)use($run):void{(new ReflectionProperty($run,$name))->setValue($run,$value);};
    $ctx=$get('context');$plan=$run->plan();$onlyA=array_keys($plan)===['a'];$ctx['users']=$onlyA?['a'=>201]:['a'=>201,'b'=>202];$ctx['challenges']=$onlyA?['a'=>401]:['a'=>401,'b'=>402];
    foreach(['a'=>201,'b'=>202] as $s=>$uid){
        if(!isset($plan[$s]))continue;
        $lid=$uid+100;$rid=$s==='a'?101:103;
        $db->rows['users'][$uid]=['id'=>$uid,'email'=>$plan[$s]['email'],'role'=>'resident','verification_status'=>$s==='a'?'verified':'pending'];
        if($s==='a')$db->rows['residents'][101]['user_id']=$uid;
        else $db->rows['residents'][103]=['id'=>103,'user_id'=>$uid,'record_source'=>'online_registration','verification_status'=>'pending']+$plan[$s]['names'];
        $paths=[];foreach(['selfie_path'=>'face_verify','government_id_path'=>'id_verify'] as $field=>$folder){$name=hash('sha256',$uid.$field).'.png';$paths[$field]='uploads/'.$folder.'/'.$name;file_put_contents($dir.'/uploads/'.$folder.'/'.$name,Phase7dRun::png());}
        $db->rows['face_verification_logs'][$lid]=['id'=>$lid,'user_id'=>$uid,'verification_status'=>$s==='a'?'auto_approved':'pending','matched_resident_id'=>$s==='a'?101:null,'reviewed_by'=>null]+$paths;
        $db->rows['registration_submissions'][$lid]=['id'=>$lid,'user_id'=>$uid,'verification_log_id'=>$lid,'email'=>$plan[$s]['email']];
        $db->rows['admin_action_audit_logs'][$uid]=['id'=>$uid,'actor_user_id'=>$uid,'target_user_id'=>$uid,'action_type'=>$s==='a'?'resident_masterlist_auto_approved':'resident_registration_manual_review_required',
            'metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>$s==='a'?'approved':'pending_manual_review','method'=>$s==='a'?'automatic_four_field_masterlist':'manual_administrator_review'])];
        $db->rows['verification_timelines'][$uid]=['id'=>$uid,'user_id'=>$uid,'verification_log_id'=>$lid,'event_type'=>'verification_submitted'];
        $db->rows['registration_email_otps'][$ctx['challenges'][$s]]=['id'=>$ctx['challenges'][$s],'email'=>$plan[$s]['email'],'verified_at'=>'model','consumed_at'=>'model','attempts'=>0];
        $id=$uid+500;$r=['id'=>$id,'user_id'=>null,'recipient'=>$plan[$s]['email'],'type'=>'email','template_type'=>'registration_email_otp','retry_of_id'=>null,'retry_count'=>0];$db->rows['notification_logs'][$id]=$r;$ctx['delivery_receipts'][$id]=Phase7dPlan::rowHash($r);
    }
    $db->rows['verification_timelines'][999]=['id'=>999,'user_id'=>201,'verification_log_id'=>301,'event_type'=>'masterlist_auto_approved'];
    $db->rows['verification_review_logs'][999]=['id'=>999,'verification_log_id'=>301,'admin_id'=>null,'action'=>'auto_approved','previous_status'=>'pending','new_status'=>'auto_approved'];
    for($i=0;$i<($onlyA?4:8);++$i){$id=800+$i;$r=['id'=>$id,'scope'=>$i%2?'registration_email':'registration_submit','subject_key'=>$i%2?$plan[$i<4?'a':'b']['email']:'ip:'.hash('sha256','127.0.0.1'),'created_at'=>'model'];$db->rows['rate_limit_events'][$id]=$r;$ctx['rate_receipts'][$id]=Phase7dPlan::rowHash($r);}
    if($onlyA){
        foreach([901=>'Identity verification approved',902=>'Registration approved'] as $id=>$title)$db->rows['user_notifications'][$id]=['id'=>$id,'user_id'=>201,'title'=>$title];
        foreach([903=>['email','welcome_email',$plan['a']['email']],904=>['sms','sms_registration','09000000000'],905=>['email','verification_approved',$plan['a']['email']],906=>['sms','verification_approved','09000000000']] as $id=>[$type,$template,$recipient])
            $db->rows['notification_logs'][$id]=['id'=>$id,'user_id'=>201,'type'=>$type,'template_type'=>$template,'recipient'=>$recipient,'retry_of_id'=>null,'retry_count'=>0];
    }
    $set('context',$ctx);$set('next',count($onlyA?Phase7dRun::APPROVED_STEPS:Phase7dRun::STEPS));$set('last',FixtureDatabaseState::hashes($db->rows));
};
try{
    $db=new D7Pdo();$original=$db->rows;[$run,$dir]=$make($db);$run->seed();$ok(count($db->rows['residents'])===2&&!$db->tx);$ok($db->rows['admin_action_audit_logs']===$original['admin_action_audit_logs']);
    $ok($deny(fn()=>$run->seed()));$ok($deny(fn()=>$run->cleanup())&&$db->deletes===0);$ok($deny(fn()=>$run->begin('b_issue')));
    $run->begin('a_issue');$ok($deny(fn()=>$run->begin('a_issue')));$ok($deny(fn()=>$run->finish('a_issue',['confirmed'=>false])));$ok($deny(fn()=>$run->cleanup())&&$db->deletes===0);
    $ref='uploads/face_verify/'.str_repeat('b',64).'.png';$file=$dir.'/uploads/face_verify/'.str_repeat('b',64).'.png';file_put_contents($file,Phase7dRun::png());
    $ok(is_file(Phase7dPlan::imagePath($dir.'/uploads',$ref,hash('sha256',Phase7dRun::png()))));
    $ok($deny(fn()=>Phase7dPlan::imagePath($dir.'/uploads','uploads/../secret',hash('sha256',Phase7dRun::png()))));
    $ok($deny(fn()=>Phase7dPlan::imagePath($dir.'/uploads',$ref,str_repeat('0',64))));unlink($file);
    $db=new D7Pdo();$before=$db->rows;$db->failInsert=2;[$run]=$make($db);$ok($deny(fn()=>$run->seed()));$ok($db->rollbacks===1&&$db->rows===$before&&$db->deletes===0);
    $db=new D7Pdo();$db->failInsert=2;$db->rollbackFalse=true;[$run]=$make($db);$ok($deny(fn()=>$run->seed()));$ok($db->rollbacks===1&&$db->deletes===0);
    foreach(['commitFalse','commitThrows'] as $fault){$db=new D7Pdo();$db->$fault=true;[$run,$dir]=$make($db);$ok($deny(fn()=>$run->seed()));
        $lines=file($dir.'/run/journal.jsonl',FILE_IGNORE_NEW_LINES);$receipt=json_decode(end($lines),true);$ok($receipt['context']['uncertain']===true&&$db->rollbacks===0);$ok($deny(fn()=>$run->cleanup())&&$db->deletes===0);}
    $db=new D7Pdo();[$run,$dir]=$make($db);$run->seed();file_put_contents($dir.'/run/journal.jsonl','tampered');$ok($deny(fn()=>$run->begin('a_issue'))&&$db->deletes===0);
    $db=new D7Pdo();[$run,$dir]=$make($db);$run->seed();$completed($db,$run,$dir);$result=$run->cleanup();
    $ok($result['cleanup_committed']&&$result['original_rows_and_uploads_preserved']);$ok($db->rows['users']===[]&&$db->rows['residents']===[]&&$db->rows['registration_email_otps']===[]);
    $ok(count($db->rows['rate_limit_events'])===8&&count($db->rows['notification_logs'])===2&&isset($db->rows['admin_action_audit_logs'][88]));
    $count=$db->deletes;$ok($deny(fn()=>$run->cleanup())&&$db->deletes===$count);
    foreach(['failDelete','zeroAffected','commitFalse','commitThrows'] as $fault){$db=new D7Pdo();[$run,$dir]=$make($db);$run->seed();$completed($db,$run,$dir);$before=$db->rows;
        $db->$fault=$fault==='failDelete'?2:true;$ok($deny(fn()=>$run->cleanup()));
        $ok(count(glob($dir.'/uploads/face_verify/*.png'))===2&&count(glob($dir.'/uploads/id_verify/*.png'))===2);
        if(in_array($fault,['failDelete','zeroAffected'],true))$ok($db->rows===$before&&$db->rollbacks===1);
        else{$lines=file($dir.'/run/journal.jsonl',FILE_IGNORE_NEW_LINES);$r=json_decode(end($lines),true);$ok($r['context']['uncertain']===true&&$db->rollbacks===0);}
    }
    // A changed baseline between worker preflight and adapter capture must not
    // become the new cleanup baseline. Third factory argument injects that pin.
    $ok($deny(fn()=>$make(new D7Pdo(),true,true)));
    foreach([['AUTH_LOGIN',strtoupper(Phase7ePlan::scenarios(str_repeat('a',32))['b']['email'])],
        ['auth_login',Phase7ePlan::scenarios(str_repeat('a',32))['b']['email'].' ']] as [$scope,$subject]){
        $aliasDb=new D7Pdo();$aliasDb->rows['rate_limit_events'][90]=['id'=>90,'scope'=>$scope,'subject_key'=>$subject];
        $ok($deny(fn()=>$make($aliasDb,true))&&$aliasDb->inserts===0);
    }
    // Execute the real pending-only receipt sequence in memory, including native
    // owned-image/journal I/O. No native PDO connection or CGI process exists.
    $db=new D7Pdo();[$run,$dir]=$make($db,true);$before=$db->rows;$run->seed();
    $ok(array_keys($run->plan())===['b']&&count($db->rows['residents'])===1);
    $ok($deny(fn()=>$run->begin('a_issue'))&&$db->deletes===0);
    $p=$run->plan()['b'];$rate=800;
    $addRates=static function()use($db,$p,&$rate):void{foreach(['registration_submit','registration_email'] as $scope){$id=++$rate;$db->rows['rate_limit_events'][$id]=['id'=>$id,'scope'=>$scope,'subject_key'=>$scope==='registration_submit'?'ip:'.hash('sha256','127.0.0.1'):$p['email'],'created_at'=>'model'];}};
    $run->begin('b_issue');$addRates();
    $db->rows['registration_email_otps'][401]=['id'=>401,'email'=>$p['email'],'verified_at'=>null,'consumed_at'=>null,'attempts'=>0];
    $db->rows['notification_logs'][701]=['id'=>701,'user_id'=>null,'recipient'=>$p['email'],'type'=>'email','template_type'=>'registration_email_otp','retry_of_id'=>null,'retry_count'=>0];
    $ok($deny(fn()=>$run->finish('b_issue',['confirmed'=>true,'challenge_id'=>401])));
    $ok($deny(fn()=>$run->finish('b_issue',['confirmed'=>true,'challenge_id'=>'0401'])));
    $ok($deny(fn()=>$run->finish('b_issue',['confirmed'=>true,'challenge_id'=>'999'])));
    $run->finish('b_issue',['confirmed'=>true,'challenge_id'=>'401']);
    $run->begin('b_verify');$db->rows['registration_email_otps'][401]['verified_at']='model';$run->finish('b_verify',['confirmed'=>true]);
    $ok($deny(fn()=>$run->cleanup())&&$db->deletes===0);
    $run->begin('b_register');$addRates();$db->rows['registration_email_otps'][401]['consumed_at']='model';
    $db->rows['users'][201]=['id'=>201,'email'=>$p['email'],'role'=>'resident','verification_status'=>'pending'];
    $db->rows['residents'][102]=['id'=>102,'user_id'=>201,'record_source'=>'online_registration','verification_status'=>'pending']+$p['names'];
    $paths=[];foreach(['selfie_path'=>'face_verify','government_id_path'=>'id_verify'] as $field=>$folder){$name=hash('sha256','b-only'.$field).'.png';$paths[$field]='uploads/'.$folder.'/'.$name;file_put_contents($dir.'/uploads/'.$folder.'/'.$name,Phase7dRun::png());}
    $db->rows['face_verification_logs'][301]=['id'=>301,'user_id'=>201,'verification_status'=>'pending','matched_resident_id'=>null,'reviewed_by'=>null]+$paths;
    $db->rows['registration_submissions'][302]=['id'=>302,'user_id'=>201,'verification_log_id'=>301,'email'=>$p['email']];
    $db->rows['admin_action_audit_logs'][303]=['id'=>303,'actor_user_id'=>201,'target_user_id'=>201,'action_type'=>'resident_registration_manual_review_required',
      'metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>'pending_manual_review','method'=>'manual_administrator_review'])];
    $db->rows['verification_timelines'][304]=['id'=>304,'user_id'=>201,'verification_log_id'=>301,'event_type'=>'verification_submitted'];
    $db->rows['user_notifications'][305]=['id'=>305,'user_id'=>201,'title'=>'Registration submitted'];
    foreach([306=>['email','welcome_email',$p['email']],307=>['sms','sms_registration','09000000000']] as $nid=>[$type,$template,$to])$db->rows['notification_logs'][$nid]=['id'=>$nid,'user_id'=>201,'type'=>$type,'template_type'=>$template,'recipient'=>$to,'retry_of_id'=>null,'retry_count'=>0];
    $run->finish('b_register',['confirmed'=>true,'id'=>201]);
    foreach(['b_login','b_denials','b_logout'] as $step){$run->begin($step);$run->finish($step,['confirmed'=>true]);}
    $done=$run->cleanup();$ok($done['cleanup_committed']&&$db->deletes===11);
    $ok($db->rows['users']===[]&&$db->rows['residents']===[]&&$db->rows['registration_email_otps']===[]);
    $ok(count($db->rows['rate_limit_events'])===4&&count($db->rows['notification_logs'])===1&&$db->rows['admin_action_audit_logs']===$before['admin_action_audit_logs']);
    $ok(Phase7dPlan::fileMap($dir.'/uploads')===[]&&$done['retained_rate_events']===4&&$done['retained_inert_audits']===1);
    $deletes=$db->deletes;$ok($deny(fn()=>$run->cleanup())&&$db->deletes===$deletes);
    $db=new D7Pdo();[$run,$dir]=$make($db,false,false,true);$before=$db->rows;$run->seed();
    $ok(array_keys($run->plan())===['a']&&$db->inserts===1);
    foreach(Phase7fPlan::sentinels(str_repeat('a',32)) as $key=>$value)$ok($db->rows['residents'][101][$key]===$value);
    $ok($deny(fn()=>$run->begin('b_issue'))&&$db->deletes===0);
    $completed($db,$run,$dir);$done=$run->cleanup();$ok($done['cleanup_committed']&&$db->deletes===15);
    $ok($db->rows['users']===[]&&$db->rows['residents']===[]&&$db->rows['registration_email_otps']===[]);
    $ok(count($db->rows['rate_limit_events'])===4&&count($db->rows['notification_logs'])===1&&$db->rows['admin_action_audit_logs']===$before['admin_action_audit_logs']);
    $ok(Phase7dPlan::fileMap($dir.'/uploads')===[]);
    $db=new D7Pdo();$ok($deny(fn()=>$make($db,false,true,true))&&$db->inserts===0);
    $db=new D7Pdo();$ok($deny(fn()=>$make($db,true,false,true))&&$db->inserts===0);
    foreach(['unknown','delete_failure'] as $fault){
        $db=new D7Pdo();[$run,$dir]=$make($db,false,false,true);$run->seed();$completed($db,$run,$dir);$before=$db->rows;
        if($fault==='unknown')$db->rows['admin_action_audit_logs'][777]=['id'=>777,'actor_user_id'=>201,'target_user_id'=>201,'action_type'=>'unknown'];
        else $db->failDelete=1;
        $expected=$db->rows;$ok($deny(fn()=>$run->cleanup()));$ok($db->rows===$expected&&count(Phase7dPlan::fileMap($dir.'/uploads'))===2);
    }
    $db=new D7Pdo();$before=$db->rows;$db->sentinelMismatch=true;[$run]=$make($db,false,false,true);
    $ok($deny(fn()=>$run->seed()));$ok($db->rows===$before&&$db->rollbacks===1&&$db->deletes===0);
    echo "$n database-free Phase7D/7E/7F adapter checks passed.\n";
}finally{
    // Remove only exact newly created model paths; never resident/private runtime storage.
    foreach($owned as $dir){if(is_file($dir.'/run/journal.jsonl'))unlink($dir.'/run/journal.jsonl');rmdir($dir.'/run');
        foreach(['face_verify','id_verify'] as $folder){foreach(glob($dir.'/uploads/'.$folder.'/*.png') as $file)unlink($file);rmdir($dir.'/uploads/'.$folder);}rmdir($dir.'/uploads');rmdir($dir);}rmdir($root);
}
