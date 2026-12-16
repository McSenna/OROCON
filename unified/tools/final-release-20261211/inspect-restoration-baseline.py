"""Source metadata only; never print configuration values or keys."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];M=B/'mobile';R=B/'releases/android-final-v15-20261211-r3'
inventory=json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['inventory'];missing=[];changed=[]
for row in inventory:
 p=M/row['path']
 if not p.is_file():missing.append(row['path'])
 elif hashlib.sha256(p.read_bytes()).hexdigest()!=row['sha256']:changed.append(row['path'])
old=json.loads((R/'source/package.json').read_bytes());current=json.loads((M/'package.json').read_bytes())
print(json.dumps({'status':'READ_ONLY_FROZEN_SOURCE_COMPARISON','missing_working_paths':missing,'changed_working_paths':changed,
 'package_top_level_differences':[key for key in set(old)|set(current)if old.get(key)!=current.get(key)],
 'package_script_differences':{key:{'baseline':old.get('scripts',{}).get(key),'working':current.get('scripts',{}).get(key)}for key in set(old.get('scripts',{}))|set(current.get('scripts',{}))if old.get('scripts',{}).get(key)!=current.get('scripts',{}).get(key)},
 'frozen_source_changed':False,'production_changed':False}))
