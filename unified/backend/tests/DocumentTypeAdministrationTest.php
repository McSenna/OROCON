<?php
declare(strict_types=1);

namespace OroConnectDocumentTypesSynthetic {
    final class Response extends \RuntimeException {
        public function __construct(public bool $ok,public array $data,public int $status,public string $publicMessage) { parent::__construct(); }
    }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void {
        // A real response exits. Preserve the first terminal response if a
        // controller's Throwable handler encounters this test-only exception.
        $GLOBALS['documentTypeResponse'] ??= new Response($ok,$data,$status,$message);
        throw $GLOBALS['documentTypeResponse'];
    }
    function getDatabase(): \PDO { $GLOBALS['documentTypePdo']->accesses++;return $GLOBALS['documentTypePdo']; }
    function oroconnect_require_admin(): array {
        $role=$GLOBALS['documentTypeRole'];
        if ($role!=='admin') jsonResponse(false,'Unauthorized.',[],$role===null?401:403);
        return ['id'=>1,'role'=>'admin'];
    }
    function oroconnect_require_session_user_id(): int { return 44; }
    function error_log(string $message): bool { return true; }
}

namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    require_once __DIR__.'/../services/DocumentRequestCatalog.php';
    class_alias(DocumentRequestCatalog::class,'OroConnectDocumentTypesSynthetic\\DocumentRequestCatalog');
    // Evaluate the real controller, excluding all configuration/provider imports.
    // Every executed database call is handled by the constructor-free PDO below.
    $source=file_get_contents(__DIR__.'/../controllers/DocumentController.php');
    $source=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$source);
    eval('namespace OroConnectDocumentTypesSynthetic; use \\PDO; use \\PDOException; use \\Throwable;'.$source);

    final class DocumentTypeMemoryStatement extends PDOStatement {
        private array $rows=[];private int $affected=0;
        public function __construct(private DocumentTypeMemoryPdo $pdo,private string $sql) {}
        public function execute(?array $params=null): bool { [$this->rows,$this->affected]=$this->pdo->run($this->sql,$params??[]);return true; }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows)?:false; }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
        public function fetchColumn(int $column=0): mixed { $row=array_shift($this->rows);return $row===null?false:array_values($row)[$column]; }
        public function rowCount(): int { return $this->affected; }
    }
    final class DocumentTypeMemoryPdo extends PDO {
        public array $types=[];public array $history=[];public array $writes=[];public int $accesses=0;private int $last=100;
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false { return new DocumentTypeMemoryStatement($this,$query); }
        public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false { $s=$this->prepare($query);$s->execute();return $s; }
        public function lastInsertId(?string $name=null): string|false { return (string)$this->last; }
        public function run(string $sql,array $params): array {
            $sql=preg_replace('/\s+/',' ',trim($sql));$p=[];
            foreach ($params as $key=>$value) $p[ltrim((string)$key,':')]=$value;
            if (str_starts_with($sql,'SELECT')) {
                if (str_contains($sql,'FROM document_requests')) return [array_values(array_filter($this->history,static fn($r)=>$r['user_id']===$p['user_id'])),0];
                if (!str_contains($sql,'FROM document_types')) throw new RuntimeException('Unexpected read.');
                $rows=array_values($this->types);
                if (str_contains($sql,'WHERE id')) $rows=array_values(array_filter($rows,static fn($r)=>$r['id']===$p['id']));
                if (str_contains($sql,'is_active=1')) $rows=array_values(array_filter($rows,static fn($r)=>(int)$r['is_active']===1));
                if (str_starts_with($sql,'SELECT 1')) $rows=array_map(static fn()=>[1],$rows);
                return [$rows,0];
            }
            if (str_starts_with($sql,'INSERT INTO document_types')) {
                foreach ($this->types as $row) if (strcasecmp($row['name'],$p['name'])===0) throw new PDOException('Duplicate synthetic name.',23000);
                $id=++$this->last;$this->types[$id]=['id'=>$id,'name'=>$p['name'],'description'=>$p['description'],'is_active'=>1];
                $this->writes[]=$sql;return [[],1];
            }
            if (str_starts_with($sql,'UPDATE document_types')) {
                if (!isset($this->types[$p['id']])) return [[],0];
                foreach (['name','description','is_active'] as $field) if (array_key_exists($field,$p)) $this->types[$p['id']][$field]=$p[$field];
                $this->writes[]=$sql;return [[],1];
            }
            throw new RuntimeException('Unexpected mutation.');
        }
    }
    $pdo=new DocumentTypeMemoryPdo();$GLOBALS['documentTypePdo']=$pdo;$GLOBALS['documentTypeRole']='admin';
    $canonical=['Barangay Business Clearance','Barangay Certification','Certificate of Indigency'];
    foreach ($canonical as $i=>$name) $pdo->types[$i+11]=['id'=>$i+11,'name'=>$name,'description'=>'Original','is_active'=>1];
    $pdo->types[70]=['id'=>70,'name'=>'Barangay Clearance','description'=>'Legacy','is_active'=>1];
    $pdo->history=[['id'=>90,'user_id'=>44,'document_type'=>'Barangay Clearance','purpose'=>'Historical purpose','status'=>'released'],
        ['id'=>91,'user_id'=>44,'document_type'=>'Barangay Certification','purpose'=>'Employment Requirement','status'=>'pending']];
    $baselineTypes=$pdo->types;$baselineHistory=$pdo->history;
    $checks=0;$failures=[];
    $check=static function(bool $ok,string $label)use(&$checks,&$failures): void { $checks++;if (!$ok) $failures[]=$label; };
    $request=static function(string $method,array $input=[],string $verb='POST')use($pdo): \OroConnectDocumentTypesSynthetic\Response {
        $GLOBALS['documentTypeResponse']=null;$_POST=$input;$_SERVER['REQUEST_METHOD']=$verb;
        try { \OroConnectDocumentTypesSynthetic\DocumentController::$method(); }
        catch (\OroConnectDocumentTypesSynthetic\Response $r) { return $r; }
        throw new RuntimeException('Controller did not return a response.');
    };
    foreach ($baselineTypes as $id=>$row) {
        foreach (['Arbitrary service','Barangay Certification',strtolower($row['name'])] as $replacement) {
            if ($replacement===$row['name']) continue;
            $pdo->types=$baselineTypes;$pdo->writes=[];
            $r=$request('updateDocumentType',['id'=>$id,'name'=>$replacement,'description'=>'Changed']);
            $check($r->status===422 && isset($r->data['errors']['name']),'rename rejected for '.$row['name']);
            $check($pdo->types===$baselineTypes && $pdo->writes===[],'rename preserves ids and stored identities');
        }
        $pdo->types=$baselineTypes;
        $r=$request('updateDocumentType',['id'=>$id,'name'=>$row['name'],'description'=>'  Updated description  ']);
        $check($r->ok && $pdo->types[$id]===array_replace($row,['description'=>'Updated description']),'description edit preserves identity and activation');
        $r=$request('updateDocumentType',['id'=>$id,'description'=>'Description only']);
        $check($r->ok && $pdo->types[$id]['name']===$row['name'] && $pdo->types[$id]['description']==='Description only','description-only update works');
    }
    $pdo->types=$baselineTypes;$pdo->writes=[];$pdo->accesses=0;
    foreach (['Unsupported service','Barangay Clearance'] as $name) {
        $r=$request('createDocumentType',['name'=>$name,'description'=>'Unsupported']);
        $check($r->status===422 && isset($r->data['errors']['name']),'unsupported creation rejected');
    }
    $check($pdo->types===$baselineTypes && $pdo->writes===[] && $pdo->accesses===0,'unsupported creation never accesses database');
    foreach ($canonical as $name) {
        $pdo->types=[];
        $r=$request('createDocumentType',['name'=>' '.strtolower($name).' ','description'=>'Description']);
        $created=$pdo->types[$r->data['id']??0]??[];
        $check($r->ok && ($created['name']??null)===$name && ($created['is_active']??null)===1,'canonical creation retains active default and exact name');
        $pdo->types[$created['id']]['is_active']=0;
        $r=$request('createDocumentType',['name'=>$name]);$check($r->status===409,'duplicate canonical creation refused');
        $check($pdo->types[$created['id']]['is_active']===0,'duplicate creation does not silently reactivate a service');
    }
    $pdo->types=$baselineTypes;
    $r=$request('getAdminDocumentTypes',[],'GET');
    $check(($r->data['supported_services']??null)===$canonical,'admin receives supported creation choices');
    foreach ($r->data['document_types']??[] as $type) {
        $supported=in_array($type['name'],$canonical,true);
        $check(($type['is_supported']??null)===$supported && ($type['is_requestable']??null)===$supported && ($type['name_editable']??null)===false,'admin distinguishes supported and legacy records');
    }
    foreach ([11,12,13] as $id) {
        $r=$request('updateDocumentTypeStatus',['id'=>$id,'is_active'=>false]);$check($r->ok,'canonical deactivation remains allowed');
        $r=$request('getDocumentTypes',[],'GET');$check(!in_array($id,array_column($r->data['document_types']??[],'id'),true),'inactive service hidden');
        $r=$request('updateDocumentTypeStatus',['id'=>$id,'is_active'=>true]);$check($r->ok,'canonical reactivation remains allowed');
        $r=$request('getDocumentTypes',[],'GET');$check(in_array($id,array_column($r->data['document_types']??[],'id'),true),'reactivation retains stable id');
    }
    foreach ([false,true] as $active) {
        $r=$request('updateDocumentTypeStatus',['id'=>70,'is_active'=>$active]);$check($r->ok,'legacy activation controls retained');
        $r=$request('getDocumentTypes',[],'GET');$check(!in_array(70,array_column($r->data['document_types']??[],'id'),true),'legacy never presented as requestable');
    }
    $resolve=new ReflectionMethod(\OroConnectDocumentTypesSynthetic\DocumentController::class,'resolveDocumentType');
    foreach ($canonical as $i=>$name) {
        foreach ([['document_type'=>$name],['document_type_id'=>$i+11]] as $input) {
            $resolved=$resolve->invoke(null,$pdo,$input);
            $check($resolved['ok'] && $resolved['name']===$name,'three services retain name/id request compatibility');
            $check(!in_array('Barangay Clearance',$resolved['allowed'],true),'request validation never advertises unsupported types');
        }
    }
    $before=$pdo->types;
    foreach ([['name'=>[]],['name'=>$canonical[0],'description'=>[]],['name'=>$canonical[0],'description'=>str_repeat('x',5001)]] as $payload) {
        $r=$request('createDocumentType',$payload);
        $check($r->status===422 && $pdo->types===$before,'malformed creation cannot change services');
    }
    foreach ([['id'=>11],['id'=>11,'is_active'=>null],['id'=>11,'is_active'=>'invalid']] as $payload) {
        $r=$request('updateDocumentTypeStatus',$payload);$check($r->status===422 && $pdo->types===$before,'invalid activation payload cannot deactivate a service');
    }
    foreach ([null,'resident'] as $role) foreach (['getAdminDocumentTypes','createDocumentType','updateDocumentType','updateDocumentTypeStatus'] as $method) {
        $GLOBALS['documentTypeRole']=$role;$pdo->accesses=0;$before=$pdo->types;
        $r=$request($method,['id'=>11,'name'=>$canonical[0],'description'=>'Unauthorized','is_active'=>false],$method==='getAdminDocumentTypes'?'GET':'POST');
        $check($r->status===($role===null?401:403) && $pdo->accesses===0 && $pdo->types===$before,'unauthorized '.$method.' refused before database access');
    }
    $GLOBALS['documentTypeRole']='admin';$GLOBALS['documentTypeResponse']=null;$_SERVER['REQUEST_METHOD']='GET';
    try { \OroConnectDocumentTypesSynthetic\DocumentController::getMyRequests(44); }
    catch (\OroConnectDocumentTypesSynthetic\Response $r) {
        $check($r->ok && $r->data['requests']===$baselineHistory,'resident tracking keeps historical names, purposes and statuses');
    }
    $check($pdo->history===$baselineHistory,'all administration leaves historical request records unchanged');
    foreach ($failures as $failure) echo 'FAIL: '.$failure.PHP_EOL;
    echo $checks.' document-type controller checks; '.count($failures)." failures (memory PDO only).\n";
    exit($failures?1:0);
}
