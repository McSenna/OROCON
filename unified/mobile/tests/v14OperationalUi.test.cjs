const {test}=require('node:test'),assert=require('node:assert/strict');
const React=require('react');
const loadTs=require('./helpers/loadTs.cjs');

test('actual tab-bar adapter allocates four routes without removing nested service state',()=>{
 const BottomTabBar=()=>null;
 const load=loadTs({'@react-navigation/bottom-tabs':{BottomTabBar},'react-native':{StyleSheet:{flatten:v=>v}}});
 const Bar=load('src/navigation/OperationalTabBar.tsx').OperationalTabBar;
 const names=['DashboardTab','ServicesTab','RequestsTab','AppointmentsTab','DocumentsTab','ComplaintsTab','ProfileTab'];
 const routes=names.map(name=>({key:name,name}));const descriptors=Object.fromEntries(names.map(n=>[n,{options:{}}]));
 for(let index=0;index<names.length;index++){
  const state={routes,index,key:'tabs',type:'tab',stale:false,routeNames:names};const original=JSON.stringify(state);
  const element=Bar({state,descriptors});
  assert.equal(element.type,BottomTabBar);
  assert.equal(element.props.state.routes.map(v=>v.name).join(','),'DashboardTab,ServicesTab,RequestsTab,ProfileTab');
  assert.equal(element.props.state.routes[element.props.state.index].name,index>=3&&index<=5?'RequestsTab':names[index]);
  assert.equal(JSON.stringify(state),original);
 }
 descriptors.ComplaintsTab.options.tabBarStyle={display:'none'};
 assert.equal(Bar({state:{routes,index:5},descriptors}),null);
});

test('complaint camera opens for the current authorized resident under the real identity lock',()=>{
 const Camera=()=>null,Policy=()=>null,Shell=()=>null;
 let user={id:7},canFileComplaints=true;
 const load=loadTs({'react-native':{Text:'Text'},'./CameraScreen':{CameraScreen:Camera},
  '@/src/context/AuthContext':{useAuth:()=>({user})},'@/src/hooks/useVerificationAccess':{useVerificationAccess:()=>({canFileComplaints})},
  '@/src/config/registrationRelease':{officialApplicationEnabled:()=>true,officialRegistrationEnabled:()=>false},
  '@/src/components/services/IdentityPolicyNotice':{IdentityPolicyNotice:Policy},
  '@/src/components/services/ServiceScreenShell':{ServiceScreenShell:Shell}});
 const Screen=load('src/screens/AuthenticatedCameraScreen.tsx').AuthenticatedCameraScreen;
 const props=(returnTo,complaintUserId)=>({route:{params:{returnTo,complaintUserId}},navigation:{}});
 assert.equal(Screen(props('Complaint',7)).type,Camera);
 assert.equal(Screen(props('OcrUpload',7)).type,Policy);
 assert.equal(Screen(props('Complaint',8)).type,Shell);
 canFileComplaints=false;assert.equal(Screen(props('Complaint',7)).type,Shell);
 canFileComplaints=true;user=null;assert.equal(Screen(props('Complaint',7)).type,Shell);
});

test('document availability supports opaque fee IDs and explicit free policies without inventing missing configuration',()=>{
 const {documentAvailability:available}=loadTs()('src/utils/documentAvailability.ts');
 const type={policy:{configured:true,sha256:'a'.repeat(64)},fee:{id:'f'.repeat(32),amount_centavos:0}};
 assert.equal(available(type).ready,true);
 assert.equal(available({...type,fee:{...type.fee,amount_centavos:100}}).ready,true);
 for(const value of [null,{...type,policy:{configured:false}},{...type,fee:null},{...type,fee:{...type.fee,amount_centavos:-1}},{...type,fee:{...type.fee,amount_centavos:'0'}},{...type,fee:{...type.fee,id:''}}]) assert.equal(available(value).ready,false);
});

test('restricted registration returns guests to login and authenticated residents to their existing home',()=>{
 for(const guest of [true,false]){
  const calls=[],navigation={getState:()=>({routeNames:guest?['Welcome','Login']:['MainTabs','Camera']}),navigate:n=>calls.push(n)};
  const load=loadTs({'@react-navigation/native':{useNavigation:()=>navigation},'@expo/vector-icons':{Ionicons:'Icon'},
   'react-native':{ScrollView:'ScrollView',Text:'Text',View:'View',StyleSheet:{create:v=>v}},
   'react-native-safe-area-context':{SafeAreaView:'SafeAreaView'},'@/src/components/PrimaryButton':{PrimaryButton:'PrimaryButton'}});
  const tree=load('src/components/services/IdentityPolicyNotice.tsx').IdentityPolicyNotice();
  function find(v){if(!v||typeof v!=='object')return null;if(v.type==='PrimaryButton')return v;for(const child of React.Children.toArray(v.props?.children)){const result=find(child);if(result)return result;}return null;}
  const button=find(tree);assert.equal(button.props.label,guest?'Back to Login':'Back to Home');button.props.onPress();assert.deepEqual(calls,[guest?'Login':'MainTabs']);
 }
});
