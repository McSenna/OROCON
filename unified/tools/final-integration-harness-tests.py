"""Offline harness contracts only; no lab import, socket, process or DB startup."""
from pathlib import Path
import ast,importlib.util,json,zipfile
r=Path(__file__).resolve().parents[1];checks=0
def check(ok,label):
    global checks
    checks+=1
    if not ok:raise AssertionError(label)
with zipfile.ZipFile(r/'docs/checkpoints/final-integration-before-20261206.zip')as z:
    before=ast.parse(z.read('tools/registration-native-lab.py').decode('utf-8-sig'))
after=ast.parse((r/'tools/registration-native-lab.py').read_text(encoding='utf-8'))
functions=lambda tree:{n.name:n for n in tree.body if isinstance(n,(ast.FunctionDef,ast.AsyncFunctionDef))}
a,b=functions(before),functions(after)
for name in ['memory','mysql_processes','flags','check_manifest','preflight']:
    check(ast.dump(a[name])==ast.dump(b[name]),'unchanged guard '+name)
old_final=[n for n in ast.walk(a['main'])if isinstance(n,ast.Try)and n.finalbody]
new_final=[n for n in ast.walk(b['main'])if isinstance(n,ast.Try)and n.finalbody]
# Only assertions in the campaign body changed; cleanup must be byte-equivalent AST.
check(len(old_final)==len(new_final),'cleanup structure preserved')
for old,new in zip(old_final,new_final):
    check([ast.dump(n)for n in old.finalbody]==[ast.dump(n)for n in new.finalbody],'graceful cleanup/identity checks preserved')
native=(r/'tools/unified-services-native.php').read_text(encoding='utf-8')
for guard in ["($mode??null)!=='services'","($c['environment']??null)!=='isolated-development'","Module01AProfile::verify($db)","NATIVE_CONFIG_BINDING_REQUIRED","$count===0"]:
    check(guard in native,'native wrapper guard '+guard)
check('issueReceipt('not in native and 'recordPhysicalPayment('in native,'future workflow uses internal cash, no required external ledger')
check("$amount===0"in native and "free document has no paid receipt"in native,'explicit free branch')
check(native.index("'ready_for_pickup','approved'")<native.index('recordPhysicalPayment('),'prepare before cash')
check('ComplaintWorkflowService::create' in native and 'AppointmentWorkflowService::book' in native,'native future shared services included')
spec=importlib.util.spec_from_file_location('offline_http_scenario',r/'tools/registration_http_scenario.py')
scenario=importlib.util.module_from_spec(spec);spec.loader.exec_module(scenario)
class FakeClient:
    def __init__(self):self.calls=[];self.bookings=0;self.complaints=0
    def post(self,path,body):
        self.calls.append((path,body,True))
        if path=='appointment/create':
            self.bookings+=1;check('start_time'not in body,'date-only client')
            return {'data':{'appointment':{'id':10,'status':'approved','start_time':'09:00:00'},'replayed':self.bookings>1}}
        if path=='appointment/cancel':return {'data':{'id':10,'status':'cancelled'}}
        if path=='complaint/create':
            self.complaints+=1
            return {'data':{'complaint':{'id':20,'status':'received','reference':'C-00000020','revision':'a'*64},'replayed':self.complaints>1}}
        raise AssertionError('unexpected fake route')
    def call(self,path,body=None,csrf=True):
        self.calls.append((path,body,csrf))
        if path.startswith('appointment/availability?'):return 200,{'data':{}},{}
        if path=='appointment/cancel'and not csrf:return 403,{},{}
        if path=='complaint/update-status':return 403,{},{}
        if path=='complaint/user/2':return 200,{'data':{'complaints':[{'id':3,'status':'closed','history':[{}]*5}]}},{}
        if path=='notifications/my':return 200,{'data':{'notifications':[{'id':1}]}},{}
        raise AssertionError('unexpected fake route')
c=FakeClient();scenario.unified_service_workflows(c,{'appointment_date':'2099-06-01','resident_user_id':2,'official_id':1,'complaint_id':3})
check(len(scenario.CHECKS)==9 and all(x['status']=='PASS'for x in scenario.CHECKS),'actual HTTP scenario logic with mocked transport only')
check(any(p=='complaint/user/2'for p,_,_ in c.calls),'owner route uses reviewed path parameter')
result=dict(status='PASS',checks=checks,scope='AST/source + fake transport contracts ONLY',native_DB_HTTP='NOT TESTED',services_started=0,network_calls=0)
out=r/'docs/verification/final-integration-20261206-r1/HARNESS.json'
with out.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
