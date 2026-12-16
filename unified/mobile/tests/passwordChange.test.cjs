const { test }=require('node:test');const assert=require('node:assert/strict');const React=require('react');const {act,create}=require('react-test-renderer');const axios=require('axios');const createLoader=require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT=true;
const deferred=()=>{let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no});return {promise,resolve,reject};};
const account={id:101,name:'Synthetic Account',email:'synthetic@example.invalid',role:'resident',verification_status:'verified',service_capabilities:{document_requests:true,appointments:true,complaints:true,identity_assurance:'full'}};
async function setup({pending=deferred(),realAuth=false}={}) {
  let view,signouts=0,state;const alerts=[];const values=new Map();
  const disk={getAllKeys:async()=>[...values.keys()],multiRemove:async keys=>keys.forEach(key=>values.delete(key)),getItem:async key=>values.get(key)??null,setItem:async(key,value)=>values.set(key,value),removeItem:async key=>values.delete(key)};
  const api={get:async()=>({data:{success:true,data:{user:account}}}),post:async path=>path==='/profile/change-password'?pending.promise:{data:{success:true}}};
  const mocks={'react-native':{View:'View',Text:'Text',TextInput:'TextInput',Pressable:'Pressable',StyleSheet:{create:value=>value},Alert:{alert:(...args)=>alerts.push(args)}},'@expo/vector-icons':{Ionicons:'Icon'},'@/src/services/api':api,'@react-native-async-storage/async-storage':disk};
  for(const component of ['AppHeader','Card','PrimaryButton'])mocks['@/src/components/'+component]={[component]:component};
  mocks['@/src/components/services/ServiceScreenShell']={ServiceScreenShell:'ServiceScreenShell'};
  if(!realAuth)mocks['@/src/context/AuthContext']={useAuth:()=>({signOut:async()=>{signouts++;},sessionEpoch:0})};
  const load=createLoader(mocks);const {ChangePasswordScreen}=load('src/screens/ChangePasswordScreen.tsx');const boundary=load('src/utils/sessionBoundary.ts');
  const screen=React.createElement(ChangePasswordScreen,{navigation:{goBack:()=>{}}});
  if(realAuth){const context=load('src/context/AuthContext.tsx');function Probe(){state=context.useAuth();return null;}await act(async()=>{view=create(React.createElement(context.AuthProvider,null,React.createElement(Probe),screen));});}
  else await act(async()=>{view=create(screen);});
  return {pending,alerts,values,load,boundary,get state(){return state;},get signouts(){return signouts;},get root(){return view.root;},
    async submit(){for(const [placeholder,value]of[['Enter current password','SyntheticCurrent1'],['Enter new password','SyntheticNext2'],['Confirm new password','SyntheticNext2']])await act(async()=>view.root.findAllByType('TextInput').find(node=>node.props.placeholder===placeholder).props.onChangeText(value));await act(async()=>view.root.findByType('PrimaryButton').props.onPress());},
    async success(){await act(async()=>{pending.resolve({data:{success:true,message:'Password updated.',data:{reauthenticate:true,current_session_revoked:true,other_sessions_revoked:false}}});});},
    async fail(status,message,data={}){await act(async()=>{pending.reject(new axios.AxiosError('Synthetic rejection','ERR_BAD_RESPONSE',{}, {}, {status,data:{success:false,message,data}}));});},
    async unmount(){await act(async()=>view.unmount());},text(){return view.root.findAllByType('Text').flatMap(node=>node.children.filter(child=>typeof child==='string')).join(' ');}};
}
test('confirmed password change clears authenticated authority and protected caches',async()=>{
  const h=await setup({realAuth:true});assert.equal(h.state.user.id,101);h.values.set('profile:101','Synthetic cached');h.values.set('preferences:theme','dark');
  await h.submit();await h.success();await act(async()=>{await h.load('src/services/protectedCache.ts').protectedCache.whenIdle();});
  assert.equal(h.state.user,null);assert.equal(h.state.cacheSession,null);assert.equal(h.values.has('profile:101'),false);assert.equal(h.values.get('preferences:theme'),'dark');await h.unmount();
});
test('incorrect current password displays failure and retains valid authentication',async()=>{
  const h=await setup();await h.submit();await h.fail(401,'Current password is incorrect.');assert.equal(h.signouts,0);assert.match(h.text(),/Current password is incorrect/);await h.unmount();
});
test('throttling gives the existing server retry guidance without logout',async()=>{
  const h=await setup();await h.submit();await h.fail(429,'Too many password attempts.',{retry_after:900});assert.equal(h.signouts,0);assert.match(h.text(),/15 minutes|900 seconds/);await h.unmount();
});
test('late successful change cannot sign out a replacement account',async()=>{
  const h=await setup();await h.submit();h.boundary.advanceSession();await h.success();assert.equal(h.signouts,0);assert.equal(h.alerts.length,0);await h.unmount();
});
test('unmounted completion clears same-session authority without late UI alerts',async()=>{
  const h=await setup();await h.submit();await h.unmount();await h.success();assert.equal(h.signouts,1);assert.equal(h.alerts.length,0);
});
test('uncertain password commit requires sign-in rather than claiming an unchanged credential',async()=>{
  const h=await setup();await h.submit();await h.fail(503,'Password change could not be confirmed.',{code:'PASSWORD_CHANGE_UNCONFIRMED',reauthenticate:true});assert.equal(h.signouts,1);assert.ok(!h.text().includes('Current password is incorrect.'));await h.unmount();
});

test('lost transport response treats the outcome as uncertain and clears caller authority',async()=>{
  const h=await setup();await h.submit();
  await act(async()=>h.pending.reject(new axios.AxiosError('Synthetic timeout','ECONNABORTED')));
  assert.equal(h.signouts,1);assert.match(h.text(),/could not be confirmed/);assert.equal(h.alerts.length,1);await h.unmount();
});
