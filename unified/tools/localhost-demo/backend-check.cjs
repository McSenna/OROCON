'use strict';
const fs=require('node:fs'),path=require('node:path'),{spawnSync}=require('node:child_process'),base=path.resolve(__dirname,'../..');
const reportFile=path.join(__dirname,'results/backend.json');if(fs.existsSync(reportFile)&&!fs.existsSync(reportFile+'.initial'))fs.copyFileSync(reportFile,reportFile+'.initial');
const results=[];for(const name of ['LocalhostDemoPolicyTest','HybridRegistrationMatchingTest','RegistrationIntakeEmailVerificationTest','RegistrationIntakeCParserTest','BasicRegistrationPolicyTest','BasicRegistrationRoutingTest','DocumentStatusHistoryTest','DocumentWorkflowDatabaseFreeSafetyTest','DocumentPhysicalPaymentTest','DocumentPdfWorkflowTest','DocumentReadPolicyCompatibilityTest','AppointmentCancellationAtomicityTest','OroBotConversationTest','OroBotReplyFormatTest','ServiceCapabilitiesTest','LocalLanDevelopmentTest','unified-cors']){
 const file=path.join(base,'backend/tests',name+'.php');if(!fs.existsSync(file)){results.push({name,status:'MISSING'});continue;}
 const pure=['RegistrationIntakeCParserTest','DocumentStatusHistoryTest','AppointmentCancellationAtomicityTest'].includes(name);
 const r=spawnSync('C:/xampp/php/php.exe',['-c',path.join(__dirname,pure?'pure.ini':'unit.ini'),file],{cwd:base,encoding:'utf8',timeout:90000,windowsHide:true,maxBuffer:1048576});results.push({name,status:r.status===0?'PASS':'FAIL',exit:r.status,output:(r.stdout+r.stderr).slice(-4000)});
}
fs.mkdirSync(path.join(__dirname,'results'),{recursive:true});fs.writeFileSync(path.join(__dirname,'results/backend.json'),JSON.stringify(results,null,2));console.log(JSON.stringify(results.map(({name,status,exit})=>({name,status,exit}))));if(results.some(r=>r.status!=='PASS'))process.exitCode=1;
