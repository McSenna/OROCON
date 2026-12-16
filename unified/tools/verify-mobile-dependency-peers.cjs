'use strict';
const fs=require('node:fs'),path=require('node:path'),{createRequire}=require('node:module');
const base=path.resolve(__dirname,'..'),mobile=path.join(base,'mobile'),rootRequire=createRequire(path.join(mobile,'package.json'));
const semver=rootRequire('semver'),manifest=JSON.parse(fs.readFileSync(path.join(mobile,'package.json')));
const checked=[],failures=[],queue=Object.keys(manifest.dependencies),seen=new Set();
while(queue.length){
 const name=queue.shift();let file;
 try{file=rootRequire.resolve(name+'/package.json')}catch{failures.push({name,code:'DEPENDENCY_MANIFEST_UNAVAILABLE'});continue}
 if(seen.has(file))continue;seen.add(file);
 const pkg=JSON.parse(fs.readFileSync(file)),local=createRequire(file);
 for(const[peer,range]of Object.entries(pkg.peerDependencies||{})){
  let actual;
  try{actual=JSON.parse(fs.readFileSync(local.resolve(peer+'/package.json'))).version}
  catch{if(pkg.peerDependenciesMeta?.[peer]?.optional)continue;failures.push({name,peer,range,code:'REQUIRED_PEER_MISSING'});continue}
  const valid=semver.satisfies(actual,range,{includePrerelease:true});checked.push({name,version:pkg.version,peer,range,actual,valid});
  if(!valid)failures.push({name,peer,range,actual,code:'PEER_VERSION_INCOMPATIBLE'});
 }
 if(name.startsWith('@react-navigation/'))for(const child of Object.keys(pkg.dependencies||{}))if(child.startsWith('@react-navigation/'))queue.push(child);
}
const screens=JSON.parse(fs.readFileSync(rootRequire.resolve('react-native-screens/package.json'))).version;
const stack=JSON.parse(fs.readFileSync(rootRequire.resolve('@react-navigation/native-stack/package.json'))).version;
if(semver.major(screens)===4&&semver.major(stack)!==7)failures.push({code:'SCREENS4_REQUIRES_NATIVE_STACK7',screens,stack});
const report={status:failures.length?'DEPENDENCY_PEER_REVIEW_REQUIRED':'INSTALLED_MOBILE_PEER_GRAPH_PASS_RUNTIME_NOT_ACCEPTED',checked,failures,new_eas_builds:0,production_changed:false};
fs.writeFileSync(path.join(base,'docs/verification/android-runtime-crash-20261209/INSTALLED-MOBILE-PEER-GRAPH-'+Date.now()+'.json'),JSON.stringify(report,null,2)+'\n',{flag:'wx'});
console.log(JSON.stringify({status:report.status,peer_edges:checked.length,failures}));process.exitCode=failures.length?1:0;
