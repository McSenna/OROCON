const {test}=require('node:test'),assert=require('node:assert/strict');
const {StackRouter,StackActions,CommonActions}=require('@react-navigation/routers');
const React=require('react'),{act,create}=require('react-test-renderer');
const loadTs=require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT=true;

test('actual installed v7 stack router reproduces a fresh complaint navigator on navigate; popTo retains the existing navigator',()=>{
 const router=StackRouter({});
 const serviceState={key:'existing-tabs',index:5,routes:[{key:'complaints',name:'ComplaintsTab',state:{key:'existing-complaint-stack',index:0,routes:[{key:'existing-complaint-form',name:'Complaint'}]}}]};
 const state={stale:false,type:'stack',key:'root',index:1,routeNames:['MainTabs','Camera'],preloadedRoutes:[],routes:[{key:'existing-main',name:'MainTabs',state:serviceState},{key:'camera',name:'Camera',params:{returnTo:'Complaint',complaintUserId:7}}]};
 const options={routeNames:state.routeNames,routeParamList:{},routeGetIdList:{}};
 const payload={screen:'ComplaintsTab',params:{screen:'Complaint',params:{capturedImageUri:'file:///fictional.jpg',capturedImageOwnerId:7}}};
 const before=JSON.stringify(state);
 const broken=router.getStateForAction(state,CommonActions.navigate('MainTabs',payload),options);
 assert.equal(broken.routes.length,3);assert.notEqual(broken.routes[2].key,'existing-main');assert.equal(broken.routes[2].state,undefined);
 const fixed=router.getStateForAction(state,StackActions.popTo('MainTabs',payload),options);
 assert.equal(fixed.routes.length,1);assert.equal(fixed.routes[0].key,'existing-main');assert.equal(fixed.routes[0].state,serviceState);
 assert.equal(fixed.routes[0].params.params.params.capturedImageOwnerId,7);
 assert.equal(JSON.stringify(state),before);
});

test('actual complaint CameraScreen waits for readiness and returns capture/gallery to the existing owner-bound form',async()=>{
 let captures=0,permissionRequests=0;const returns=[];
 const Camera=React.forwardRef((props,ref)=>{React.useImperativeHandle(ref,()=>({takePictureAsync:async()=>{captures++;return{uri:'file:///fictional-camera.jpg'}}}));return React.createElement('CameraView',props)});
 const native=Object.fromEntries(['View','Text','Pressable','ActivityIndicator','Image'].map(name=>[name,name]));
 native.StyleSheet={create:v=>v,absoluteFillObject:{}};native.Alert={alert(){throw Error('Unexpected alert')}};
 native.Platform={OS:'android',select:v=>v.android??v.default};
 const load=loadTs({'react-native':native,'expo-camera':{CameraView:Camera,useCameraPermissions:()=>[{granted:true},()=>{}]},
  'expo-image-picker':{MediaTypeOptions:{Images:'Images'},requestMediaLibraryPermissionsAsync:async()=>{permissionRequests++;return{granted:false}},launchImageLibraryAsync:async()=>({canceled:false,assets:[{uri:'file:///fictional-gallery.jpg'}]})},
  'expo-image-manipulator':{},'@expo/vector-icons':{Ionicons:'Icon'},'react-native-safe-area-context':{SafeAreaView:'SafeAreaView'},
  '@/src/context/RegistrationContext':{useRegistration:()=>({idType:null})}});
 const Screen=load('src/screens/CameraScreen.tsx').CameraScreen;
 const props={navigation:{popTo:(...args)=>returns.push(args),navigate(){throw Error('Must retain the existing form')},goBack(){}},route:{params:{returnTo:'Complaint',complaintUserId:7}}};
 let tree;await act(async()=>{tree=create(React.createElement(Screen,props))});
 const capture=()=>tree.root.findByProps({accessibilityLabel:'Capture complaint photo'});
 assert.equal(capture().props.disabled,true);
 await act(async()=>tree.root.findByType('CameraView').props.onCameraReady());
 assert.equal(capture().props.disabled,false);
 await act(async()=>capture().props.onPress());
 assert.equal(captures,1);assert.equal(returns[0][0],'MainTabs');assert.equal(returns[0][1].params.params.capturedImageUri,'file:///fictional-camera.jpg');
 assert.equal(returns[0][1].params.params.capturedImageOwnerId,7);
 const gallery=tree.root.findAllByType('Pressable').find(p=>p.findAllByType('Text').some(t=>t.children.includes('Gallery')));
 await act(async()=>gallery.props.onPress());
 assert.equal(permissionRequests,0);assert.equal(returns[1][1].params.params.capturedImageUri,'file:///fictional-gallery.jpg');
 await act(async()=>tree.unmount());
});
