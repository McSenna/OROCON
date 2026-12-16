"""Download one official image for testing the existing signed APK; no build."""
from pathlib import Path
import hashlib,json,stat,time,urllib.request,zipfile

base=Path(__file__).resolve().parents[1]
work=base/'.build-private/android-runtime-emulator'
metadata=json.loads((work/'IMAGE-METADATA.json').read_text())
assert len(metadata)==1
m=metadata[0]
assert m['url']=='x86_64-30_r16.zip' and m['size']=='1438186618'
assert m['checksum']=='6ae21030eaadc041078444d3798e4b399f3e787d'
archive=work/m['url']
assert not archive.exists(),'PRESERVE_EXISTING_IMAGE_DOWNLOAD_NO_RETRY'
url='https://dl.google.com/android/repository/sys-img/google_apis/'+m['url']
began=time.monotonic();total=0;next_progress=128*1024*1024
h1=hashlib.sha1();h256=hashlib.sha256()
with urllib.request.urlopen(url,timeout=45)as response,archive.open('xb')as out:
    assert response.status==200 and int(response.headers['Content-Length'])==int(m['size'])
    while True:
        chunk=response.read(2*1024*1024)
        if not chunk:break
        total+=len(chunk);assert total<=int(m['size']) and time.monotonic()-began<1200
        out.write(chunk);h1.update(chunk);h256.update(chunk)
        if total>=next_progress:
            print(json.dumps({'status':'OFFICIAL_EMULATOR_IMAGE_DOWNLOADING','bytes':total,'expected':int(m['size'])}),flush=True)
            next_progress+=128*1024*1024
assert total==int(m['size']) and h1.hexdigest()==m['checksum'],'OFFICIAL_IMAGE_INTEGRITY_REQUIRED'
dest=work/'image';assert not dest.exists();dest.mkdir()
with zipfile.ZipFile(archive)as z:
    entries=z.infolist();assert len(entries)<2048 and sum(i.file_size for i in entries)<8*1024**3
    for i in entries:
        p=dest/i.filename
        assert p.resolve().is_relative_to(dest.resolve()) and not stat.S_ISLNK(i.external_attr>>16),'IMAGE_ARCHIVE_PATH_REQUIRED'
    z.extractall(dest)
result={'status':'OFFICIAL_ANDROID_11_EMULATOR_IMAGE_VERIFIED','bytes':total,'sha1':h1.hexdigest(),'sha256':h256.hexdigest(),'files':len(entries),'elapsed_seconds':round(time.monotonic()-began,2),'eas_builds':0,'production_changed':False}
(work/'IMAGE-DOWNLOAD-RESULT.json').write_text(json.dumps(result,indent=2)+'\n')
print(json.dumps(result),flush=True)
