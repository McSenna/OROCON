import { useCallback,useEffect,useRef,useState } from 'react';
import { AppState,KeyboardAvoidingView,Platform,Pressable,ScrollView,StyleSheet,Text,TextInput,View } from 'react-native';
import { useFocusEffect,useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '@/src/context/AuthContext';
import type { AuthenticatedStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { OROBOT_ACTION_LABELS,openOroBotAction,readOroBotAnswer,type OroBotAnswer } from './contracts';
import { OroBotMascot,OroBotWelcome } from './OroBotMascot';
type Turn={question:string;response:OroBotAnswer};
const questions=['How do I request a document?','Magkano ang Barangay Certification?','Paano mag-book ng appointment?','Where can I view my receipts?'];
export function OroBotScreen(){
  const {user,sessionEpoch}=useAuth();const navigation=useNavigation<NativeStackNavigationProp<AuthenticatedStackParamList>>();
  const [question,setQuestion]=useState(''),[turns,setTurns]=useState<Turn[]>([]),[message,setMessage]=useState(''),[busy,setBusy]=useState(false),[owner,setOwner]=useState(user?.id);
  const epoch=useRef(0),lock=useRef(false),active=useRef(false),context=useRef<string|null>(null),pending=useRef<AbortController|null>(null);
  const foreground=useRef(true),scroll=useRef<ScrollView>(null);
  const retire=useCallback(()=>{epoch.current++;pending.current?.abort();pending.current=null;lock.current=false;context.current=null;},[]);
  const clear=useCallback(()=>{retire();setQuestion('');setTurns([]);setMessage('');setBusy(false);},[retire]);
  useEffect(()=>{setOwner(user?.id);clear();},[user?.id,sessionEpoch,clear]);
  useFocusEffect(useCallback(()=>{active.current=true;return()=>{active.current=false;clear();};},[clear]));
  useEffect(()=>{const s=AppState.addEventListener('change',(state)=>{foreground.current=state==='active';if(!foreground.current)clear();});return()=>{retire();s.remove();};},[clear,retire]);
  const ask=async()=>{
    if(!user?.id||!active.current||!foreground.current||lock.current||!question.trim())return;
    lock.current=true;setBusy(true);setMessage('');const asked=question.trim(),e=epoch.current;const controller=new AbortController();pending.current=controller;
    const current=()=>e===epoch.current&&active.current&&foreground.current;
    try{
      const {data}=await api.post('/services/assistant',{question:asked,...(context.current?{context_service:context.current}:{})},{signal:controller.signal,timeout:15000});
      if(!current())return;const result=data.success?readOroBotAnswer(data.data):null;if(!result)throw Error('Invalid answer');
      context.current=result.context_service;setTurns((old)=>[...old.slice(-9),{question:asked,response:result}]);setQuestion('');
    }catch{if(current())setMessage('OroBot is unavailable. Your question was not confirmed. You may retry; no account or service record was changed.');}
    finally{if(current()){lock.current=false;pending.current=null;setBusy(false);}}
  };
  const visible=owner===user?.id?turns:[];
  if(!user)return <SafeAreaView><Text>Sign in to use OroBot.</Text></SafeAreaView>;
  return <SafeAreaView style={styles.safe} edges={['top','left','right','bottom']}><KeyboardAvoidingView style={styles.flex} behavior={Platform.OS==='ios'?'padding':undefined}>
    <View style={styles.header}><OroBotMascot size={64} state={busy?'thinking':message?'error':visible.length?'responding':'welcome'}/><View style={styles.headerText}><Text accessibilityRole="header" style={styles.title}>OroBot</Text><Text style={styles.subtitle}>Your Virtual Barangay Assistant</Text><Text style={styles.community}>Barangay 34 Oro Site · OroConnect</Text></View></View>
    <ScrollView ref={scroll} onContentSizeChange={()=>scroll.current?.scrollToEnd?.({animated:false})} style={styles.flex} contentContainerStyle={styles.conversation} keyboardShouldPersistTaps="handled">
      {!visible.length?<View style={styles.welcome}><OroBotWelcome/><Text style={styles.heading}>Hello! Kumusta? How can I help?</Text><Text style={styles.body}>Ask about OroConnect services in English, Filipino or both. I am a virtual assistant, not a barangay official.</Text><Text style={styles.notice}>AI answers require an authorized provider. If unavailable, a clearly labeled approved guide is used. Never send passwords, OTP, personal ID details, ID images or biometrics.</Text>
        {questions.map((q)=><Pressable key={q} accessibilityRole="button" disabled={busy} onPress={()=>setQuestion(q)} style={styles.suggestion}><Text style={styles.link}>{q}</Text></Pressable>)}</View>:null}
      {visible.map((t,i)=><View key={i} style={styles.turn}><View style={styles.userBubble}><Text style={styles.userText}>You: {t.question}</Text></View><View style={styles.botBubble}><View style={styles.identity}><OroBotMascot size={36} state={t.response.mode==='privacy_blocked'?'error':'success'}/><Text style={styles.botName}>OroBot</Text></View><Text selectable style={styles.body}>{t.response.answer}</Text>
        <Text style={styles.notice}>{t.response.mode==='ai_grounded_conversation'?'AI-generated explanation · verify the current source details below.':t.response.mode==='approved_guide'?'Approved guide; no AI used':t.response.mode==='privacy_blocked'?'Privacy protection · not sent to AI':'No approved answer available'}</Text>
        {t.response.sources.map((s,j)=><Text key={j} style={styles.source}>{s.reference} · {s.version}{s.fee_version?` · fee ${s.fee_version}`:''}{s.policy_source?` · policy ${s.policy_source.version}`:''}</Text>)}
        {t.response.actions.map((a)=><Pressable key={a} accessibilityRole="button" accessibilityLabel={OROBOT_ACTION_LABELS[a]} style={styles.action} onPress={()=>openOroBotAction(navigation,a)}><Text style={styles.link}>{OROBOT_ACTION_LABELS[a]}</Text></Pressable>)}</View></View>)}
      {busy?<View accessibilityLiveRegion="polite" style={styles.identity}><OroBotMascot state="thinking" size={48}/><Text style={styles.body}>OroBot is thinking…</Text></View>:null}
      {message?<View><Text accessibilityRole="alert" style={styles.error}>{message}</Text><Pressable accessibilityRole="button" disabled={busy||!question.trim()} style={styles.action} onPress={()=>void ask()}><Text style={styles.link}>Retry question</Text></Pressable></View>:null}
    </ScrollView>
    <View style={styles.composer}><TextInput accessibilityLabel="Ask OroBot" placeholder="Ask a general barangay service question…" value={question} onChangeText={setQuestion} maxLength={500} editable={!busy} multiline style={styles.input}/><Pressable accessibilityRole="button" accessibilityLabel="Send to OroBot" disabled={busy||!question.trim()} onPress={()=>void ask()} style={[styles.send,(busy||!question.trim())&&styles.disabled]}><Text style={styles.sendText}>Send</Text></Pressable></View>
    <Pressable accessibilityRole="button" onPress={clear} style={styles.clear}><Text style={styles.link}>Clear conversation</Text></Pressable><Text style={styles.privacy}>Chat stays in this view and clears on background, leaving this screen or signing out. Raw chat/history are not sent to AI.</Text>
  </KeyboardAvoidingView></SafeAreaView>;
}
const styles=StyleSheet.create({safe:{flex:1,backgroundColor:'#F2F6FC'},flex:{flex:1},header:{flexDirection:'row',alignItems:'center',gap:12,padding:16,backgroundColor:'#063A88',borderBottomWidth:3,borderBottomColor:'#FFC82D'},headerText:{flex:1,minWidth:0},title:{fontSize:25,fontWeight:'800',color:'#FFDA4C'},subtitle:{fontSize:15,fontWeight:'600',color:'#FFF'},community:{fontSize:12,color:'#D7E8FF',marginTop:3},conversation:{width:'100%',maxWidth:700,alignSelf:'center',padding:16,paddingBottom:24,gap:14},welcome:{gap:10},heading:{fontSize:21,fontWeight:'800',color:'#06377D'},body:{fontSize:15,lineHeight:23,color:'#172C4B'},notice:{fontSize:12,lineHeight:18,color:'#485B73',marginVertical:8},suggestion:{padding:13,minHeight:48,justifyContent:'center',backgroundColor:'#FFF',borderRadius:12,borderWidth:1,borderColor:'#C3D5F1'},link:{fontSize:14,color:'#073D88',fontWeight:'700'},turn:{gap:10},userBubble:{alignSelf:'flex-end',maxWidth:'92%',padding:13,borderRadius:17,backgroundColor:'#064194'},userText:{color:'#FFF',fontSize:15,lineHeight:23},botBubble:{alignSelf:'flex-start',width:'100%',padding:14,borderRadius:17,backgroundColor:'#FFF',borderColor:'#D5DEED',borderWidth:1},identity:{flexDirection:'row',alignItems:'center',gap:8},botName:{fontWeight:'800',color:'#073D88',fontSize:15},source:{fontSize:11,color:'#526A85',marginBottom:4},action:{minHeight:48,justifyContent:'center',padding:10,borderRadius:10,borderWidth:1,borderColor:'#CCDAEE',marginTop:6},composer:{flexDirection:'row',gap:8,padding:12,backgroundColor:'#FFF',alignItems:'flex-end'},input:{flex:1,minHeight:48,maxHeight:130,padding:12,borderWidth:1,borderColor:'#B8CBE6',borderRadius:13,fontSize:15,color:'#172C4B'},send:{minHeight:48,minWidth:60,justifyContent:'center',alignItems:'center',padding:10,borderRadius:12,backgroundColor:'#064194'},sendText:{color:'#FFF',fontWeight:'800'},disabled:{opacity:0.45},error:{color:'#9C2535',fontSize:14,lineHeight:20},clear:{minHeight:48,alignItems:'center',justifyContent:'center'},privacy:{fontSize:11,color:'#536781',textAlign:'center',paddingHorizontal:14,paddingBottom:8}});
