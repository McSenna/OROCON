"""Read fixed metadata entries from already-cached private AARs. No downloads."""
import json,zipfile
from NativeAcceptanceBuild import CACHE,REPORT
def version(v):return tuple(int(x) for x in v.split('.'))
def main():
    rows=[];conflicts=[];missing=0;folder=CACHE/'caches/modules-2/files-2.1'
    for p in sorted(folder.rglob('*.aar')):
        assert not p.is_symlink() and not p.is_junction() and p.resolve().is_relative_to(CACHE.resolve())
        with zipfile.ZipFile(p) as z:
            name='META-INF/com/android/build/gradle/aar-metadata.properties'
            if name not in z.namelist():missing+=1;continue
            i=z.getinfo(name);assert i.file_size<16384
            body=z.read(name).decode('ascii');fields={}
            for line in body.splitlines():
                if '=' in line and not line.startswith('#'):k,v=line.split('=',1);fields[k]=v
        row={'artifact':p.relative_to(folder).as_posix(),'metadata':fields};rows.append(row);reasons=[]
        if int(fields.get('minCompileSdk','1'))>36:reasons.append('MIN_COMPILE_SDK_ABOVE36')
        if version(fields.get('minAndroidGradlePluginVersion','1.0.0'))>version('8.11.0'):reasons.append('MIN_AGP_ABOVE8.11.0')
        if fields.get('coreLibraryDesugaringEnabled')=='true':reasons.append('DESUGARING_REQUIRED')
        if reasons:conflicts.append({'artifact':row['artifact'],'reasons':reasons,'metadata':fields})
    result={'scope':'already cached AAR metadata, not proof of complete app graph resolution','metadata_entries':len(rows),'cached_without_metadata':missing,'host_compile_sdk':36,'host_agp':'8.11.0','conflicts':conflicts,'all_metadata':rows,'downloads':0}
    with (REPORT/'AAR-COMPATIBILITY.json').open('x') as f:json.dump(result,f,indent=2)
    print(json.dumps({k:v for k,v in result.items() if k!='all_metadata'}))
if __name__=='__main__':main()
