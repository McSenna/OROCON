import { useEffect, useState } from 'react';
import { AppState, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { useIsFocused } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import type { GuestStackParamList } from '@/src/navigation/types';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { changedIdentity, consent, DETAIL_FIELDS, editField, initialReview, invalidateReview, mergeAutofill, REASONS, setNotices, validateReview, type Autofill, type Field, type Purpose } from './reviewModel';
import { SYNTHETIC_AUTOFILL, SYNTHETIC_BINDING, SYNTHETIC_NOTICES } from './syntheticReviewFixture';

const LABELS: Record<Field, string> = { first_name: 'First name *', middle_name: 'Middle name (optional)', last_name: 'Last name *', suffix: 'Suffix (optional)',
  email: 'Email *', phone_number: 'Philippine mobile number *', birthdate: 'Birthdate YYYY-MM-DD (optional)', place_of_birth: 'Place of birth (optional)', gender: 'Gender (optional)',
  house_no: 'House number (optional)', address: 'Current address (optional; ID address remains separate)', purok: 'Purok (optional)', id_number: 'Printed PCN / card number (optional; never a PSN)' };
export function RegistrationDetailsReviewScreen({ navigation }: NativeStackScreenProps<GuestStackParamList, 'RegistrationDetailsReview'>) {
  const [state, setState] = useState(initialReview); const [password, setPassword] = useState(''); const [confirmPassword, setConfirmPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({}); const [message, setMessage] = useState('');
  const [active, setActive] = useState(AppState.currentState === 'active'); const focused = useIsFocused();
  function clear() { setState(initialReview()); setPassword(''); setConfirmPassword(''); setErrors({}); setMessage(''); }
  useEffect(() => {
    const listener = AppState.addEventListener('change', value => { setActive(value === 'active'); if (value !== 'active') clear(); });
    return () => listener.remove();
  }, []);
  useEffect(() => { if (!focused) clear(); }, [focused]);
  if (!__DEV__) return <Text>Development review is unavailable.</Text>;
  if (!active || !focused) return <Text>Private review hidden. Reload synthetic data after returning.</Text>;
  const acknowledge = (purpose: Purpose) => setState(s => consent(s, purpose, !(purpose === 'upload_ocr' ? s.uploadAccepted : s.finalAccepted)));
  const box = (label: string, checked: boolean, onPress: () => void, disabled = false) => <Pressable accessibilityRole="checkbox" accessibilityLabel={label}
    accessibilityState={{ checked, disabled }} disabled={disabled} onPress={onPress} style={{ paddingVertical: 12 }}><Text>{checked ? '☑' : '☐'} {label}</Text></Pressable>;
  return <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }} keyboardShouldPersistTaps="handled">
    <Text accessibilityRole="header">Synthetic registration review — Group D</Text>
    <Text>Development only: fictional information. No images, passwords, corrections or acknowledgments are sent. A synthetic OCR sample is separate from your local capture. Registration, OTP and account approval are disabled.</Text>
    <PrimaryButton label="Use synthetic development notices" onPress={() => setState(s => setNotices(s, SYNTHETIC_NOTICES))} />
    {state.notices ? <View><Text>Upload/OCR notice: {state.notices.upload_ocr.version}</Text><Text>{state.notices.upload_ocr.body}</Text></View>
      : <Text>No approved privacy configuration. Permissions are unavailable by default.</Text>}
    {box('Development permission for future evidence upload/OCR', state.uploadAccepted, () => acknowledge('upload_ocr'), !state.notices)}
    <PrimaryButton label="Load synthetic OCR sample (no upload)" disabled={!state.uploadAccepted} onPress={() => {
      try { setState(s => mergeAutofill(s, SYNTHETIC_AUTOFILL, SYNTHETIC_BINDING)); setMessage('Synthetic sample loaded. Check every field.'); }
      catch { setMessage('The OCR sample does not match this review. Clear the review before changing its source.'); }
    }} />
    {state.source ? <Text>OCR is unverified text. Missing, uncertain and conflicting values need resident review. No identity has been verified.</Text> : null}
    {DETAIL_FIELDS.map(field => {
      const original = state.source?.observations[field as keyof Autofill['observations']];
      return <View key={field} style={{ gap: 5 }}>
        <Text>{LABELS[field]}</Text>
        <Text>{state.touched[field] ? 'Resident entry/correction; original OCR retained.' : original?.quality === 'observed' ? 'OCR suggestion — review required.' : original ? `OCR ${original.quality}; enter manually if needed.` : 'Resident entry; not OCR-derived.'}</Text>
        {original?.value ? <Text>Original OCR: {original.value} · {original.source.label}, line {original.source.line}</Text> : null}
        <TextInput accessibilityLabel={LABELS[field]} value={state.details[field]} onChangeText={value => { setState(s => editField(s, field, value)); setErrors({}); }}
          autoCorrect={false} autoCapitalize={field === 'email' ? 'none' : 'sentences'} multiline={field === 'address'}
          keyboardType={field === 'email' ? 'email-address' : field === 'phone_number' ? 'phone-pad' : 'default'}
          style={{ borderWidth: 1, borderColor: '#708090', padding: 10, minHeight: 44 }} />
        {errors[field] ? <Text accessibilityRole="alert">{errors[field]}</Text> : null}
        {changedIdentity(state, field) ? <View><Text>Why was this identity field corrected or entered manually?</Text>{REASONS.map(reason => <Pressable key={reason} accessibilityRole="radio"
          accessibilityLabel={`${field}: ${reason}`} accessibilityState={{ checked: state.reasons[field] === reason }} onPress={() => setState(s => ({ ...invalidateReview(s), reasons: { ...s.reasons, [field]: reason } }))}>
          <Text>{state.reasons[field] === reason ? '●' : '○'} {reason.replace(/_/g, ' ')}</Text></Pressable>)}</View> : null}
        {errors[`corrections.${field}`] ? <Text accessibilityRole="alert">{errors[`corrections.${field}`]}</Text> : null}
      </View>;
    })}
    <Text>Combined name preview: {[state.details.first_name, state.details.middle_name, state.details.last_name, state.details.suffix].filter(v => v.trim()).join(' ')}</Text>
    <Text>Password * — at least 8 Unicode characters, at most 72 UTF-8 bytes. Memory only; never sent in Group D.</Text>
    <TextInput accessibilityLabel="New password" secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="off" value={password}
      onChangeText={value => { setPassword(value); setState(invalidateReview); setErrors({}); }} style={{ borderWidth: 1, padding: 10 }} />
    {errors.password ? <Text accessibilityRole="alert">{errors.password}</Text> : null}
    <TextInput accessibilityLabel="Confirm password" secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="off" value={confirmPassword}
      onChangeText={value => { setConfirmPassword(value); setState(invalidateReview); setErrors({}); }} style={{ borderWidth: 1, padding: 10 }} />
    {errors.confirmPassword ? <Text accessibilityRole="alert">{errors.confirmPassword}</Text> : null}
    {box('I reviewed and confirm the current information', state.informationConfirmed, () => setState(s => ({ ...s, informationConfirmed: !s.informationConfirmed, prepared: false })))}
    {state.notices ? <View><Text>Separate future submission notice: {state.notices.registration_submission.version}</Text><Text>{state.notices.registration_submission.body}</Text></View> : null}
    {box('Separate development acknowledgment for future final submission', state.finalAccepted, () => acknowledge('registration_submission'), !state.notices)}
    <Text>{state.history.length} local fields edited. Confirmed server review history is a separate, disabled integration; no keystroke log is saved.</Text>
    {['_request', 'source', 'consent', 'informationConfirmed', 'duplicate'].map(key => errors[key] ? <Text accessibilityRole="alert" key={key}>{errors[key]}</Text> : null)}
    <PrimaryButton label="Validate local review (no submission)" disabled={state.prepared} onPress={() => {
      const today = new Date(Date.now() + 8 * 3600000).toISOString().slice(0, 10); // Advisory Manila date; PHP remains authoritative.
      const found = validateReview(state, password, confirmPassword, today); setErrors(found);
      if (Object.keys(found).length === 0) { setState(s => ({ ...s, prepared: true })); setMessage('Local review prepared. Nothing was submitted. Server consent timestamps, OTP and registration are not executed by this screen.'); }
    }} />
    {message ? <Text accessibilityRole="alert">{message}</Text> : null}
    <PrimaryButton label="Clear local review" onPress={clear} />
    <PrimaryButton label="Return to capture (clears this review)" onPress={() => { clear(); navigation.goBack(); }} />
  </ScrollView>;
}
