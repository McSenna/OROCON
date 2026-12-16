const {test}=require('node:test');const assert=require('node:assert/strict');const React=require('react');const renderer=require('react-test-renderer');const loader=require('./helpers/loadTs.cjs');global.IS_REACT_ACT_ENVIRONMENT=true;
// Complete server receipt, including the sealed revision. Missing revisions must
// remain invalid after basic/manual registration was added.
const receipt={registration_status:'pending',automatic_activation:false,workflow_state:'awaiting_biometrics',biometric_status:'pending',revision:1,submission_recorded:true,requires_fresh_login:true,intake_id:'a'.repeat(32)};
async function mount(options={}){let tree,listener,release;let navigations=0;const calls=[];
 class Client{async submit(){calls.push('submit');if(options.deferred)return new Promise(resolve=>{release=resolve;});return options.receipt??receipt;}reset(){calls.push('reset');}}
 const native={AppState:{addEventListener(_,fn){listener=fn;return{remove(){}};}}};for(const n of ['Button','ScrollView','Text','TextInput','View'])native[n]=n;
 const load=loader({...require('./helpers/registrationPresentation.cjs'),'react-native':native,'./client':{IntegrationClient:Client}},{__DEV__:true});const Screen=load('src/features/module01aIntegration/IntegrationScreen.tsx').IntegrationScreen;
 await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:options.enabled??true,onContinueKyc:()=>{navigations++;}}));});
 return{tree,calls,navigations:()=>navigations,text:()=>JSON.stringify(tree.toJSON()),async press(title){await renderer.act(async()=>{const button=tree.root.findAllByType('Button').find(b=>b.props.title===title);assert.ok(button,title);if(!button.props.disabled)button.props.onPress();for(let i=0;i<8;i++)await Promise.resolve();});},async background(){await renderer.act(async()=>listener('background'));},async release(){await renderer.act(async()=>release(receipt));},async close(){await renderer.act(async()=>tree.unmount());}};
}
test('KYC handoff appears only after a complete pending submission receipt and carries no credentials',async()=>{const h=await mount();assert.doesNotMatch(h.text(),/Continue pending applicant KYC/);await h.press('Submit exactly one PENDING synthetic account');assert.match(h.text(),/Continue pending applicant KYC/);await h.press('Continue pending applicant KYC — fresh login');assert.equal(h.navigations(),1);assert.deepEqual(h.calls,['submit']);await h.close();});
test('incomplete or activation-bearing submission cannot authorize KYC navigation',async()=>{for(const r of [{registration_status:'pending',automatic_activation:false},{...receipt,revision:undefined},{...receipt,revision:0},{...receipt,automatic_activation:true},{...receipt,workflow_state:'approved'},{...receipt,requires_fresh_login:false}]){const h=await mount({receipt:r});await h.press('Submit exactly one PENDING synthetic account');assert.doesNotMatch(h.text(),/Continue pending applicant KYC/);assert.match(h.text(),/receipt unconfirmed/);assert.equal(h.navigations(),0);await h.close();}});
test('late submission after backgrounding cannot restore a discarded handoff',async()=>{const h=await mount({deferred:true});await h.press('Submit exactly one PENDING synthetic account');await h.background();await h.release();assert.doesNotMatch(h.text(),/Continue pending applicant KYC/);assert.equal(h.navigations(),0);assert.ok(h.calls.includes('reset'));await h.close();});
test('unified application starts only through its explicit isolated endpoint gate',async()=>{
 let tree;const load=loader({'react-native':{Text:'Text'},'react-native-safe-area-context':{SafeAreaProvider:'SafeAreaProvider'},
 './src/UnifiedApplication':{__esModule:true,default:()=>React.createElement('UnifiedApplication')}},
 {__DEV__:true,process:{env:{EXPO_PUBLIC_UNIFIED_LAB:'1',EXPO_PUBLIC_UNIFIED_API_BASE:'http://127.0.0.1:33939/api/index.php'}}});
 const App=load('App.tsx').default;await renderer.act(async()=>{tree=renderer.create(React.createElement(App));});
 assert.equal(tree.root.findAllByType('UnifiedApplication').length,1);await renderer.act(async()=>tree.unmount());
});
