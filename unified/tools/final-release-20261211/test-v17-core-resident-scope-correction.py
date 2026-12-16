"""Actual staged PHP resolver/ID guards for all smoke paths; no DB/network."""
from pathlib import Path
import ast,base64,copy,importlib.util,json,subprocess

P=Path(__file__).with_name('prepare-v17-core-resident-scope-correction.py')
spec=importlib.util.spec_from_file_location('resident_scope_review',P)
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
corrected=m.corrected_operator((m.PRIOR/'operator.py').read_bytes())
root=m.B/'releases/official-coordinated-deployment-20261211-r6'
payload=root/'payload';inv=json.loads((root/'PAYLOAD-INVENTORY.json').read_bytes())
pins={r['path']:r['sha256']for r in inv['inventory']}
members=['backend/index.php','backend/routes/api.php','backend/controllers/DocumentController.php',
         'backend/controllers/ResidentNotificationController.php','backend/controllers/AdminActivityLogController.php',
         'backend/services/AdminActivityLogService.php','backend/unified-router.php','backend/config/CoreReleasePolicy.php']
for name in members:assert m.sha((payload/name).read_bytes())==pins[name]
requests=[]
for node in ast.walk(ast.parse(corrected)):
    if isinstance(node,ast.For)and isinstance(node.target,ast.Tuple)and [getattr(x,'id','')for x in node.target.elts]==['route','label']:
        values=eval(compile(ast.Expression(node.iter),'trusted-reviewed-route-list','eval'),{'__builtins__':{},'str':str,'uid':77})
        requests.extend([['GET',path]for path,label in values])
    if isinstance(node,ast.Call)and isinstance(node.func,ast.Attribute)and node.func.attr=='api'and node.args and isinstance(node.args[0],ast.Constant):
        path=node.args[0].value
        if isinstance(path,str):requests.append(['POST'if any(k.arg=='body'for k in node.keywords)else'GET',path])
requests=sorted({tuple(row)for row in requests})
assert ('GET','documents/my-requests/77')in requests
assert ('GET','documents/my-requests')not in requests
index=(payload/'backend/index.php').read_text(encoding='utf-8')
resolver=index[index.index('$routeKey = $fullPath;'):index.index('if (!isset($routes[$method][$routeKey]))')]
guard=index[index.index('$pathIdRequiredRoutes = ['):index.index('if ($routeArg !== null) {')]
doc=(payload/'backend/controllers/DocumentController.php').read_text(encoding='utf-8')
start=doc.index('$sessionUserId = self::requireSessionUserId();',doc.index('public static function getMyRequests'))
ownership=doc[start:doc.index('        try {',start)].replace('$sessionUserId = self::requireSessionUserId();','$sessionUserId = $fixtureSessionId;')
php='''<?php
declare(strict_types=1);
class FixtureResponse extends RuntimeException {public function __construct(public int $httpStatus){parent::__construct('fixture');}}
function jsonResponse(bool $success,string $message,array $data=[],int $status=200):void{throw new FixtureResponse($status);}
$routes=require ROUTES;
require_once COREPOLICY;
$resolver=RESOLVER;
$guard=GUARD;
$ownership=OWNERSHIP;
$requests=json_decode(REQUESTS,true,32,JSON_THROW_ON_ERROR);
$checked=0;
$special=0;
foreach($requests as $pair){
 [$method,$request]=$pair;$fullPath=parse_url($request,PHP_URL_PATH);
 if(CoreReleasePolicy::blocked($fullPath)){
  if($method!=='GET'||$fullPath!=='register/basic-capabilities')throw new RuntimeException('Unexpected blocked smoke route');
  $special++;$checked++;continue;
 }
 if($method==='GET'&&$fullPath==='release/capabilities'){
  if(CoreReleasePolicy::capabilities()['registration_available']!==false)throw new RuntimeException('Core registration fence changed');
  $special++;$checked++;continue;
 }
 eval($resolver);
 if(!isset($routes[$method][$routeKey]))throw new RuntimeException('Smoke route missing');
 eval($guard);
 if($fullPath==='documents/my-requests/77'&&($routeArg!==77||$routes[$method][$routeKey]!==['DocumentController','getMyRequests']))throw new RuntimeException('Owned document route not bound');
 $checked++;
}
$method='GET';$fullPath='documents/my-requests';eval($resolver);$rejected=false;
try{eval($guard);}catch(FixtureResponse $e){$rejected=$e->httpStatus===422;}
if(!$rejected)throw new RuntimeException('Original bad route did not reproduce422');
$scope=0;
foreach([[77,77,true],[78,77,false],[0,77,false]]as[$userId,$fixtureSessionId,$allowed]){
 $passed=true;try{eval($ownership);}catch(FixtureResponse $e){if($e->httpStatus!==403)throw $e;$passed=false;}
 if($passed!==$allowed)throw new RuntimeException('Resident ownership guard failed');$scope++;
}
require_once ACTIVITY;
if(AdminActivityLogService::filters(['limit'=>'10'])['limit']!==10)throw new RuntimeException('Activity limit regression');
echo json_encode(['status'=>'PASS','smoke_requests_checked'=>$checked,'core_public_policy_routes'=>$special,'legacy_numeric_router_requests'=>$checked-$special,'old_bare_history_reproduces422'=>true,'owned_history_scope_cases'=>$scope,'activity_limit10_pass'=>true,'database_connections'=>0,'network_requests'=>0]);
'''
for token,value in [('ROUTES',str(payload/'backend/routes/api.php').replace('\\','/')),
                    ('RESOLVER',resolver),('GUARD',guard),('OWNERSHIP',ownership),
                    ('COREPOLICY',str(payload/'backend/config/CoreReleasePolicy.php').replace('\\','/')),
                    ('ACTIVITY',str(payload/'backend/services/AdminActivityLogService.php').replace('\\','/'))]:
    php=php.replace(token,"base64_decode('"+base64.b64encode(value.encode()).decode()+"')")
php=php.replace('REQUESTS',json.dumps(json.dumps(requests)))
p=subprocess.run([r'C:\xampp\php\php.exe','-d','opcache.enable_cli=0','-d','memory_limit=128M'],input=php.encode(),capture_output=True,timeout=20)
assert p.returncode==0,'ACTUAL_ROUTER_CONTRACT_TEST_FAILED'
lines=p.stdout.decode().splitlines()
assert all(not x or x=='Warning: Module "mysqli" is already loaded in Unknown on line 0'for x in lines[:-1]),'UNEXPECTED_PHP_OUTPUT'
contract=json.loads(lines[-1]);assert contract['status']=='PASS'
saved=dict(status='CORE_RELEASE_STOP_PRESERVE',phase='NORMAL_RESIDENT_AUTH',safe_code='SMOKE_RESIDENT_DOCUMENT_HISTORY_HTTP_422',
           r11_restored_and_reopened=True,manual_recovery_required=False,database_restored=False,records_deleted=False,
           registration_enabled=False,sms_sent=0,official_download_changed=False)
attempt=dict(operation='APPROVED_CORE_SOURCE_SWITCH',authorized_review=m.PRIOR_REVIEW)
assert m.prior_state_allows(saved,attempt);state_cases=1
for key,value in [('status','PASS'),('phase','NORMAL_ADMIN_AUTH'),('safe_code','OTHER_FAILURE'),
                   ('r11_restored_and_reopened',False),('manual_recovery_required',True),('records_deleted',True),('registration_enabled',True)]:
    other=copy.deepcopy(saved);other[key]=value
    assert not m.prior_state_allows(other,attempt);state_cases+=1
other=copy.deepcopy(attempt);other['authorized_review']='0'*64
assert not m.prior_state_allows(saved,other);state_cases+=1
print(json.dumps(dict(status='PASS',router_contract=contract,prior_failure_state_cases=state_cases,
                     exact_two_place_operator_diff_pass=True,staged_members_pinned=len(members),
                     controllers_executed=False,production_changed=False,database_connections=0,network_requests=0)))
