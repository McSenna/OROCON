"""Actual bounded multipart JPEG -> PHP/MariaDB -> admin/owner reads. No native claim."""
from pathlib import Path
import ast,hashlib,http.cookiejar,json,os,secrets,subprocess,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
O=B/'docs/verification/mobile-v14-20261210/COMPLAINT-PHOTO-ACTUAL-LOCAL-HTTP.json'
assert not O.exists(),'PRESERVE_PREVIOUS_PHOTO_ACCEPTANCE'
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
configuration=json.loads((root/'configuration.json').read_bytes())
assert configuration['environment']=='isolated-development'and configuration['db_port']==33975 and configuration['production_enabled']is False and configuration['provider_dispatch_enabled']is False and configuration['mail_transport']=='fake'
accounts=json.loads((root/'accounts.json').read_bytes());assert all(accounts[role]['email'].endswith('@fixture.invalid')for role in ['resident','admin'])
checks=[];new_records=0;phase='LOCAL_LOGIN';request_key='local-v14-photo-'+secrets.token_hex(16)
tree=ast.parse(Path(__file__).with_name('readiness.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']],type_ignores=[]),'<local-normal-auth>','exec'))
def multipart(client,fields,image,filename='fictional-complaint.jpg',content_type='image/jpeg'):
 boundary='OroConnectFictional'+secrets.token_hex(16);parts=[]
 for key,value in fields.items():parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
 parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="{filename}"\r\nContent-Type: {content_type}\r\n\r\n'.encode()+image+b'\r\n')
 parts.append(f'--{boundary}--\r\n'.encode())
 request=urllib.request.Request('http://127.0.0.1:33939/api/index.php/complaint/create',data=b''.join(parts),headers={'Accept':'application/json','X-CSRF-Token':client.csrf,'Content-Type':'multipart/form-data; boundary='+boundary})
 try:r=client.opener.open(request,timeout=15)
 except urllib.error.HTTPError as e:r=e
 with r:raw=r.read(1048577);assert len(raw)<=1048576;return r.status,json.loads(raw)
def image_get(client,route):
 assert route.startswith('complaint/image/')and route.split('/')[-1].isdigit()
 request=urllib.request.Request('http://127.0.0.1:33939/api/index.php/'+route,headers={'Accept':'image/jpeg'})
 try:r=client.opener.open(request,timeout=15)
 except urllib.error.HTTPError as e:r=e
 with r:raw=r.read(131073);assert len(raw)<=131072;return r.status,r.headers.get_content_type(),raw
try:
 resident=Client();resident.login('resident');admin=Client();admin.login('admin')
 phase='FICTIONAL_JPEG_GENERATION'
 php="ob_start();$i=imagecreatetruecolor(8,8);imagefill($i,0,0,imagecolorallocate($i,20,80,140));imagejpeg($i,null,85);imagedestroy($i);echo ob_get_clean();"
 p=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=gd','-r',php],capture_output=True,timeout=10)
 image=p.stdout;assert p.returncode==0 and image.startswith(b'\xff\xd8')and image.endswith(b'\xff\xd9')and len(image)<131072
 fields={'user_id':str(accounts['resident']['id']),'category':'Noise','subject':'FICTIONAL LOCAL PHOTO ACCEPTANCE','complaint_text':'FICTIONAL LOCAL IMAGE UPLOAD ONLY - NOT A REAL COMPLAINT','request_key':request_key}
 phase='ACTUAL_MULTIPART_UPLOAD';code,b=multipart(resident,fields,image);v=b.get('data',{});row=v.get('complaint',{})
 check('real_multipart_jpeg_accepted_received',code==200 and b.get('success')is True and row.get('status')=='received'and int(row.get('user_id',0))==int(accounts['resident']['id']),http_status=code)
 assert checks[-1]['pass'],'ACTUAL_JPEG_UPLOAD_NOT_CONFIRMED'
 new_records=1;identifier=int(row['id']);reference='C-'+str(identifier).zfill(8);route='complaint/image/'+str(identifier)
 check('only_protected_attachment_route_returned',row.get('image')==route and row.get('reference')==reference)
 phase='OWNER_ADMIN_PERSISTENCE'
 for role,client,list_route in [('resident',resident,'complaint/user/'+str(accounts['resident']['id'])),('admin',admin,'complaints')]:
  code,b=client.request(list_route);rows=b.get('data',{}).get('complaints',[])
  check(role+'_history_contains_persisted_photo_complaint',code==200 and any(int(v['id'])==identifier and v.get('image')==route for v in rows),http_status=code)
  code,mime,data=image_get(client,route)
  check(role+'_can_view_validated_protected_jpeg',code==200 and mime=='image/jpeg'and data.startswith(b'\xff\xd8')and data.endswith(b'\xff\xd9'),http_status=code)
 code,_,_=image_get(Client(),route);check('anonymous_attachment_request_denied',code==401,http_status=code)
 phase='EXACT_KEY_REPLAY';code,b=multipart(resident,fields,image)
 check('same_request_key_replays_same_record',code==200 and b.get('data',{}).get('replayed')is True and int(b.get('data',{}).get('complaint',{}).get('id',0))==identifier,http_status=code)
 phase='UNSUPPORTED_FILE_REJECTION';code,b=multipart(resident,{**fields,'request_key':request_key+'-invalid'},b'not a JPEG',filename='fictional-complaint.jpg')
 check('unsupported_image_rejected_before_transaction',code==422 and b.get('success')is False,http_status=code)
 code,b=resident.request('notifications/my');rows=b.get('data',{}).get('notifications',[])
 check('receipt_notification_visible_to_owner',code==200 and any(reference in str(v.get('message',''))for v in rows),http_status=code)
except Exception as e:check('execution_boundary',False,phase=phase,error_class=type(e).__name__)
report={'status':'ACTUAL_FICTIONAL_COMPLAINT_PHOTO_HTTP_PASS'if checks and all(v['pass']for v in checks)else'PHOTO_HTTP_STOP_PRESERVE_NO_RETRY','checks':checks,'new_local_fictional_complaints':new_records,'actual_native_camera_or_gallery_tested':False,'mobile_file_uri_transport_tested':False,'scope':'Real Python multipart,PHP upload/decoder,isolated MariaDB persistence,admin/owner API visibility and protected image retrieval;not Android','real_emails_or_model_calls':0,'production_connections':0,'resident_values_or_credentials_printed':False,'automatic_retry':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report));raise SystemExit(0 if all(v['pass']for v in checks)else 1)
