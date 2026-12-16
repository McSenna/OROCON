import { useState,useEffect } from 'react';
import { Keyboard,Pressable,StyleSheet,Text,View } from 'react-native';
import { useIsFocused } from '@react-navigation/native';
import { useAuth } from '@/src/context/AuthContext';
import { OroBotMascot } from './OroBotMascot';
/** Home's in-flow assistant entry. The legacy export name remains for compatibility. */
export function OroBotFloatingButton({onPress}:{onPress:()=>void}) {
  const {user}=useAuth(),focused=useIsFocused();const [keyboard,setKeyboard]=useState(false);
  useEffect(()=>{const show=Keyboard.addListener('keyboardDidShow',()=>setKeyboard(true)),hide=Keyboard.addListener('keyboardDidHide',()=>setKeyboard(false));return()=>{show.remove();hide.remove();};},[]);
  if(!user||!focused||keyboard)return null;
  return <Pressable accessibilityRole="button" accessibilityLabel="Open OroBot, your virtual barangay assistant" onPress={onPress} style={styles.button}><OroBotMascot size={48}/><View style={styles.copy}><Text style={styles.label}>Ask OroBot</Text><Text style={styles.description}>Your virtual barangay assistant</Text></View></Pressable>;
}
const styles=StyleSheet.create({button:{flexDirection:'row',gap:12,alignItems:'center',minHeight:72,padding:12,borderRadius:18,backgroundColor:'#FFF',borderColor:'#F6BF27',borderWidth:2},copy:{flex:1,minWidth:0},label:{fontSize:16,lineHeight:24,fontWeight:'800',color:'#04367F'},description:{fontSize:14,lineHeight:21,color:'#526175'}});
