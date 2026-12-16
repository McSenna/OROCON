"""Record established findings;do not infer a crash cause from a general error."""
from pathlib import Path
import datetime,json,subprocess
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'EXPO-GO-CLIENT-ERROR-CLASSIFICATION.json'
assert not O.exists(),'PRESERVE_PREVIOUS_CLIENT_ERROR_CLASSIFICATION'
script="""const b=require('expo/bundledNativeModules.json'),p=require('./package.json'),s=require('semver');
const names=['react-native','react-native-reanimated','react-native-worklets','react-native-screens','react-native-gesture-handler','react-native-safe-area-context','expo-camera','expo-image-picker','expo-file-system'];
console.log(JSON.stringify(names.map(name=>({name,declared:p.dependencies[name],installed:require(name+'/package.json').version,sdk54:b[name],satisfies_sdk54_range:s.satisfies(require(name+'/package.json').version,b[name])}))));"""
p=subprocess.run(['C:/Program Files/nodejs/node.exe','--max-old-space-size=128','-e',script],cwd=B/'mobile',capture_output=True,timeout=20)
assert p.returncode==0,'LOCAL_SDK_RANGE_INSPECTION_FAILED'
versions=json.loads(p.stdout)
report=dict(status='PHONE_REPORTED_GENERIC_EXPO_ERROR_EXACT_CAUSE_UNCONFIRMED',recorded_at_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(),
 owner_report='Something went wrong;no detailed error,Expo Go version or distinct Chrome status result yet.',
 local_services='Metro/status,LAN API,SDK54 manifest and current-address bundle passed;no additional bundle request repeated.',
 metro_error_evidence='EXPO-GO-ERROR-READONLY-r1.json',native_package_versions=versions,
 windows_firewall_read_only=dict(current_wifi_category='Public',default_inbound='BlockInbound',existing_node_tcp_allow_profiles=['Private','Public'],existing_php_tcp_allow_profiles=['Private','Public'],configuration_changed=False,effective_phone_path_proven=False),
 active_remote_metro_connection_observation='No non-laptop established connection at inspection;absence is not proof of a firewall cause.',
 missing_evidence=['Chrome address-bar result for http://10.120.27.32:8081/status','First detailed Expo Go error line or explicit no-details-button report','Installed Expo Go version'],
 root_cause_confirmed=False,dependency_versions_changed=False,firewall_changed=False,services_restarted=False,new_eas_builds=0,production_changed=False)
O.write_text(json.dumps(report,indent=2)+'\n')
state_path=D/'LOCAL-SERVICES.json';state=json.loads(state_path.read_text());state['phone_client_acceptance']='FAIL_REPORTED_GENERIC_EXPO_ERROR_CLASSIFICATION_PENDING';state_path.write_text(json.dumps(state,indent=2)+'\n')
print(json.dumps(dict(status=report['status'],sdk54_native_ranges_checked=len(versions),sdk54_range_mismatches=[v['name']for v in versions if not v['satisfies_sdk54_range']],fatal_server_trace_found=False,firewall_changed=False,production_changed=False,new_eas_builds=0)))
