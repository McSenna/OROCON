'use strict';
// Local source/import/API inventory only. Does not execute application modules.
const fs = require('node:fs'), path = require('node:path'), crypto = require('node:crypto');
const base = path.resolve(__dirname, '..'), repo = path.resolve(base, '../../..');
const parser = require(path.join(base, 'frontend/node_modules/@babel/parser'));
const sha = raw => crypto.createHash('sha256').update(raw).digest('hex');
function walk(node, callback) {
  if (!node || typeof node !== 'object') return;
  if (node.type) callback(node);
  for (const [key, value] of Object.entries(node)) {
    if (['loc','start','end','extra','comments','tokens'].includes(key)) continue;
    if (Array.isArray(value)) value.forEach(v => walk(v, callback)); else if (value && typeof value === 'object') walk(value, callback);
  }
}
function inspect(root) {
  const files = new Map();
  function inventory(dir) {
    for (const ent of fs.readdirSync(dir, { withFileTypes:true })) {
      if (ent.isDirectory()) inventory(path.join(dir, ent.name));
      else if (/\.(jsx?|json)$/.test(ent.name) && !/\.test\./.test(ent.name) && !dir.includes(path.sep+'test')) {
        const p = path.join(dir, ent.name), relative = path.relative(root,p).replaceAll('\\','/');
        if (!/\.(jsx?)$/.test(p)) continue;
        const text = fs.readFileSync(p,'utf8'), ast = parser.parse(text,{sourceType:'module',plugins:['jsx','importMeta']});
        const row = {path:relative,sha256:sha(fs.readFileSync(p)),imports:[],widgets:{},api_calls:[],routes:[]};
        walk(ast, n => {
          if (['ImportDeclaration','ExportNamedDeclaration','ExportAllDeclaration'].includes(n.type) && n.source?.value?.startsWith('.')) row.imports.push(n.source.value);
          if (n.type==='JSXOpeningElement' && n.name.type==='JSXIdentifier') {
            const tag=n.name.name;
            if (['button','form','table','input','select','textarea','Modal','Link','Route'].includes(tag) || /Modal$/.test(tag)) row.widgets[tag]=(row.widgets[tag]||0)+1;
            if (tag==='Route') { const attr=n.attributes.find(a=>a.name?.name==='path'); if(attr?.value?.type==='StringLiteral')row.routes.push(attr.value.value); }
          }
          if (n.type==='CallExpression' && n.callee?.type==='MemberExpression' && n.callee.object?.name==='api' && ['get','post','put','patch','delete'].includes(n.callee.property?.name)) {
            const a=n.arguments[0]; let target=null;
            if(a?.type==='StringLiteral')target=a.value;
            if(a?.type==='TemplateLiteral')target=a.quasis.map(q=>q.value.cooked).join('{dynamic}');
            row.api_calls.push({method:n.callee.property.name.toUpperCase(),target,line:n.loc.start.line,dynamic_expression:a?.type});
          }
        });
        files.set(relative,row);
      }
    }
  }
  inventory(root);
  const reached=new Set(),missing=[];
  function visit(key) {
    if(reached.has(key))return;reached.add(key);
    for(const name of files.get(key)?.imports||[]) {
      const stem=path.posix.normalize(path.posix.join(path.posix.dirname(key),name));
      if(!/\.(jsx?|json)$/.test(stem) && /\.[a-z0-9]+$/i.test(stem))continue;
      const found=[stem,stem+'.jsx',stem+'.js',stem+'/index.jsx',stem+'/index.js'].find(v=>files.has(v));
      if(found)visit(found);else if(!stem.endsWith('.json'))missing.push({path:key,import:name});
    }
  }
  visit('main.jsx');
  return {files, reached, missing};
}
const defenseSource=process.argv.slice(2).join(' ')==='--defense-source';
if(process.argv.length>2&&!defenseSource)throw Error('EXACT_LOCAL_AUDIT_MODE_REQUIRED');
const original=inspect(defenseSource?path.resolve(base,'../frontend/src'):path.join(repo,'frontend/src')), current=inspect(path.join(base,'frontend/src'));
const sourceInventory=JSON.parse(fs.readFileSync(path.join(base,'docs/verification/official-local-integration-20261208-r1/FINANCE-ACCESS-WEBSITE-SOURCE-INVENTORY.json')));
// The exact currently deployed compile predates this turn's focused restoration.
const changed=sourceInventory.filter(v=>sha(fs.readFileSync(path.join(base,'frontend',v.path)))!==v.sha256).map(v=>v.path);
const routes=fs.readFileSync(path.join(base,'backend/routes/api.php'),'utf8');let method='';const routeSets={GET:new Set(['csrf-token','release/capabilities']),POST:new Set(),PUT:new Set(),PATCH:new Set(),DELETE:new Set()};
for(const line of routes.split('\n')) {
  const header=line.match(/^\s*'(GET|POST|PUT|PATCH|DELETE)'\s*=>\s*\[/);if(header)method=header[1];
  const match=line.match(/^\s*'([^']+)'\s*=>\s*\['([A-Za-z0-9_]+)'/);if(match&&method)routeSets[method].add(match[1]);
}
for(const [verb,route] of [['GET','admin/registration-intake/queue'],['GET','admin/registration-intake/detail'],['GET','admin/registration-intake/kyc-detail'],['POST','admin/registration-intake/kyc-review'],['POST','admin/registration-intake/correction']])routeSets[verb].add(route);
const calls=[];
for(const key of current.reached)for(const call of current.files.get(key)?.api_calls||[]) {
  const target=call.target?.replace(/^\//,'').split('?')[0];let mapped=target?routeSets[call.method].has(target):null;
  if(target?.includes('{dynamic}')) {
    let normal=target.replace(/\/\{dynamic\}/g,'');
    if(target.startsWith('admin/activity-logs/'))normal='admin/activity-logs/detail';
    mapped=routeSets[call.method].has(normal);
    if(target==='admin/documents/{dynamic}/{dynamic}')mapped=['approve','reject','update-status'].every(v=>routeSets.POST.has('admin/documents/'+v));
  }
  calls.push({source:key,...call,route_map_present:mapped});
}
const result={status:'LOCAL_ADMIN_UI_AND_API_STATIC_AUDIT',scope:'Source reachability and route declarations; does not prove browser rendering or live writes',
  original_source_files:original.files.size,current_source_files:current.files.size,
  original_files_absent_from_unified:[...original.files.keys()].filter(p=>!current.files.has(p)),
  original_routes:original.files.get('router/Router.jsx').routes,current_routes:current.files.get('router/Router.jsx').routes,
  original_routes_absent_from_unified:original.files.get('router/Router.jsx').routes.filter(v=>!current.files.get('router/Router.jsx').routes.includes(v)),
  missing_local_imports:current.missing,reachable_files:current.reached.size,
  original_reachable_now_unreachable:[...original.reached].filter(k=>!current.reached.has(k)),
  changed_since_verified_live_compile:changed,
  modules:[...current.reached].filter(p=>/^pages\/|^admin\//.test(p)).map(p=>({path:p,widgets:current.files.get(p).widgets})),
  api_calls:calls,unmapped_or_variable_calls_requiring_review:calls.filter(c=>c.route_map_present!==true),
  restored_omissions:['Dashboard Recent Document Requests','Dashboard Today\'s Appointments','Latest active announcement ordering'],
  intentional_restrictions:['Real registration and biometric screens: KYC_POLICY_APPROVAL_REQUIRED','Document processing: approved fees, requirements and staff assignments missing','Payment records: current administrator verification status unverified'],
  absent_implementations_not_stale_deployment:['Dedicated staff account/permission-management UI','Administrator web OroBot conversation page; current OroBot UI is the mobile screen'],
  database_connections:0,network_requests:0,production_changes:0};
const dest=path.join(base,'docs/verification/official-local-integration-20261208-r1/'+(defenseSource?'ADMIN-UI-DEFENSE-SOURCE-COMPARISON.json':'ADMIN-UI-SOURCE-COMPARISON.json'));
fs.writeFileSync(dest,JSON.stringify(result,null,2)+'\n',{flag:'wx'});
console.log(JSON.stringify({status:result.status,original_files:result.original_source_files,current_files:result.current_source_files,missing_files:result.original_files_absent_from_unified,missing_routes:result.original_routes_absent_from_unified,missing_imports:result.missing_local_imports,previously_reachable_now_unreachable:result.original_reachable_now_unreachable,api_call_sites:calls.length,unresolved:result.unmapped_or_variable_calls_requiring_review}));
