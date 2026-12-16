// Offline build of the exact shared client/model; no npm install or external service.
const fs = require('node:fs'); const path = require('node:path');
const root = path.resolve(__dirname, '../../mobile'); const ts = require(path.join(root, 'node_modules/typescript'));
const sources = ['src/features/module01aIntegration/client.ts', 'src/features/registrationIntake/review/reviewModel.ts', 'src/utils/registrationOtpAttempt.ts'];
const table = sources.map(file => JSON.stringify(file) + ':function(exports,require,module){\n' + ts.transpileModule(fs.readFileSync(path.join(root, file), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText + '\n}').join(',\n');
const loader = `(function(){'use strict'; const __DEV__=true; const modules={${table}},cache={}; function load(id){if(cache[id])return cache[id].exports;const m={exports:{}};cache[id]=m;modules[id](m.exports,name=>{const p=id.split('/');p.pop();for(const n of name.split('/')){if(n==='..')p.pop();else if(n!=='.')p.push(n);}return load(p.join('/')+'.ts');},m);return m.exports;} window.Module01A={client:load(${JSON.stringify(sources[0])}),review:load(${JSON.stringify(sources[1])})};})();\n`;
fs.writeFileSync(path.join(__dirname, 'demo.js'), loader + fs.readFileSync(path.join(__dirname, 'demo-ui.js'), 'utf8'));
console.log('SHARED_SYNTHETIC_BROWSER_BUNDLE_BUILT_OFFLINE');
