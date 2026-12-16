"""Compile the exact CameraX future API against real pinned Android artifacts.

Positive and negative controls cover the cloud compiler failure. This is not a
full Kotlin/Gradle release build, APK signing, biometric test or device test.
"""
from pathlib import Path
import hashlib,json,os,subprocess,urllib.request,zipfile

BASE=Path(__file__).resolve().parents[1]
ROOT=BASE/'releases/android-20261209-r6'
OUT=ROOT/'private-camera-future-linkage'
assert not OUT.exists(),'PRESERVE_EXISTING_COMPILER_PROBE'
OUT.mkdir()
classpath=[];artifacts=[]
for module in ['camera-core','camera-lifecycle']:
    name=module+'-1.4.2.aar'
    url='https://dl.google.com/dl/android/maven2/androidx/camera/'+module+'/1.4.2/'+name
    with urllib.request.urlopen(url,timeout=30)as response:
        raw=response.read(8*1024*1024+1)
    assert 0<len(raw)<=8*1024*1024
    aar=OUT/name;aar.write_bytes(raw)
    with zipfile.ZipFile(aar)as z:
        assert z.testzip()is None
        jar=OUT/(module+'.jar');jar.write_bytes(z.read('classes.jar'));classpath.append(str(jar))
    artifacts.append({'artifact':name,'source':url,'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw)})
guava=list((BASE.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1/com.google.guava/guava/33.3.1-android').glob('*/*.jar'))
assert len(guava)==1
assert hashlib.sha256(guava[0].read_bytes()).hexdigest()=='2c3e41d1b380f2044d257947a3aa82dabf3ae4b978622745254aa18b6cf89ab0'
classpath.append('C:/Users/USER/AppData/Local/Android/Sdk/platforms/android-36/android.jar')
source=OUT/'CameraFutureLinkage.java'
source.write_text('''import android.content.Context;
import androidx.camera.lifecycle.ProcessCameraProvider;
import com.google.common.util.concurrent.ListenableFuture;
import java.util.concurrent.Executor;
final class CameraFutureLinkage {
  static ProcessCameraProvider check(Context context, Executor executor) throws Exception {
    ListenableFuture<ProcessCameraProvider> future = ProcessCameraProvider.getInstance(context);
    future.addListener(() -> {}, executor);
    return future.get();
  }
}
''',encoding='utf-8')
results=[]
for positive in [False,True]:
    destination=OUT/('positive'if positive else'negative');destination.mkdir()
    cp=classpath+[str(guava[0])]if positive else classpath
    r=subprocess.run(['C:/Program Files/Android/Android Studio/jbr/bin/javac.exe','-J-Xmx256m','--release','17',
        '-classpath',os.pathsep.join(cp),'-d',str(destination),str(source)],capture_output=True,text=True,timeout=45)
    (OUT/('positive.log'if positive else'negative.log')).write_text(r.stdout+r.stderr,encoding='utf-8')
    results.append({'guava_present':positive,'exit_code':r.returncode,'class_generated':(destination/'CameraFutureLinkage.class').is_file()})
assert results[0]['exit_code']!=0 and results[1]['exit_code']==0 and results[1]['class_generated'], 'CAMERAX_FUTURE_COMPILER_PROBE_FAILED'
result={'status':'REAL_CAMERAX_FUTURE_COMPILER_LINKAGE_PASS','results':results,'artifacts':artifacts,
    'cloud_builds_submitted':0,'full_kotlin_release_compilation':'NOT_TESTED_BY_THIS_PROBE','signing_credentials_read':False,'production_changed':False}
(ROOT/'CAMERA-FUTURE-LINKAGE-RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result))
