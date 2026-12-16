import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { AuthenticatedStackParamList } from '@/src/navigation/types';
export const OROBOT_TOPICS=['Barangay Business Clearance','Barangay Certification','Certificate of Indigency','registration','appointments','complaints','receipts','navigation','barangay_services'];
export const OROBOT_ACTIONS=['documents','appointment','requests','receipts','profile','complaint'] as const;
export type OroBotAction=typeof OROBOT_ACTIONS[number];
export type OroBotAnswer={answer:string;mode:string;provider_used:boolean;context_service:string|null;sources:{reference:string;version:string;sha256?:string;fee_version?:string;policy_source?:{version:string|null;sha256:string|null}}[];actions:OroBotAction[]};
export function readOroBotAnswer(v:unknown):OroBotAnswer|null {
  if(!v||typeof v!=='object')return null;
  const a=v as OroBotAnswer;
  if(typeof a.answer!=='string'||!a.answer.trim()||a.answer.length>30000||!['ai_grounded_conversation','approved_guide','guide_unavailable','privacy_blocked'].includes(a.mode)||a.provider_used!==(a.mode==='ai_grounded_conversation')
    ||(a.context_service!==null&&!OROBOT_TOPICS.includes(a.context_service))||!Array.isArray(a.sources)||a.sources.length>10||!a.sources.every((s)=>s&&typeof s.reference==='string'&&s.reference.length<=120&&typeof s.version==='string'&&s.version.length<=80&&(s.fee_version===undefined||(typeof s.fee_version==='string'&&s.fee_version.length<=80))&&(s.policy_source===undefined||(s.policy_source&&typeof s.policy_source.version==='string'&&s.policy_source.version.length<=80&&typeof s.policy_source.sha256==='string'&&/^[a-f0-9]{64}$/.test(s.policy_source.sha256))))
    ||!Array.isArray(a.actions)||a.actions.length>6||!a.actions.every((s)=>OROBOT_ACTIONS.includes(s)))return null;
  return a;
}
export const OROBOT_ACTION_LABELS:Record<OroBotAction,string>={documents:'Open Documents',appointment:'Book Appointment',requests:'View My Requests',receipts:'View My Receipts',profile:'Open Profile',complaint:'Submit Complaint'};
/** Exhaustive fixed routes. A model never provides a URL, route name or transaction body. */
export function openOroBotAction(n:NativeStackNavigationProp<AuthenticatedStackParamList>,a:OroBotAction):void {
  switch(a){
    case 'documents':n.navigate('MainTabs',{screen:'DocumentsTab',params:{screen:'RequestDocument'}});break;
    case 'appointment':n.navigate('MainTabs',{screen:'AppointmentsTab',params:{screen:'Appointment'}});break;
    case 'requests':n.navigate('MainTabs',{screen:'RequestsTab'});break;
    case 'receipts':n.navigate('PaymentRecords');break;
    case 'profile':n.navigate('MainTabs',{screen:'ProfileTab',params:{screen:'Profile'}});break;
    case 'complaint':n.navigate('MainTabs',{screen:'ComplaintsTab',params:{screen:'Complaint'}});break;
  }
}
