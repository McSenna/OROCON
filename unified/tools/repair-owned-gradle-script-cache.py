"""Preserve the failed script cache, then retry the owned configuration diagnostic only."""
from pathlib import Path
import hashlib,json,os
B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/android-runtime-crash-20261209'
cache=(B.parent/'.build/kyc-recovery-gradle/caches').resolve()
workspace=B.parents[2].resolve()
assert cache.is_relative_to(workspace) and cache.is_dir()
trace=(E/'EXACT-V11-X86-CONFIGURATION-TRACE-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'java.lang.NoClassDefFoundError: build_9z38hjoide3pcn4qzanky42qe$_run_closure1' in trace
prior=json.loads((E/'EXACT-V11-X86-CONFIGURATION-TRACE-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and prior['configuration_only'] is True
out=E/'GRADLE-SCRIPT-CACHE-REPAIR.json'
assert not out.exists(),'PRESERVE_PRIOR_CACHE_REPAIR'
quarantine=cache.parent/'preserved-script-cache-20261209-r1'
assert not quarantine.exists()
targets=[cache/'8.14.3/groovy-dsl',cache/'jars-9/2a68361837e3e7f258bba84470bdd7ec',cache/'jars-9/6b632e3eda7dd9018dd0e29888c8ab5d']
inventory=[]
for target in targets:
 assert target.is_dir() and target.resolve()==target and target.is_relative_to(cache)
 assert not target.is_symlink() and not os.path.isjunction(target)
 entries=[]
 for directory,dirs,files in os.walk(target,followlinks=False):
  for name in dirs:
   child=Path(directory)/name
   assert not child.is_symlink() and not os.path.isjunction(child),'CACHE_REPARSE_POINT_REFUSED'
  for name in files:
   p=Path(directory)/name
   assert not p.is_symlink()
   entries.append({'path':p.relative_to(target).as_posix(),'bytes':p.stat().st_size,
                   'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
 inventory.append({'source':target.relative_to(cache).as_posix(),'files':entries})
quarantine.mkdir()
for index,target in enumerate(targets):
 target.rename(quarantine/str(index))
report={'status':'OWNED_GENERATED_SCRIPT_CACHES_PRESERVED_FOR_REGENERATION','reason':'Generated Groovy class unavailable before Android library configuration',
 'saved_under':quarantine.relative_to(workspace).as_posix(),'inventory':inventory,
 'dependency_artifacts_removed':False,'source_changed':False,'production_changed':False}
out.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
source=(B/'tools/run-v11-gradle-configuration-trace.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-CONFIGURATION-TRACE','EXACT-V11-X86-CACHE-REPAIRED-CONFIGURATION')
source=source.replace('EXACT_V11_X86_CONFIGURATION_TRACE','EXACT_V11_X86_CACHE_REPAIRED_CONFIGURATION')
target=B/'tools/run-v11-gradle-cache-repaired-configuration.py'
assert not target.exists()
target.write_text(source,encoding='utf-8')
print(json.dumps({'status':report['status'],'cache_directories_preserved':len(targets),
 'files':sum(len(v['files'])for v in inventory),'next':'CONFIGURATION_ONLY_NO_APK_NO_EAS'}))
