"""One-time source adaptation; existing client operations remain evidence-bound."""
from pathlib import Path
root=Path(__file__).resolve().parents[2]
p=root/'mobile/src/features/module01aIntegration/IntegrationScreen.tsx'
s=p.read_text(encoding='utf-8')
assert 'accountMemory' not in s,'ALREADY_APPLIED_DO_NOT_REPEAT'
s=s.replace("AppState, Button, ScrollView, Text, TextInput, View", "AppState, Button, Pressable, ScrollView, Text, TextInput, View, type ButtonProps")
at=s.index('/** Separate synthetic screen;')
s=s[:at]+'''import { RegistrationFrame } from '../registrationIntake/original/RegistrationFrame';
import { styles } from '../registrationIntake/original/registrationStyles';
import { applyAccount, type RegistrationAccount } from '../registrationIntake/original/accountDraft';
import { Ionicons } from '@expo/vector-icons';
import { accent } from '../../theme/colors';
function RegistrationAction({ title, disabled, onPress, accessibilityLabel }: ButtonProps) {
  return <Pressable accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title} accessibilityState={{ disabled: !!disabled }}
    disabled={disabled} onPress={onPress} style={[styles.continueBtn, disabled && { opacity: 0.5 }]}><Text style={styles.continueBtnText}>{title}</Text></Pressable>;
}
const LABELS: Record<typeof DETAIL_FIELDS[number], string> = { first_name: 'First Name', middle_name: 'Middle Name', last_name: 'Last Name', suffix: 'Suffix', email: 'Email Address', phone_number: 'Phone Number', birthdate: 'Birthdate (YYYY-MM-DD)', place_of_birth: 'Place of Birth', gender: 'Gender', house_no: 'House Number', address: 'Address', purok: 'Purok', id_number: 'ID Number' };

'''+s[at:]
s=s.replace('initialNotices, resumedReview }:','initialNotices, resumedReview, restored = false, accountMemory, onBack }:')
s=s.replace('configuredClient?: IntegrationClient; initialNotices?: Notices;', "restored?: boolean; accountMemory?: { current: RegistrationAccount | null }; onBack?: () => void;\n  configuredClient?: IntegrationClient; initialNotices?: Notices;")
s=s.replace('  const client = useRef', '''  const account = useRef(accountMemory?.current ?? undefined);
  const [step, setStep] = useState(resumedReview ? 4 : 2);
  useEffect(() => { if (accountMemory) accountMemory.current = null; }, [accountMemory]);
  const client = useRef''',1)
s=s.replace("resumedReview ?? ({ ...initialReview(), ...(initialNotices ? { notices: initialNotices } : {}) })", "resumedReview ?? applyAccount({ ...initialReview(), ...(initialNotices ? { notices: initialNotices } : {}) }, account.current)")
s=s.replace("const [password, setPassword] = useState(''); const [confirmation, setConfirmation] = useState('');", "const [password, setPassword] = useState(account.current?.password ?? ''); const [confirmation, setConfirmation] = useState(account.current?.confirmPassword ?? '');")
s=s.replace('epoch.current++; client.current?.reset();', 'epoch.current++; account.current = undefined; if (accountMemory) accountMemory.current = null; client.current?.reset();')
s=s.replace('[enabled, configuredClient]);','[enabled, configuredClient, accountMemory]);')
s=s.replace('  return <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }} keyboardShouldPersistTaps="handled">', '''  const Action = restored ? RegistrationAction : Button;
  const content = <View style={{ gap: 12 }}>
    {restored && <Text accessibilityLiveRegion="polite" style={styles.stepNote}>{message}</Text>}
    {(!restored || step === 2) && <>''')
s=s.replace('<Button','<Action')
s=s.replace('        await c.start(captured.idType, state.uploadAccepted, captured.profileId);','''        const operationEpoch = epoch.current;
        await c.start(captured.idType, state.uploadAccepted, captured.profileId);
        if (operationEpoch !== epoch.current) throw Error('Interrupted capture; reconcile before continuing.');''')
s=s.replace('        captured.clear(); setState(next);', '''        if (operationEpoch !== epoch.current) throw Error('Interrupted extraction; reconcile before continuing.');
        captured.clear(); setState(applyAccount(next, account.current)); account.current = undefined; if (restored) setStep(3);''')
at=s.index('    {DETAIL_FIELDS.map(')
s=s[:at]+'''    </>}
    {restored && step === 3 && <>
      <View style={styles.cardHeadRow}><View style={styles.cardHeadIcon}><Ionicons name="person-outline" size={26} color={accent} /></View>
        <View style={styles.cardHeadText}><Text style={styles.cardTitle}>Manual verification</Text><Text style={styles.cardSubtitle}>Face verification is optional.</Text></View></View>
      <Text style={styles.infoNoticeText}>Basic registration does not require a selfie or facial comparison. Authorized staff will review your ID information and residency. OCR and email verification do not approve your identity.</Text>
      <Text style={styles.stepNote}>Enhanced facial verification remains available through the existing separately authorized workflow.</Text>
      <Action title="Continue with manual verification" disabled={busy || !state.source} onPress={() => setStep(4)} />
    </>}
    {(!restored || step === 4) && <>
    {restored && <View style={styles.cardHeadRow}><View style={styles.cardHeadIcon}><Ionicons name="checkmark-circle-outline" size={26} color={accent} /></View>
      <View style={styles.cardHeadText}><Text style={styles.cardTitle}>Review &amp; Submit</Text><Text style={styles.cardSubtitle}>Confirm your information, then verify Gmail OTP.</Text></View></View>}
'''+s[at:]
lines=s.splitlines()
for i,line in enumerate(lines):
    if '<Text>{field}{state.source?.suggested_values[field]' in line:
        lines[i]='''      <Text style={restored ? styles.fieldLabel : undefined}>{restored ? LABELS[field] : field}</Text>
      {!!state.source?.suggested_values[field] && <Text style={restored ? styles.stepNote : undefined}>Original OCR: {state.source.suggested_values[field]}</Text>}'''
s='\n'.join(lines)+'\n'
s=s.replace('style={{ borderWidth: 1, padding: 8 }}', 'style={restored ? [styles.fieldBox, styles.fieldInput] : { borderWidth: 1, padding: 8 }}')
s=s.replace('onChangeText={setPassword} />','onChangeText={setPassword} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />')
s=s.replace('onChangeText={setConfirmation} />','onChangeText={setConfirmation} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />')
s=s.replace('onChangeText={setOtp} />', 'onChangeText={value => setOtp(value.replace(/\\D/g, \'\').slice(0, 6))} style={restored ? [styles.fieldBox, styles.fieldInput] : undefined} />')
s=s.replace('title={`Submit exactly one PENDING ${genuine ? \'\' : \'synthetic \'}account`}', 'title={restored ? \'Submit for administrator review\' : `Submit exactly one PENDING ${genuine ? \'\' : \'synthetic \'}account`}')
s=s.replace("setPassword(''); setConfirmation(''); setOtp(''); setState(initialReview());", "account.current = undefined; setPassword(''); setConfirmation(''); setOtp(''); setState(initialReview());")
at=s.index('    {!kycReady && <Action')
s=s[:at]+'''    {restored && !kycReady && <Action disabled={busy} title="Back to verification options" onPress={() => setStep(3)} />}
    </>}
'''+s[at:]
s=s.replace('  </ScrollView>;','''  </View>;
  return restored ? <RegistrationFrame step={step} onBack={onBack}>{content}</RegistrationFrame>
    : <ScrollView contentContainerStyle={{ padding: 24, gap: 12 }} keyboardShouldPersistTaps="handled">{content}</ScrollView>;''')
p.write_text(s,encoding='utf-8')
print('ORIGINAL_PRESENTATION_BOUND_TO_EXISTING_REVIEW_CLIENT_NO_NETWORK_OR_BUILD')
