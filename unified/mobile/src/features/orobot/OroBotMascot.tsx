import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Image, StyleSheet, Text, View } from 'react-native';
export type MascotState='idle'|'thinking'|'responding'|'success'|'error'|'welcome';
const art=require('../../../assets/orobot/avatar-256.png');
const icon=require('../../../assets/orobot/icon-128.png');
export function OroBotMascot({size=72,state='idle'}:{size?:number;state?:MascotState}) {
  const [reduced,setReduced]=useState(true),[blink,setBlink]=useState(false);
  const motion=useRef(new Animated.Value(0)).current;
  useEffect(()=>{let live=true;void AccessibilityInfo.isReduceMotionEnabled().then((v)=>{if(live)setReduced(v);}).catch(()=>{});const sub=AccessibilityInfo.addEventListener('reduceMotionChanged',setReduced);return()=>{live=false;sub.remove();};},[]);
  useEffect(()=>{
    if(reduced)return;
    const anim=Animated.loop(Animated.sequence([Animated.timing(motion,{toValue:1,duration:state==='thinking'?650:1600,easing:Easing.inOut(Easing.sin),useNativeDriver:true}),Animated.timing(motion,{toValue:0,duration:state==='thinking'?650:1600,easing:Easing.inOut(Easing.sin),useNativeDriver:true})]));anim.start();
    let close:ReturnType<typeof setTimeout>|undefined;const timer=setInterval(()=>{setBlink(true);close=setTimeout(()=>setBlink(false),120);},6000);
    return()=>{anim.stop();motion.setValue(0);clearInterval(timer);if(close)clearTimeout(close);setBlink(false);};
  },[motion,reduced,state]);
  const badge={idle:'',thinking:'···',responding:'…',success:'✓',error:'!',welcome:''}[state];
  return <View accessibilityLabel={`OroBot ${state}`} style={{width:size,height:size}}>
    <Animated.View style={{width:size,height:size,transform:[{translateY:motion.interpolate({inputRange:[0,1],outputRange:[0,state==='welcome'?-4:-2]})},{scale:motion.interpolate({inputRange:[0,1],outputRange:[1,state==='responding'?1.025:1]})}]}}>
      <Image source={size<=56?icon:art} resizeMode="contain" accessible={false} style={{width:size,height:size}}/>
      {blink&&!reduced?<><View style={[styles.lid,{left:'28%'}]}><View style={styles.eye}/></View><View style={[styles.lid,{left:'56%'}]}><View style={styles.eye}/></View></>:null}
    </Animated.View>
    {badge?<Text accessibilityLabel={state} style={[styles.badge,{backgroundColor:state==='error'?'#AC2334':'#003888'}]}>{badge}</Text>:null}
  </View>;
}
export function OroBotWelcome(){return <Image source={require('../../../assets/orobot/welcome-512.png')} accessibilityLabel="Custom OroBot mascot, Oro Site community identity" resizeMode="contain" style={{width:160,height:160,alignSelf:'center'}}/>;}
const styles=StyleSheet.create({lid:{position:'absolute',top:'39%',height:'10%',width:'17%',backgroundColor:'#111929',alignItems:'center',justifyContent:'center',borderRadius:9},eye:{height:2,width:'75%',backgroundColor:'#E9FFFF',borderRadius:4},badge:{position:'absolute',right:0,bottom:0,color:'#FFF',borderColor:'#FFD239',borderWidth:2,borderRadius:12,minWidth:22,textAlign:'center',fontSize:14,fontWeight:'800'}});
