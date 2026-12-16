<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/FixtureDatabaseState.php';
require_once __DIR__.'/Phase7cReconciliation.php';
require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';
require_once __DIR__.'/../../synthetic/apache/Phase7ePlan.php';
require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';

/** Dormant adapter. Constructed only by the separately authorized private worker. */
final class Phase7dRun
{
    public const STEPS=['a_issue','a_verify','a_register','a_replay','a_login','a_denials','a_logout',
        'b_issue','b_verify','b_register','b_login','b_denials','b_logout'];
    public const PENDING_STEPS=['b_issue','b_verify','b_register','b_login','b_denials','b_logout'];
    public const APPROVED_STEPS=['a_issue','a_verify','a_register','a_replay','a_login','a_denials','a_logout'];
    private array $baseline,$baseFiles,$last,$context,$images=[];
    private int $next=0;
    private string $pending='', $journalHash;
    private bool $complete=false;
    public function __construct(private PDO $pdo,private string $root,private string $uploads,private string $run,private bool $pendingOnly=false,?array $expectedBaseline=null,private bool $approvedOnly=false){
        if($pendingOnly&&$approvedOnly)Phase7dPlan::refuse();
        FixtureDatabaseState::identity($pdo);
        if(!is_dir($root)||is_link($root)||file_exists($root.'/journal.jsonl'))Phase7dPlan::refuse();
        $baselineRows=FixtureDatabaseState::read($pdo);
        if($pendingOnly||$approvedOnly)$this->assertLoginHistoryAbsent($baselineRows,$approvedOnly?Phase7fPlan::scenarios($run)['a']['email']:Phase7ePlan::scenarios($run)['b']['email']);
        $this->baseline=$this->last=FixtureDatabaseState::hashes($baselineRows);
        $this->baseFiles=Phase7dPlan::fileMap($uploads);
        if($pendingOnly||$approvedOnly){
            foreach(['row_baseline_sha256'=>$this->baseline,'upload_manifest_sha256'=>$this->baseFiles] as $key=>$state)
                if(!is_string($expectedBaseline[$key]??null)||!hash_equals($expectedBaseline[$key],hash('sha256',json_encode($state,JSON_THROW_ON_ERROR))))Phase7dPlan::refuse();
        }
        $this->context=['plan'=>$approvedOnly?Phase7fPlan::scenarios($run):($pendingOnly?Phase7ePlan::scenarios($run):Phase7dPlan::scenarios($run)),'seeds'=>[],'seed_hashes'=>[],'users'=>[],'challenges'=>[],
            'pending'=>false,'uncertain'=>false,'rate_receipts'=>[],'delivery_receipts'=>[]];
        $h=fopen($root.'/journal.jsonl','x+b');if(!$h)Phase7dPlan::refuse();fclose($h);$this->journalHash=hash('sha256','');$this->persist('baseline');
    }
    private function persist(string $stage):void{
        $p=$this->root.'/journal.jsonl';$h=fopen($p,'r+b');if(!$h)Phase7dPlan::refuse();
        try{if(!flock($h,LOCK_EX)||!hash_equals($this->journalHash,hash('sha256',stream_get_contents($h))))Phase7dPlan::refuse();
            $bytes=json_encode(['stage'=>$stage,'run'=>$this->run,'context'=>$this->context,'baseline'=>$this->baseline,
                'files'=>$this->baseFiles,'last'=>$this->last,'images'=>$this->images,'pending'=>$this->pending],JSON_THROW_ON_ERROR)."\n";
            fseek($h,0,SEEK_END);if(fwrite($h,$bytes)!==strlen($bytes)||!fflush($h)||(($this->pendingOnly||$this->approvedOnly)&&!fsync($h)))Phase7dPlan::refuse();
            rewind($h);$this->journalHash=hash('sha256',stream_get_contents($h));
        }finally{flock($h,LOCK_UN);fclose($h);}
    }
    public function plan():array{return $this->context['plan'];}
    private function assertLoginHistoryAbsent(array $rows,string $email):void{
        Phase7ePlan::assertLoginHistoryAbsent($rows,$email);
        // Same SQL comparison semantics as LoginThrottleService's successful-login
        // DELETE: include collation aliases, rather than approximating them in PHP.
        $q=$this->pdo->prepare("SELECT id FROM rate_limit_events WHERE scope='auth_login' AND subject_key=? LIMIT 1");
        if(!$q->execute([$email])||$q->fetchColumn()!==false)Phase7dPlan::refuse();
    }
    private function steps():array{return $this->approvedOnly?self::APPROVED_STEPS:($this->pendingOnly?self::PENDING_STEPS:self::STEPS);}
    private function inventory(array $rows):array{
        if(!$this->pendingOnly&&!$this->approvedOnly)return Phase7dPlan::inventory($this->baseline,$rows,$this->context);
        $inv=$this->approvedOnly?Phase7fPlan::inventory($this->baseline,$rows,$this->context):Phase7ePlan::inventory($this->baseline,$rows,$this->context);
        require_once __DIR__.'/Phase7dRecoveryPlan.php';
        Phase7dRecoveryPlan::assertSemanticReferences($rows,$inv['owned']);
        return $inv;
    }
    public function seed():void{
        if($this->context['seeds']!==[])Phase7dPlan::refuse();
        require_once __DIR__.'/../../services/ResidentMatchingService.php';
        foreach($this->plan() as $p){
            foreach(['users','registration_email_otps'] as $t){$q=$this->pdo->prepare('SELECT id FROM '.$t.' WHERE email=?');$q->execute([$p['email']]);if($q->fetchColumn()!==false)Phase7dPlan::refuse();}
            foreach([$p['names'],$p['candidate']] as $names)if(ResidentMatchingService::classify($this->pdo,$names)['candidate_count']!==0)Phase7dPlan::refuse();
        }
        $guard=FixtureRollbackGuard::begin($this->pdo);$attempted=false;
        try{
            if(FixtureDatabaseState::hashes($guard->before())!==$this->baseline)Phase7dPlan::refuse();
            $q=$this->pdo->prepare($this->approvedOnly
                ?"INSERT INTO residents(first_name,middle_name,last_name,suffix,address,house_no,birthdate,user_id,contact_number,record_source,masterlist_status,verification_status) VALUES(?,?,?,?,?,?,?,NULL,'09000000000','admin_entry','active','pending')"
                :"INSERT INTO residents(first_name,middle_name,last_name,suffix,user_id,contact_number,record_source,masterlist_status,verification_status) VALUES(?,?,?,?,NULL,'09000000000','admin_entry','active','pending')");
            foreach($this->plan() as $s=>$p){$values=array_values($p['candidate']);if($this->approvedOnly)$values=array_merge($values,array_values(Phase7fPlan::sentinels($this->run)));if(!$q->execute($values)||$q->rowCount()!==1)Phase7dPlan::refuse();$this->context['seeds'][$s]=(int)$this->pdo->lastInsertId();}
            $rows=FixtureDatabaseState::read($this->pdo,true);
            foreach($this->context['seeds'] as $s=>$id){
                if($this->approvedOnly)foreach(Phase7fPlan::sentinels($this->run) as $field=>$expected)if(($rows['residents'][$id][$field]??null)!==$expected)Phase7dPlan::refuse();
                $this->context['seed_hashes'][$s]=Phase7dPlan::rowHash($rows['residents'][$id]);
            }
            $inventory=$this->inventory($rows);Phase7bCleanupGuard::assertBacklinks($this->pdo,$inventory['owned']);
            $this->last=FixtureDatabaseState::hashes($rows);$this->context['uncertain']=true;$this->persist('seed_ids_before_commit');
            $guard->assertOriginal();$attempted=true;if(!$this->pdo->commit()||$this->pdo->inTransaction())Phase7dPlan::refuse();
            if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($this->pdo))!==$this->last)Phase7dPlan::refuse();
            $this->context['uncertain']=false;$this->persist('seed_committed');
        }catch(Throwable $e){if(!$attempted){$guard->finish();$this->persist('seed_rolled_back');}else{$this->context['uncertain']=true;$this->persist('seed_commit_uncertain');}throw $e;}
    }
    public function begin(string $step):void{
        if($this->complete||$this->pending!==''||$this->context['uncertain']||($this->context['seeds']===[])||($step!==($this->steps()[$this->next]??null)))Phase7dPlan::refuse();
        if(($this->pendingOnly&&$step==='b_login')||($this->approvedOnly&&$step==='a_login')){
            $rows=FixtureDatabaseState::read($this->pdo);
            if(FixtureDatabaseState::hashes($rows)!==$this->last)Phase7dPlan::refuse();
            $this->assertLoginHistoryAbsent($rows,$this->plan()[$this->approvedOnly?'a':'b']['email']);
        }
        $this->pending=$step;$this->context['pending']=true;$this->persist('http_started');
    }
    public function finish(string $step,array $facts):void{
        if($this->pending!==$step||($facts['confirmed']??false)!==true)Phase7dPlan::refuse();
        $s=$step[0];$part=substr($step,2);$rows=FixtureDatabaseState::read($this->pdo);
        $restore=[];
        if(in_array($part,['verify','register'],true)){
            $challenge=$this->context['challenges'][$s]??0;
            $restore['registration_email_otps'][$challenge]=[$part==='verify'?'verified_at':'consumed_at'=>null];
            if($part==='register'&&$s==='a')$restore['residents'][$this->context['seeds']['a']]=['user_id'=>null];
        }
        Phase7dPlan::assertTransition($this->last,$rows,$restore,in_array($part,['issue','register'],true));
        if(in_array($part,['issue','register'],true)){
            if(($this->pendingOnly||$this->approvedOnly)&&$part==='issue'){
                $wire=$facts['challenge_id']??null;$id=null;
                if(!is_string($wire)||!preg_match('/^[1-9][0-9]{0,19}$/D',$wire))Phase7dPlan::refuse();
                // Preserve the HTTP ID. Acquire the receipt ID from the actual
                // database row key, never by coercing the client's wire value.
                foreach(array_keys($rows['registration_email_otps']) as $rowId)
                    if((string)$rowId===$wire){$id=$rowId;break;}
            }else $id=$facts['id']??null;
            if(!is_int($id)||$id<1)Phase7dPlan::refuse();
            $target=$part==='issue'?'challenges':'users';if(isset($this->context[$target][$s]))Phase7dPlan::refuse();$this->context[$target][$s]=$id;
            $rates=array_diff_key($rows['rate_limit_events'],$this->last['rate_limit_events']);
            if(count($rates)!==2)Phase7dPlan::refuse();$types=[];
            foreach($rates as $rid=>$r){$expected=$r['scope']==='registration_submit'?'ip:'.hash('sha256','127.0.0.1'):$this->plan()[$s]['email'];
                if(!in_array($r['scope'],['registration_submit','registration_email'],true)||$r['subject_key']!==$expected||isset($types[$r['scope']]))Phase7dPlan::refuse();
                $types[$r['scope']]=true;$this->context['rate_receipts'][$rid]=Phase7dPlan::rowHash($r);}
            if($part==='issue'){
                $delivery=array_filter(array_diff_key($rows['notification_logs'],$this->last['notification_logs']),static fn($r)=>($r['user_id']??null)===null);
                if(count($delivery)!==1)Phase7dPlan::refuse();foreach($delivery as $rid=>$r)if($r['recipient']!==$this->plan()[$s]['email'])Phase7dPlan::refuse();else $this->context['delivery_receipts'][$rid]=Phase7dPlan::rowHash($r);
            }
        }
        $this->context['pending']=false;
        $this->inventory($rows);$this->last=FixtureDatabaseState::hashes($rows);
        if($part==='verify'){$c=$rows['registration_email_otps'][$this->context['challenges'][$s]];if($c['verified_at']===null||$c['consumed_at']!==null)Phase7dPlan::refuse();}
        $this->recordImages($rows);$this->pending='';++$this->next;$this->persist('http_confirmed');
    }
    private function recordImages(array $rows):void{
        $ids=array_values($this->context['users']);$root=realpath($this->uploads);
        foreach($rows['face_verification_logs'] as $r){if(!in_array((int)$r['user_id'],$ids,true))continue;
            foreach(['selfie_path','government_id_path'] as $field){$ref=$r[$field];if(!preg_match('#^uploads/(face_verify|id_verify)/[a-f0-9]{64}\.png$#D',$ref))Phase7dPlan::refuse();
                $p=Phase7dPlan::imagePath($this->uploads,$ref,hash('sha256',self::png()));
                $key=hash('sha256',substr($p,strlen($root)));$hash=hash_file('sha256',$p);
                if(isset($this->baseFiles[$key])||$hash!==hash('sha256',self::png()))Phase7dPlan::refuse();$this->images[$ref]=['key'=>$key,'hash'=>$hash];
            }
        }
        $actual=Phase7dPlan::fileMap($this->uploads);$expected=$this->baseFiles;foreach($this->images as $image)$expected[$image['key']]=$image['hash'];ksort($expected);if($actual!==$expected)Phase7dPlan::refuse();
    }
    public static function png():string{
        $chunk=static fn($t,$b)=>pack('N',strlen($b)).$t.$b.pack('N',crc32($t.$b));$row="\0".str_repeat("\x0c\x53\x31",2);
        return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',2,2,8,2,0,0,0)).$chunk('IDAT',gzcompress($row.$row)).$chunk('IEND','');
    }
    public function cleanup():array{
        if($this->complete||$this->pending!==''||$this->context['pending']||$this->context['uncertain']||$this->next!==count($this->steps()))Phase7dPlan::refuse();
        FixtureDatabaseState::identity($this->pdo);$guard=FixtureRollbackGuard::begin($this->pdo);$attempted=false;
        try{
            $rows=$guard->before();if(FixtureDatabaseState::hashes($rows)!==$this->last)Phase7dPlan::refuse();
            $inventory=$this->inventory($rows);$this->recordImages($rows);
            $scenarioCount=count($this->plan());
            if(count($this->images)!==2*$scenarioCount||count($inventory['retained']['rate_limit_events']??[])!==4*$scenarioCount||count($inventory['retained']['notification_logs']??[])!==$scenarioCount)Phase7dPlan::refuse();
            Phase7bCleanupGuard::assertBacklinks($this->pdo,$inventory['owned']);$this->persist('cleanup_preview_validated');
            foreach(Phase7dPlan::DELETE_ORDER as $table)foreach($inventory['owned'][$table]??[] as $id){$q=$this->pdo->prepare('DELETE FROM `'.$table.'` WHERE id=?');if(!$q->execute([$id])||$q->rowCount()!==1)Phase7dPlan::refuse();}
            $expected=$this->baseline;foreach($inventory['retained'] as $t=>$items){$expected[$t]+=$items;ksort($expected[$t],SORT_NUMERIC);}ksort($expected);
            if(FixtureDatabaseState::hashes(FixtureDatabaseState::read($this->pdo,true))!==$expected)Phase7dPlan::refuse();
            $guard->assertOriginal();$attempted=true;$this->context['uncertain']=true;$this->persist('cleanup_commit_attempted');
            if(!$this->pdo->commit()||$this->pdo->inTransaction()||FixtureDatabaseState::hashes(FixtureDatabaseState::read($this->pdo))!==$expected)Phase7dPlan::refuse();
        }catch(Throwable $e){if(!$attempted){$guard->finish();$this->persist('cleanup_rolled_back');}else{$this->context['uncertain']=true;$this->persist('cleanup_commit_uncertain');}throw $e;}
        foreach($this->images as $ref=>$image){$path=Phase7dPlan::imagePath($this->uploads,$ref,$image['hash']);
            if(hash_file('sha256',$path)!==$image['hash']||!unlink($path))Phase7dPlan::refuse();}
        $files=Phase7dPlan::fileMap($this->uploads);if($files!==$this->baseFiles)Phase7dPlan::refuse();
        $this->context['uncertain']=false;$this->complete=true;$this->persist('cleanup_complete');
        return ['cleanup_committed'=>true,'owned_accounts_absent'=>true,'original_rows_and_uploads_preserved'=>true,'retained_rate_events'=>4*$scenarioCount,'retained_inert_audits'=>$scenarioCount];
    }
}
