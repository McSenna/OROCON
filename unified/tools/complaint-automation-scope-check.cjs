/* Local-only exact EAS allowlist and dependency verification. Never uploads. */
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const root=path.resolve(__dirname,'..'),mobile=path.join(root,'mobile');
const inventory=JSON.parse(fs.readFileSync(path.join(root,'docs/MOBILE-UPLOAD-SCOPE.json'),'utf8'));
const ignored=require(path.join(mobile,'node_modules/ignore'))().add(fs.readFileSync(path.join(mobile,'.easignore'),'utf8'));
const found=[];function walk(dir,prefix=''){for(const entry of fs.readdirSync(dir,{withFileTypes:true})){const rel=prefix+entry.name;if(ignored.ignores(rel+(entry.isDirectory()?'/':'')))continue;assert.ok(!entry.isSymbolicLink(),'No symlink upload: '+rel);if(entry.isDirectory())walk(path.join(dir,entry.name),rel+'/');else found.push(rel);}}walk(mobile);
assert.deepEqual(found.sort(),inventory.inventory.map(f=>f.path).sort());
for(const f of inventory.inventory){const b=fs.readFileSync(path.join(mobile,f.path));assert.equal(b.length,f.bytes,f.path);assert.equal(crypto.createHash('sha256').update(b).digest('hex'),f.sha256,f.path);}
for(const secret of ['.env','.env.local','credentials.json','android/app/debug.keystore','tests/orobot.test.cjs'])assert.ok(ignored.ignores(secret),secret);
const versions={};for(const [name,version]of Object.entries({expo:'54.0.37',react:'19.1.0','react-native':'0.81.5'})){versions[name]=require(path.join(mobile,'node_modules',name,'package.json')).version;assert.equal(versions[name],version);}
const report={status:'PASS',allowed_leaves:found.length,unexpected_allowed_leaves:0,verified_inventory_hashes:found.length,versions,uploads:0,builds:0};
fs.writeFileSync(path.join(root,'docs/verification/complaint-automation-20261205-r1/UPLOAD-SCOPE.json'),JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));
