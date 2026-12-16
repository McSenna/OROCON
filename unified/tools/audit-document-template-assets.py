"""Inspect unchanged repository PDF templates and extract embedded scan images."""
from pathlib import Path
import hashlib,json,re,zlib
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/document-pdf-20261210-r1/template-scans-r2';O.mkdir(exist_ok=False)
rows=[]
for p in sorted((B/'backend/templates').glob('*.pdf')):
 raw=p.read_bytes();row={'template':p.name,'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw),'media_boxes':[m.decode('ascii')for m in re.findall(rb'/MediaBox\s*(\[[^\]]+\])',raw)],'image_extracted':False}
 for m in re.finditer(rb'(\d+) 0 obj\s*(<<.*?>>)\s*stream\r?\n',raw,re.S):
  header=m[2]
  if b'/Subtype /Image'not in header and b'/Subtype/Image'not in header:continue
  length=re.search(rb'/Length\s+(\d+)',header);assert length
  content=raw[m.end():m.end()+int(length[1])]
  if b'FlateDecode'in header:content=zlib.decompress(content)
  if b'DCTDecode'in header and content.startswith(b'\xff\xd8'):
   out=O/(p.stem+'-original.jpg');out.write_bytes(content);row.update(image_extracted=True,image=out.name);break
 rows.append(row)
(O/'TEMPLATE-INVENTORY.json').write_text(json.dumps({'status':'UNCHANGED_TEMPLATE_ASSET_AUDIT','templates':rows,'production_changed':False},indent=2)+'\n')
print(json.dumps(rows))
