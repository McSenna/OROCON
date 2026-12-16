"""Private APK resource recovery. No install, production, provider or DB client."""
import ast,ctypes,hashlib,json,os,re,shutil,subprocess,sys,time
from pathlib import Path
from datetime import datetime,timezone
from NativeAcceptanceCheckpoint import protected,sha,REPO,ROOT
from WindowsOwnedProcess import identity
from NativeAcceptanceBuild import resources,private_processes,daemons,environment

OLD=ROOT/'reports/module01b-native-acceptance'
REPORT=ROOT/'reports/module01b-apk-completion'
PIN='4808ec1aae7a160a6869c6ffa2106b30ecc2a6bbf7f480a84fb296b22f40aec2'
SOURCE=ROOT/'.build/kyc-recovery-host';HOST=ROOT/'.build/kyc-apk-host'
PRIVATE=ROOT/'.build/apk-completion-private'
CACHE=ROOT/'.build/kyc-recovery-gradle'
PYTHON=sys.executable

def save(name,value):
    with (REPORT/name).open('x',encoding='utf-8',newline='') as f:
        f.write(json.dumps(value,indent=2) if not isinstance(value,str) else value)

def read(name):return json.loads((REPORT/name).read_text(encoding='utf-8'))

def checkpoint():
    assert not REPORT.exists(),'REPORT_ALREADY_EXISTS'
    assert sha(OLD/'SHA256SUMS.txt')==PIN
    REPORT.mkdir()
    entries={};loaded=[]
    for p in sorted(OLD.iterdir()):
        if p.is_file() and p.suffix.lower() in {'.txt','.log','.patch','.json','.gradle'}:
            data=p.read_bytes();loaded.append({'file':p.name,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
    for line in (OLD/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
        pin,name=line.split('  ',1);p=REPO/name
        assert p.resolve().is_relative_to(ROOT.resolve()) and sha(p)==pin,name
        entries[name]=pin
    assert len(entries)==4514
    safety=protected();main=identity(9292)
    assert main and main['CreationTicks']//10==639314189897635170//10
    assert Path(main['ExecutablePath']).resolve()==Path('C:/xampp/mysql/bin/mysqld.exe').resolve()
    assert not daemons() and not private_processes(),'PRIVATE_BUILD_ALREADY_RUNNING'
    git=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True,timeout=90)
    assert git.returncode==0 and git.stdout+git.stderr==(OLD/'GIT-STATUS-BEFORE.txt').read_text()
    save('CHECKPOINT-INDEX.json',entries);save('REVIEWED-INPUTS.json',loaded)
    save('MAIN-XAMPP-BEFORE.json',{'pid':main['ProcessId'],'creation_ticks':main['CreationTicks'],'executable':main['ExecutablePath'],'database_connection_made':False})
    save('GIT-STATUS-BEFORE.txt',git.stdout+git.stderr)
    save('CHECKPOINT.json',{'status':'PASS','entries':len(entries),'manifest_sha256':PIN,'protected':safety,'all_previous_report_files_read':len(loaded),'old_host_will_not_be_built_or_modified':True})
    print(json.dumps({'status':'PASS','entries':len(entries),'protected':safety}),flush=True)

def probe(label):
    assert re.fullmatch('[A-Z0-9-]+',label)
    # Read-only local counters; no unrelated command lines, credentials or paths.
    code=r'''$ErrorActionPreference='Stop'; $r=[ordered]@{};
$r.computer=Get-CimInstance Win32_ComputerSystem | Select-Object TotalPhysicalMemory,NumberOfLogicalProcessors;
$r.os=Get-CimInstance Win32_OperatingSystem | Select-Object FreePhysicalMemory,TotalVirtualMemorySize,FreeVirtualMemory;
$r.pagefile= @(Get-CimInstance Win32_PageFileUsage | Select-Object AllocatedBaseSize,CurrentUsage,PeakUsage);
$r.cpu= @(Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor | Where-Object Name -eq '_Total' | Select-Object PercentProcessorTime);
$r.memory=Get-CimInstance Win32_PerfFormattedData_PerfOS_Memory | Select-Object AvailableMBytes,PagesPersec,PageReadsPersec,PageWritesPersec,CommittedBytes,CommitLimit;
$r.disk=@(Get-CimInstance Win32_PerfFormattedData_PerfDisk_PhysicalDisk | Where-Object Name -eq '_Total' | Select-Object PercentDiskTime,AvgDiskQueueLength,DiskReadBytesPersec,DiskWriteBytesPersec,DiskTransfersPersec);
$r.development_processes=@(Get-CimInstance Win32_Process | Where-Object {$_.Name -in @('java.exe','javaw.exe','node.exe','mysqld.exe','Code.exe','studio64.exe','chrome.exe')} | ForEach-Object {[ordered]@{pid=$_.ProcessId;parent_pid=$_.ParentProcessId;name=$_.Name;working_set_bytes=$_.WorkingSetSize;pagefile_kib=$_.PageFileUsage;private_page_bytes=$_.PrivatePageCount;kernel_ticks=$_.KernelModeTime;user_ticks=$_.UserModeTime;private_build_reference= [bool]($_.CommandLine -and $_.CommandLine.Contains('developmentdefense2'))}});
$r | ConvertTo-Json -Depth 7 -Compress'''
    r=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',code],capture_output=True,text=True,timeout=60)
    assert r.returncode==0,'RESOURCE_COUNTER_QUERY_FAILED'
    value={'utc':datetime.now(timezone.utc).isoformat(),'native_memory_disk':resources(),'counters':json.loads(r.stdout),'process_control_operations':0,'windows_settings_changed':False}
    save(label+'.json',value);print(json.dumps(value),flush=True)

def analyze():
    rows=[]
    for label in ['MODULE-JAVA-R1','APP-DEBUG-R2']:
        body=(OLD/(label+'.log')).read_text(encoding='utf-8')
        run=json.loads((OLD/(label+'.json')).read_text(encoding='utf-8'))
        ends=re.findall(r'ORO_TASK_END (\S+) skipped=(\w+) failure=(\w+)',body)
        tasks=[]
        for line in body.splitlines():
            if 'Tasks to be executed:' in line:tasks=re.findall(r"task '([^']+)'",line)
        rows.append({'label':label,'command':run['command'],'timeout':run['timed_out'],'bound_seconds':run['bound_seconds'],'last_successful_task':next((p for p,s,f in reversed(ends) if f=='false'),None),'last_executed_successful_task':next((p for p,s,f in reversed(ends) if f=='false' and s=='false'),None),'graph':tasks,'meaningful_tail':[line for line in body.splitlines() if any(x in line for x in ['Compiling with JDK','Class dependency analysis','Kotlin source files:','Gradle Worker Daemon','Caching disabled for task',"Task ':expo-dev-menu:compileDebugKotlin'"])][-12:],'dependency_failure_signatures':len(re.findall('Could not resolve |Could not GET |Retrying request|Timeout waiting to lock',body))})
    versions={name:json.loads((SOURCE/'node_modules'/name/'package.json').read_text(encoding='utf-8'))['version'] for name in ['expo','react','react-native','expo-dev-client','expo-dev-menu','expo-modules-core']}
    assert versions['expo-dev-menu']=='7.0.19' and versions['expo']=='54.0.37'
    client=json.loads((SOURCE/'node_modules/expo-dev-client/package.json').read_text(encoding='utf-8'))
    assert client['dependencies']['expo-dev-menu']==versions['expo-dev-menu']
    save('RETAINED-TASK-ANALYSIS.json',{'attempts':rows,'versions':versions,'lock_sha256':sha(SOURCE/'package-lock.json'),'dev_menu_exactly_matches_locked_dev_client':True,'source_versions_changed':False,'historical_complete_root_cause':'UNRESOLVED; resource pressure observed, no successful Java/compiler or APK verdict'})
    print(json.dumps({'task_graphs':[{'label':r['label'],'tasks':len(r['graph']),'last_successful_task':r['last_successful_task']} for r in rows],'versions':versions}))

if __name__=='__main__':
    if sys.argv[1]=='checkpoint':checkpoint()
    elif sys.argv[1]=='probe':probe(sys.argv[2])
    elif sys.argv[1]=='analyze':analyze()
