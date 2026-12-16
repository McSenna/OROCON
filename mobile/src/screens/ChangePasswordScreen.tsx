/**
 * OROCONNECT — authenticated password change (POST /profile/change-password).
 * Policy mirrors registration: new password must be at least 8 characters.
 */
import { Ionicons } from '@expo/vector-icons';
import type { CompositeScreenProps } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { Card } from '@/src/components/Card';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell';
import { useAuth } from '@/src/context/AuthContext';
import type { AuthenticatedStackParamList, ProfileStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { border, danger, primary, success, textPrimary, textSecondary } from '@/src/theme/colors';
import type { ApiResponse } from '@/src/types/user';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';

type Props = CompositeScreenProps<
  NativeStackScreenProps<ProfileStackParamList, 'ChangePassword'>,
  NativeStackScreenProps<AuthenticatedStackParamList>
>;

const MIN_PASSWORD_LENGTH = 8;

export function ChangePasswordScreen({ navigation }: Props) {
  const { signOut } = useAuth();
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [showCurrent, setShowCurrent] = useState(false);
  const [showNew, setShowNew] = useState(false);
  const [showConfirm, setShowConfirm] = useState(false);
  const [loading, setLoading] = useState(false);
  const [updated, setUpdated] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const submittingRef = useRef(false);
  const mounted=useRef(true);
  useEffect(()=>{mounted.current=true;return ()=>{mounted.current=false;};},[]);

  const newValid = newPassword.length >= MIN_PASSWORD_LENGTH;
  const matchValid = confirmPassword.length > 0 && confirmPassword === newPassword;
  const different = newPassword.length > 0 && newPassword !== currentPassword;
  const canSubmit =
    currentPassword.length > 0 && newValid && matchValid && different && !loading;

  const submit = async () => {
    if (submittingRef.current || loading) return;
    if (newPassword !== confirmPassword) {
      setFormError('New passwords do not match.');
      return;
    }
    if (newPassword.length < MIN_PASSWORD_LENGTH) {
      setFormError(`New password must be at least ${MIN_PASSWORD_LENGTH} characters.`);
      return;
    }
    if (newPassword === currentPassword) {
      setFormError('New password must be different from the current password.');
      return;
    }
    submittingRef.current = true;
    const epoch=getSessionEpoch();
    const ownsSession=()=>epoch===getSessionEpoch();
    setLoading(true);
    setFormError(null);
    try {
      const res = await api.post<ApiResponse>('/profile/change-password', {
        current_password: currentPassword,
        new_password: newPassword,
      });
      if (!ownsSession()) return;
      if (res.data?.success) {
        if (mounted.current) {
          setUpdated(true);setCurrentPassword('');setNewPassword('');setConfirmPassword('');
          Alert.alert('Password updated','Sign in again using your new password.');
        }
        // Clear same-session authority/cache even if this screen was closed.
        // Remote logout failure cannot turn a confirmed update into failure.
        void signOut().catch(()=>{});
      } else if (mounted.current) {
        setFormError(res.data?.message || 'Could not update password.');
      }
    } catch (err) {
      if (!ownsSession()) return;
      if (isAxiosError(err)) {
        const status = err.response?.status;
        const body = err.response?.data as ApiResponse<{code?:string;reauthenticate?:boolean;retry_after?:number}> | undefined;
        const message = body && typeof body.message === 'string' ? body.message : null;
        if (!err.response || (body?.data?.code==='PASSWORD_CHANGE_UNCONFIRMED' && body.data.reauthenticate===true)) {
          if (mounted.current) {
            setCurrentPassword('');setNewPassword('');setConfirmPassword('');
            setFormError('Password change could not be confirmed. Sign in again before retrying.');
            Alert.alert('Sign in again','The password change could not be confirmed. Try signing in before another change.');
          }
          void signOut().catch(()=>{});return;
        }
        if (!mounted.current) return;
        if (status === 401 && message === 'Unauthorized session.') {
          // Genuine expired session — use existing global auth behavior.
          void signOut().catch(()=>{});
          return;
        }
        if (message === 'Current password is incorrect.') {
          setFormError('Current password is incorrect.');
        } else if (status===429) {
          const seconds=body?.data?.retry_after;
          const wait=typeof seconds==='number' && Number.isFinite(seconds) && seconds>0?` Try again in ${Math.ceil(seconds/60)} minutes.`:'';
          setFormError((message||'Too many password attempts. Please wait.')+wait);
        } else if (message && err.response) {
          setFormError(message);
        } else {
          setFormError('Unable to update password. Please try again.');
        }
      } else if (mounted.current) {
        setFormError('Unable to update password. Please try again.');
      }
    } finally {
      if (mounted.current && ownsSession()) {submittingRef.current = false;setLoading(false);}
    }
  };

  return (
    <ServiceScreenShell hideTabBar>
      <AppHeader title="Change Password" subtitle="Update your account password." onBack={() => navigation.goBack()} />

      {updated ? (
        <Card style={styles.successCard}>
          <View style={styles.successIcon}>
            <Ionicons name="checkmark" size={36} color={success} />
          </View>
          <Text style={styles.successTitle}>Password Updated</Text>
          <Text style={styles.successText}>Your password has changed. Sign in again using your new password.</Text>
        </Card>
      ) : (
        <>
          <Card style={styles.infoCard}>
            <View style={styles.infoRow}>
              <View style={styles.infoIcon}>
                <Ionicons name="lock-closed" size={22} color="#FFFFFF" />
              </View>
              <Text style={styles.infoText}>
                Use a strong password to keep your account secure. Your new password must be at least 8 characters long.
              </Text>
            </View>
          </Card>

          <PasswordField
            label="Current Password"
            placeholder="Enter current password"
            value={currentPassword}
            onChangeText={(v) => { setCurrentPassword(v); setFormError(null); }}
            visible={showCurrent}
            onToggleVisibility={() => setShowCurrent((s) => !s)}
            editable={!loading}
          />
          <PasswordField
            label="New Password"
            placeholder="Enter new password"
            value={newPassword}
            onChangeText={(v) => { setNewPassword(v); setFormError(null); }}
            visible={showNew}
            onToggleVisibility={() => setShowNew((s) => !s)}
            editable={!loading}
          />
          <View style={styles.rules}>
            <RuleRow met={newValid} text="At least 8 characters" />
            <RuleRow met={different && newPassword.length > 0} text="Different from current password" />
          </View>
          <PasswordField
            label="Confirm New Password"
            placeholder="Confirm new password"
            value={confirmPassword}
            onChangeText={(v) => { setConfirmPassword(v); setFormError(null); }}
            visible={showConfirm}
            onToggleVisibility={() => setShowConfirm((s) => !s)}
            editable={!loading}
          />
          {confirmPassword.length > 0 && !matchValid ? (
            <Text style={styles.inlineError}>New passwords do not match.</Text>
          ) : null}
          {formError ? <Text style={styles.inlineError}>{formError}</Text> : null}

          <PrimaryButton
            label="Update Password"
            onPress={() => void submit()}
            disabled={!canSubmit}
            loading={loading}
            style={styles.submitButton}
          />
        </>
      )}
    </ServiceScreenShell>
  );
}

function PasswordField({
  label,
  placeholder,
  value,
  onChangeText,
  visible,
  onToggleVisibility,
  editable,
}: {
  label: string;
  placeholder: string;
  value: string;
  onChangeText: (value: string) => void;
  visible: boolean;
  onToggleVisibility: () => void;
  editable: boolean;
}) {
  return (
    <>
      <Text style={styles.fieldLabel}>{label}</Text>
      <View style={styles.inputRow}>
        <Ionicons name="lock-closed-outline" size={20} color={textSecondary} />
        <TextInput
          style={styles.input}
          placeholder={placeholder}
          placeholderTextColor={textSecondary}
          value={value}
          onChangeText={onChangeText}
          secureTextEntry={!visible}
          autoCapitalize="none"
          autoCorrect={false}
          editable={editable}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={visible ? `Hide ${label}` : `Show ${label}`}
          onPress={onToggleVisibility}
          hitSlop={12}
          style={styles.eyeHit}>
          <Ionicons name={visible ? 'eye-outline' : 'eye-off-outline'} size={22} color={textSecondary} />
        </Pressable>
      </View>
    </>
  );
}

function RuleRow({ met, text }: { met: boolean; text: string }) {
  return (
    <View style={styles.ruleRow}>
      <Ionicons name={met ? 'checkmark-circle' : 'ellipse-outline'} size={18} color={met ? success : textSecondary} />
      <Text style={[styles.ruleText, met && styles.ruleTextMet]}>{text}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  infoCard: { backgroundColor: '#EAF2FF', marginBottom: 6 },
  infoRow: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  infoIcon: { width: 40, height: 40, borderRadius: 20, backgroundColor: primary, alignItems: 'center', justifyContent: 'center' },
  infoText: { flex: 1, minWidth: 0, color: textPrimary, fontSize: 13, lineHeight: 19, fontWeight: '600' },
  fieldLabel: { color: textPrimary, fontSize: 15, fontWeight: '800', marginBottom: 8, marginTop: 14 },
  inputRow: {
    minHeight: 56,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: border,
    borderRadius: 12,
    paddingHorizontal: 14,
  },
  input: { flex: 1, minWidth: 0, color: textPrimary, fontSize: 16, paddingVertical: 12 },
  eyeHit: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  rules: { gap: 6, marginTop: 10 },
  ruleRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  ruleText: { color: textSecondary, fontSize: 13 },
  ruleTextMet: { color: textPrimary, fontWeight: '600' },
  inlineError: { color: danger, fontSize: 13, fontWeight: '600', marginTop: 10 },
  submitButton: { marginTop: 22 },
  successCard: { alignItems: 'center', marginTop: 18 },
  successIcon: { width: 72, height: 72, borderRadius: 36, backgroundColor: '#DFF3E7', alignItems: 'center', justifyContent: 'center' },
  successTitle: { color: textPrimary, fontSize: 22, fontWeight: '800', marginTop: 16 },
  successText: { color: textSecondary, fontSize: 14, lineHeight: 20, textAlign: 'center', marginTop: 8 },
  successButton: { width: '100%', marginTop: 22 },
});
