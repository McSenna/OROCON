'use strict';
// Offline reproduction of the harness omission;no account,API or native call.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const B=path.resolve(__dirname,'../..'),O=path.join(B,'docs/verification/local-development-20261210/DOCUMENT-SCREEN-PLATFORM-PROBE.json');assert.ok(!fs.existsSync(O));
const loader=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'));let rejected=false;
try{loader({'react-native':{StyleSheet:{create:v=>v}}})('src/theme/styles.ts');}
catch(error){rejected=error.name==='TypeError'&&String(error.message).includes('select');}
assert.ok(rejected,'MISSING_PLATFORM_SELECT_NOT_REPRODUCED');
const fixed=loader({'react-native':{StyleSheet:{create:v=>v},Platform:{OS:'android',select:v=>v.android??v.default}}})('src/theme/styles.ts');assert.equal(fixed.globalStyles.buttonPrimary.paddingVertical,12);
const report={status:'DOCUMENT_SCREEN_TEST_HARNESS_PLATFORM_OMISSION_REPRODUCED_AND_CORRECTED',missing_test_substitute:'ReactNative.Platform.select',actual_mobile_style_module_loaded:true,application_source_changed:false,native_phone_crash_cause_identified:false,model_requests:0,database_connections:0,production_changed:false};
fs.writeFileSync(O,JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));
