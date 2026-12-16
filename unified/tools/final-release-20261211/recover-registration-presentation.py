"""Recover presentation only; never copy the legacy registration network handlers."""
from pathlib import Path
import hashlib,json

root=Path(__file__).resolve().parents[2]
source=root/'mobile/src/screens/RegisterScreen.tsx'
raw=source.read_text(encoding='utf-8')
out=root/'mobile/src/features/registrationIntake/original'
assert not (out/'RegistrationAccountScreen.tsx').exists(),'RECOVERED_PRESENTATION_ALREADY_EXISTS_PRESERVE_MANUAL_REFINEMENTS'
out.mkdir(exist_ok=True)
styles=raw[raw.index('const progStyles = StyleSheet.create('):]
styles=styles.replace('const progStyles =','export const progStyles =',1).replace('const styles =','export const styles =',1)
header="""// Recovered unchanged from the preserved original RegisterScreen presentation.
import { StyleSheet } from 'react-native';
import { typography } from '@/src/theme/typography';
import { accent, background, danger, muted, success, textPrimary, textSecondary, warning, navy, primary, gold } from '@/src/theme/colors';
import { spacing } from '@/src/theme/spacing';
const NAVY_HERO = navy, NAVY_BUTTON = primary, HERO_BLUE = primary, HERO_GOLD = gold, PAGE_BG = background;
const CURVE_OVERHANG = 64, CURVE_OVERLAP = 28, BLUE_PEEK = 10, GOLD_PEEK = 5;
"""
(out/'registrationStyles.ts').write_text(header+styles,encoding='utf-8')
hero=raw[raw.index('            <View style={styles.heroOuter}>'):raw.index('            <View style={styles.bodyWrap}>')]
hero=hero.replace('goBackToAuth','onBack')
frame="""import React, { type ReactNode } from 'react';
import { Image, ImageBackground, KeyboardAvoidingView, Platform, Pressable, ScrollView, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { StepIndicator } from '@/src/components/StepIndicator';
import { authStyles } from '@/src/theme/authStyles';
import { styles } from './registrationStyles';
const LOGO = require('../../../../assets/oro-site-logo-transparent.png');
const heroImage = require('../../../../assets/welcome-hero-mayon.png');
/** Original branding and cards; no capture, consent or authentication side effects. */
export function RegistrationFrame({ step, onBack, children, scroll = true }: {
  step: number; onBack?: () => void; children: ReactNode; scroll?: boolean;
}) {
  const content = <View style={styles.main}>
"""+hero+"""    <View style={styles.bodyWrap}>
      <View style={styles.stepper}><StepIndicator current={step} total={4} labels={['Account', 'ID', 'Face', 'Review']} /></View>
      <View style={authStyles.formCard}>{children}</View>
    </View>
  </View>;
  return <SafeAreaView style={styles.safeArea} edges={['top', 'bottom', 'left', 'right']}>
    <StatusBar style="light" /><KeyboardAvoidingView style={styles.keyboardView} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      {scroll ? <ScrollView contentContainerStyle={styles.scrollContent} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" bounces={false}>{content}</ScrollView> : content}
    </KeyboardAvoidingView>
  </SafeAreaView>;
}
"""
(out/'RegistrationFrame.tsx').write_text(frame,encoding='utf-8')
account=raw[raw.index('                <View>\n                  <View style={styles.cardHeadRow}>'):raw.index('              {currentStep === 2 && (')]
account=account[:account.rindex('              )}')]
start=account.index('                  {otpVerified ? (')
end=account.index('                  <Text style={styles.sectionHeading}>ACCOUNT SECURITY</Text>',start)
account=account[:start]+"""                  <View style={styles.infoNotice}>
                    <Ionicons name="mail-outline" size={18} color={accent} />
                    <Text style={styles.infoNoticeText}>Gmail OTP verification takes place in Review, after you confirm the extracted ID information. No code is sent at this step.</Text>
                  </View>

"""+account[end:]
account=account.replace("onFocus={() => setFocusedField(","onFocus={() => setFocusedField(")
prefix="""import { useState } from 'react';
import { Modal, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { authStyles } from '@/src/theme/authStyles';
import { accent, muted, success } from '@/src/theme/colors';
import { styles, progStyles } from './registrationStyles';
import { RegistrationFrame } from './RegistrationFrame';
import { accountErrors, emptyAccount, type RegistrationAccount } from './accountDraft';
const SUFFIX_OPTIONS = ['', 'Jr.', 'Sr.', 'II', 'III', 'IV'];
const PASSWORD_MIN_LENGTH = 8;
/** Original Account Setup presentation with local-only validation. OTP belongs in Review. */
export function RegistrationAccountScreen({ onContinue, onBack }: {
  onContinue: (value: RegistrationAccount) => void; onBack?: () => void;
}) {
  const [form, setForm] = useState(emptyAccount);
  const [errors, setErrors] = useState<Partial<Record<keyof RegistrationAccount, string>>>({});
  const [, setFocusedField] = useState<keyof RegistrationAccount | null>(null);
  const [showPassword, setShowPassword] = useState(false), [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [showSuffixPicker, setShowSuffixPicker] = useState(false);
  const loading = false;
  function update(field: keyof RegistrationAccount, value: string) { setForm(s => ({ ...s, [field]: value })); setErrors(s => ({ ...s, [field]: undefined })); }
  function goStep1Continue() { const next = accountErrors(form); setErrors(next); if (!Object.keys(next).length) { onContinue({ ...form }); setForm(emptyAccount()); } }
  return <RegistrationFrame step={1} onBack={onBack}>
"""
guide=raw[raw.index('function GuideRow('):raw.index('function StepNav(')]
(out/'RegistrationAccountScreen.tsx').write_text(prefix+account+'  </RegistrationFrame>;\n}\n'+guide,encoding='utf-8')
receipt={'status':'ORIGINAL_PRESENTATION_RECOVERED_NO_LEGACY_HANDLERS','source':'mobile/src/screens/RegisterScreen.tsx',
         'source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'account_otp_timing':'Review, evidence-bound, user selected',
         'production_changed':False,'cloud_builds':0,'legacy_submission_handlers_copied':False,
         'files':{p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in out.iterdir() if p.is_file()}}
(root/'docs/verification/original-registration-presentation-recovery-20261211.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':receipt['status'],'files_recovered':len(receipt['files']),'legacy_submission_handlers_copied':False}))
