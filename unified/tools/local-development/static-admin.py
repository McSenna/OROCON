"""Loopback-only compiled real admin UI. No directory listings or private files."""
from pathlib import Path
import hashlib,http.server,importlib.util,json,mimetypes,urllib.parse
B=Path(__file__).resolve().parents[2]
receipt_path=B/'docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json'
selection=B/'docs/verification/local-development-20261210/LOCAL-ADMIN-ASSETS.json'
if selection.exists():
 selected=json.loads(selection.read_text())
 assert selected['receipt']in ['docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R2-COMPILE.json','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R3-COMPILE.json','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R4-COMPILE.json','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R5-COMPILE.json','docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R7-COMPILE.json','docs/verification/local-baseline-20261209/DOCUMENT-PDF-LOCAL-R2-COMPILE.json','docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R1-COMPILE.json','docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R3-COMPILE.json','docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LINKS-LOCAL-COMPILE.json','docs/verification/local-baseline-20261209/FINAL-BASIC-LOCAL-COMPILE.json'],'REVIEWED_LOCAL_ASSET_PROFILE_REQUIRED'
 receipt_path=B/selected['receipt']
 assert hashlib.sha256(receipt_path.read_bytes()).hexdigest()==selected['receipt_sha256'],'LOCAL_ASSET_RECEIPT_PIN_REQUIRED'
receipt=json.loads(receipt_path.read_text())
root=(B/receipt['output_directory']).resolve();assert root.is_dir() and root.is_relative_to((B/'frontend/.build-private').resolve()) and receipt['api']=='http://127.0.0.1:33939/api/index.php'
assert hashlib.sha256((root/'index.html').read_bytes()).hexdigest()==receipt['index_sha256'],'LOCAL_INDEX_PIN_REQUIRED'
for asset in receipt['assets']:
 file=(root/asset['route'].lstrip('/')).resolve()
 assert file.is_relative_to(root)and file.is_file()and hashlib.sha256(file.read_bytes()).hexdigest()==asset['sha256'],'LOCAL_PUBLIC_ASSET_PIN_REQUIRED'
routes={'/','/login','/dashboard','/download','/documents','/document-finance','/service-analytics','/document-types','/residents','/appointments','/appointment-settings','/appointment-announcements','/barangay-officials','/announcements','/complaints','/notifications','/identity-verification','/verification-queue','/registration-intake','/ocr','/scheduled-notifications','/activity-logs'}
spec=importlib.util.spec_from_file_location('local_network',Path(__file__).with_name('network.py'));network=importlib.util.module_from_spec(spec);spec.loader.exec_module(network)
class Handler(http.server.BaseHTTPRequestHandler):
 def do_GET(self):
  path=urllib.parse.urlsplit(self.path).path
  if path in routes:file=root/'index.html'
  elif path=='/local-expo-qr.svg':
   state=json.loads((B/'docs/verification/local-development-20261210/LOCAL-SERVICES.json').read_text())
   if not isinstance(state.get('expo_url'),str):self.send_error(503,'Expo is paused; localhost development remains available.');return
   try:current=network.current_network();valid=current['host']==urllib.parse.urlsplit(state['expo_url']).hostname and not state.get('network_change_detected')
   except (RuntimeError,KeyError):valid=False
   if not valid:self.send_error(503,'Network changed: rebind local development before scanning a QR code.');return
   file=B/'docs/verification/local-development-20261210/EXPO-GO-QR.svg'
  else:
   file=(root/path.lstrip('/')).resolve()
   if not file.is_relative_to(root) or not file.is_file() or any(p.startswith('.')for p in file.relative_to(root).parts):self.send_error(404);return
  if not file.is_file():self.send_error(404);return
  self.send_response(200);self.send_header('Content-Type',mimetypes.guess_type(file.name)[0]or'application/octet-stream');self.send_header('Content-Length',str(file.stat().st_size));self.send_header('Cache-Control','no-store');self.send_header('X-Content-Type-Options','nosniff');self.end_headers()
  with file.open('rb')as f:
   while b:=f.read(65536):self.wfile.write(b)
 def log_message(self,*args):pass
http.server.ThreadingHTTPServer(('127.0.0.1',33940),Handler).serve_forever()
