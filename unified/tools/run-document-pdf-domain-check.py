from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/document-pdf-20261210-r1';out=O/'sqlite-r1';out.mkdir()
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','VITE_'))};env['ORO_PDF_EVIDENCE_DIR']=str(out)
args=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_sqlite','-d','extension=mbstring','-d','extension=curl','-d','extension=fileinfo','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec',str(B/'backend/tests/DocumentPdfWorkflowTest.php')]
r=subprocess.run(args,cwd=B,env=env,capture_output=True,timeout=60,creationflags=subprocess.CREATE_NO_WINDOW)
(out/'OUTPUT.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0,'PDF_DOMAIN_STOP_PRESERVE_OUTPUT';result=json.loads(r.stdout);result['source_sha256']={n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in ['backend/services/DocumentPdfWorkflow.php','backend/services/TemplatePreviewService.php','backend/migrations/DocumentPdfSchema.php','backend/tests/DocumentPdfWorkflowTest.php']};(out/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({k:v for k,v in result.items()if k not in ['cases','source_sha256']}))
