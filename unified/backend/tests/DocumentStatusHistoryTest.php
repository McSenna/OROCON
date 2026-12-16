<?php
declare(strict_types=1);

namespace OroConnectDocumentHistorySynthetic {
    final class Response extends \RuntimeException {
        public function __construct(public bool $ok,public array $data,public int $status,public string $publicMessage) { parent::__construct(); }
    }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): never { throw new Response($ok,$data,$status,$message); }
    function oroconnect_require_session_user_id(): int {
        if ($GLOBALS['historyRole']===null) jsonResponse(false,'Unauthorized.',[],401);
        return $GLOBALS['historyActor'];
    }
    function oroconnect_require_admin(): array {
        $id=oroconnect_require_session_user_id();
        if ($GLOBALS['historyRole']!=='admin') jsonResponse(false,'Forbidden.',[],403);
        return ['id'=>$id,'role'=>'admin'];
    }
    function getDatabase(): \PDO { ++$GLOBALS['historyDbAccesses'];return $GLOBALS['historyDb']; }
    function error_log(string $message): bool { return true; }
}

namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    require_once __DIR__.'/../services/DocumentWorkflowService.php';
    if (!method_exists(DocumentWorkflowService::class,'statusHistory')) throw new RuntimeException('Missing authorized persisted document status history.');
    final class HistoryMemoryStatement extends PDOStatement {
        private array $rows=[];
        public function __construct(private HistoryMemoryPdo $db,private string $sql) {}
        public function execute(?array $params=null): bool {
            if ($this->db->fail) return false;
            $this->rows=$this->db->read($this->sql,$params ?? []);return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    }
    final class HistoryMemoryPdo extends PDO {
        public array $requests=[10=>['user_id'=>7,'status'=>'approved'],20=>['user_id'=>8,'status'=>'pending'],30=>['user_id'=>null,'status'=>'released']];
        public array $users=[1=>'admin',2=>'staff',7=>'resident',8=>'resident'];
        public array $verification=[1=>'unverified',2=>'pending',7=>'verified',8=>'verified'];
        public bool $fail=false;
        public array $queries=[];
        public array $events=[
            ['id'=>13,'document_request_id'=>10,'previous_status'=>'in_progress','new_status'=>'approved','created_at'=>'2026-01-02 09:00:00'],
            ['id'=>12,'document_request_id'=>10,'previous_status'=>'pending','new_status'=>'in_progress','created_at'=>'2026-01-02 09:00:00'],
            ['id'=>11,'document_request_id'=>10,'previous_status'=>null,'new_status'=>'pending','created_at'=>'2026-01-01 09:00:00'],
            ['id'=>21,'document_request_id'=>20,'previous_status'=>null,'new_status'=>'pending','created_at'=>'2026-01-01 09:00:00'],
        ];
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            $this->queries[]=$query;
            if (!str_starts_with(ltrim($query),'SELECT') || preg_match('/\b(?:INSERT|UPDATE|DELETE|FOR UPDATE)\b/i',$query)) throw new LogicException('History must be read-only.');
            return new HistoryMemoryStatement($this,$query);
        }
        public function read(string $sql,array $p): array {
            if (!str_contains($sql,'JOIN users viewer ON viewer.id=:actor_id')
                || !str_contains($sql,'LEFT JOIN document_request_status_log log ON log.document_request_id=dr.id')
                || !str_contains($sql,'ORDER BY log.created_at ASC,log.id ASC')) throw new LogicException('Unsafe history SQL contract.');
            $role=str_contains($sql,"viewer.role='admin'")?'admin':($p['role']??'resident');
            if ($role==='resident' && !str_contains($sql,'dr.user_id=:owner_id')) throw new LogicException('Missing owner scope.');
            if (preg_match('/SELECT\s+\*|dr\.admin_notes|log\.actor_id|metadata_json/i',$sql)) throw new LogicException('Private metadata selected.');
            $request=$this->requests[$p['request_id']] ?? null;
            if (!$request || ($this->users[$p['actor_id']] ?? null)!==$role
                || ($role==='resident' && $request['user_id']!==$p['owner_id'])) return [];
            $events=array_values(array_filter($this->events,static fn($e)=>$e['document_request_id']===$p['request_id']));
            usort($events,static fn($a,$b)=>[$a['created_at'],$a['id']]<=>[$b['created_at'],$b['id']]);
            $rows=[];
            foreach ($events ?: [null] as $event) $rows[]=['request_id'=>$p['request_id'],'current_status'=>$request['status'],
                'event_id'=>$event['id'] ?? null,'event_previous_status'=>$event['previous_status'] ?? null,
                'event_status'=>$event['new_status'] ?? null,'event_created_at'=>$event['created_at'] ?? null,
                'admin_notes'=>'PRIVATE SYNTHETIC NOTE','actor_id'=>1,'metadata_json'=>'PRIVATE'];
            return $rows;
        }
    }
    $checks=0;
    $check=static function(bool $ok,string $label) use (&$checks): void {
        if (!$ok) throw new RuntimeException('FAIL: '.$label);
        ++$checks;echo 'PASS: '.$label.PHP_EOL;
    };
    $db=new HistoryMemoryPdo();$before=[$db->requests,$db->events];
    $data=DocumentWorkflowService::statusHistory($db,7,10,false);
    $check(array_column($data['history'],'id')===['11','12','13'],'chronological history uses stable ID ordering for equal timestamps');
    $check($data['request_id']===10 && $data['current_status']==='approved' && $data['history_matches_current_status']===true,'current status and history come from one consistent read');
    $check(count($db->queries)===1,'one statement scopes ownership, current status and persisted events');
    $check(!str_contains(json_encode($data),'PRIVATE') && !str_contains(json_encode($data),'actor_id'),'explicit projection redacts notes, actors and metadata');
    $check(array_keys($data['history'][0])===['id','previous_status','status','created_at'],'only public transition fields are returned');
    $check($before===[$db->requests,$db->events],'reading history does not synthesize, duplicate or change records');
    foreach ([[7,20,false],[7,30,false],[8,10,false],[7,999,false],[1,10,false],[2,10,true],[7,10,true]] as [$actor,$id,$admin]) {
        try {DocumentWorkflowService::statusHistory($db,$actor,$id,$admin);throw new LogicException('Expected hidden request.');}
        catch (DocumentWorkflowException $e) {$check($e->httpStatus===404 && $e->data===[],'foreign, missing, unlinked or unauthorized request returns uniform 404');}
    }
    $check(count(DocumentWorkflowService::statusHistory($db,1,10,true)['history'])===3,'authorized administrator can read resident history');
    $check($db->verification[1]==='unverified' && count(DocumentWorkflowService::statusHistory($db,1,10,true)['history'])===3,'preserved unverified legacy admin remains allowed to read document history');
    $empty=DocumentWorkflowService::statusHistory($db,1,30,true);
    $check($empty['history']===[] && $empty['current_status']==='released' && !$empty['history_matches_current_status'],'legacy empty history preserves actual current status without fabricated events');
    $db->requests[10]['status']='released';$data=DocumentWorkflowService::statusHistory($db,7,10,false);
    $check(!$data['history_matches_current_status'] && $data['current_status']==='released' && count($data['history'])===3,'missing historical transitions are disclosed rather than invented');
    foreach ([DocumentWorkflowService::class,DocumentWorkflowException::class] as $class) class_alias($class,'OroConnectDocumentHistorySynthetic\\'.$class);
    $source=file_get_contents(__DIR__.'/../controllers/DocumentController.php');
    $source=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$source);
    eval('namespace OroConnectDocumentHistorySynthetic; use \\PDO; use \\PDOException; use \\Throwable;'.$source);
    $GLOBALS['historyDb']=$db;
    $call=static function(string $method,mixed $id=10,?string $role='resident',int $actor=7,string $verb='GET'): OroConnectDocumentHistorySynthetic\Response {
        $GLOBALS['historyRole']=$role;$GLOBALS['historyActor']=$actor;$GLOBALS['historyDbAccesses']=0;
        $_SERVER['REQUEST_METHOD']=$verb;$_GET=['request_id'=>$id,'admin'=>true,'user_id'=>8];
        try {OroConnectDocumentHistorySynthetic\DocumentController::$method();}
        catch (OroConnectDocumentHistorySynthetic\Response $response) {return $response;}
        throw new LogicException('Expected controller response.');
    };
    foreach (['getStatusHistory','getAdminStatusHistory'] as $method) {
        $response=$call($method,10,null);
        $check($response->status===401 && $GLOBALS['historyDbAccesses']===0,'anonymous history access denied before database handle');
        $response=$call($method,10,'admin',1,'POST');
        $check($response->status===405 && $GLOBALS['historyDbAccesses']===0,'history route accepts GET only');
    }
    foreach (['resident','staff','pending_admin_2fa'] as $role) {
        $response=$call('getAdminStatusHistory',10,$role,7);
        $check($response->status===403 && $GLOBALS['historyDbAccesses']===0,'non-admin cannot read administrator history route');
    }
    foreach ([null,0,-1,[], '1 OR 1=1'] as $id) {
        $response=$call('getStatusHistory',$id);
        $check($response->status===422 && $GLOBALS['historyDbAccesses']===0,'invalid request identifier rejected before persistence');
    }
    $response=$call('getStatusHistory',20);
    $check($response->status===404 && $response->data===[],'client owner/admin overrides cannot bypass resident ownership');
    $response=$call('getStatusHistory',999);
    $check($response->status===404 && $response->data===[],'missing request discloses no history');
    $check($call('getStatusHistory')->status===200 && $call('getAdminStatusHistory',30,'admin',1)->status===200,'both authorized API contracts are accessible');
    $db->fail=true;$response=$call('getStatusHistory');
    $check(!$response->ok && $response->status===503 && $response->data===[],'storage failure is an error without leaked partial history');
    $routes=require __DIR__.'/../routes/api.php';
    $check($routes['GET']['documents/history']===['DocumentController','getStatusHistory'] && $routes['GET']['admin/documents/history']===['DocumentController','getAdminStatusHistory'],'separate read-only resident and administrator routes are registered');
    echo "$checks database-free document status history checks passed.\n";
}
