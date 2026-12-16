"""Reuse ONLY existing HTTP client/scenario functions; never import/run old lab."""
from pathlib import Path
import ast
r=Path(__file__).resolve().parents[1]
source=(r/'backend/integration/tests/RunIntegration.py').read_text(encoding='utf-8');tree=ast.parse(source)
names={'check','NoRedirect','Client','inbox','multipart','workflow'}
parts=[ast.get_source_segment(source,n)for n in tree.body if isinstance(n,(ast.FunctionDef,ast.ClassDef))and n.name in names]
assert len(parts)==6
header='''"""Approved existing HTTP scenario extracted without old launcher/import side effects.
Actual native execution is controlled by registration-native-lab.py only.
"""
import http.cookiejar,json,secrets,subprocess,time,urllib.request,urllib.error
from pathlib import Path
CHECKS=[]
LAB=None
def php(*args):raise RuntimeError('Old native/launcher scope is not available.')
'''
(r/'tools/registration_http_scenario.py').write_text(header+'\n\n'.join(parts)+'\n',encoding='utf-8')
print('EXISTING_HTTP_SCENARIO_REUSED_NO_OLD_LAUNCHER')
