"""Offline native-harness admission tests; NEVER starts a DB, HTTP or provider."""
import ast,contextlib,importlib.util,io,json,sys
from pathlib import Path
from unittest.mock import patch
sys.dont_write_bytecode=True
r=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('unified_native_guards',r/'tools/registration-native-lab.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
checks=[]
def check(value,label):
 if not value:raise AssertionError(label)
 checks.append(label)
for available in [0,455,511]:
 with patch.object(m,'memory',return_value=available),patch.object(m,'check_manifest',side_effect=AssertionError('MANIFEST_OR_PORTS_MUST_NOT_BE_TOUCHED')):
  result=m.preflight();check(result['status']=='BLOCKED_NOT_STARTED'and not result['services_started'],'RAM guard before any startup '+str(available))
with patch.object(m,'preflight',return_value={'status':'STATIC_ONLY_NOT_EXECUTED'}),patch.object(sys,'argv',['guard','--execute-owner-console']),patch.object(sys.stdin,'isatty',return_value=False):
 try:m.main();raise AssertionError('CONSOLE_GUARD_BYPASSED')
 except RuntimeError as e:check(str(e)=='OWNER_INTERACTIVE_CONSOLE_REQUIRED_FOR_GRACEFUL_PHP_CLEANUP','no owner console means no process or evidence directory')
with patch.object(m,'memory',return_value=455),patch.object(sys,'argv',['guard','--execute-owner-console']),contextlib.redirect_stdout(io.StringIO()):
 check(m.main()==78,'execution mode cannot bypass RAM guard')
with patch.object(sys,'argv',['guard','--old-lab']):
 try:m.main();raise AssertionError('UNKNOWN_MODE_ADMITTED')
 except RuntimeError as e:check(str(e)=='EXPLICIT_NATIVE_MODE_REQUIRED','unknown/old mode rejected')
parsed=[]
for p in (r/'tools').glob('*.py'):
 ast.parse(p.read_text(encoding='utf-8'),filename=p.name);parsed.append(p.name)
print(json.dumps({'status':'PASS','checks':len(checks),'check_labels':checks,'python_sources_parsed':len(parsed),'services_started':False,'database_connections':0,'network_calls':0,'native_acceptance':'NOT TESTED'}))
