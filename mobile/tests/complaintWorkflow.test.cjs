/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname,'../src/utils/complaintWorkflow.ts'),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText,{exports:output.exports,module:output});
const { prepareComplaintPhoto, ownedComplaints } = output.exports;
test('camera and gallery photos use normalized JPEG metadata and matching multipart name', async () => {
  for (const uri of ['file:///camera/image.jpg','content://gallery/photo.heic','file:///gallery/photo.png']) {
    let received;
    const result = await prepareComplaintPhoto(uri,async (value) => { received = value; return { uri:'file:///normalized.jpg',width:1600,height:1000,base64:'YWJj' }; });
    assert.equal(received,uri); assert.equal(result.type,'image/jpeg'); assert.equal(result.name,'complaint-evidence.jpg'); assert.equal(result.bytes,3);
    assert.equal(result.base64,undefined);
  }
});
test('remote, empty and oversized photo preparation fails before submission', async () => {
  const valid = async () => ({ uri:'file:///normalized.jpg',width:1,height:1,base64:'YWJj' });
  await assert.rejects(prepareComplaintPhoto('https://example.invalid/photo.jpg',valid));
  await assert.rejects(prepareComplaintPhoto('file:///empty.jpg',async()=>({uri:'file:///normalized.jpg',width:0,height:0,base64:''})));
  await assert.rejects(prepareComplaintPhoto('file:///large.jpg',async()=>({uri:'file:///normalized.jpg',width:2000,height:2000,base64:'A'.repeat(7*1024*1024+8)})));
});
test('complaint tracking rejects foreign rows, raw storage paths, unsupported status and missing revision', () => {
  const row={id:7,user_id:3,category:'Noise',complaint_text:'Synthetic',image:'complaint/image/7',status:'pending',response:null,revision:'a'.repeat(64)};
  assert.equal(ownedComplaints([row],3)?.length,1);
  for (const change of [{user_id:4},{image:'uploads/private.jpg'},{status:'approved'},{revision:undefined},{response:[]}]) assert.equal(ownedComplaints([{...row,...change}],3),null);
});
