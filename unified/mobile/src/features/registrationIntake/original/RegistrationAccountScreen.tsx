import { useEffect, useState } from 'react';
import { AppState, Modal, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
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
  useEffect(() => {
    const subscription = AppState.addEventListener('change', value => { if (value !== 'active') { setForm(emptyAccount()); setErrors({}); setShowPassword(false); setShowConfirmPassword(false); setShowSuffixPicker(false); } });
    return () => subscription.remove();
  }, []);
  function update(field: keyof RegistrationAccount, value: string) { setForm(s => ({ ...s, [field]: value })); setErrors(s => ({ ...s, [field]: undefined })); }
  function goStep1Continue() { const next = accountErrors(form); setErrors(next); if (!Object.keys(next).length) { onContinue({ ...form }); setForm(emptyAccount()); } }
  return <RegistrationFrame step={1} onBack={onBack}>
                <View>
                  <View style={styles.cardHeadRow}>
                    <View style={styles.cardHeadIcon}>
                      <Ionicons name="person-outline" size={26} color={accent} />
                    </View>
                    <View style={styles.cardHeadText}>
                      <Text style={styles.cardTitle}>Account Setup</Text>
                      <Text style={styles.cardSubtitle}>Let&apos;s start with your basic account information.</Text>
                    </View>
                  </View>

                  <View style={styles.infoNotice}>
                    <Ionicons name="information-circle" size={18} color={accent} />
                    <Text style={styles.infoNoticeText}>
                      Please provide accurate information. These details will be used for identity
                      verification and barangay record purposes.
                    </Text>
                  </View>

                  <Text style={styles.sectionHeading}>PERSONAL INFORMATION</Text>
                  <Text style={styles.sectionSub}>Name</Text>

                  <View style={styles.fieldBox}>
                    <Ionicons name="person-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>First Name <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="First name (required)" accessibilityHint={errors.firstName || undefined}
                        style={styles.fieldInput}
                        value={form.firstName}
                        onChangeText={(value) => update('firstName', value)}
                        onFocus={() => setFocusedField('firstName')}
                        onBlur={() => setFocusedField(null)}
                        placeholder="Juan"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                  </View>
                  {!!errors.firstName && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.firstName}</Text>}

                  <View style={styles.fieldBox}>
                    <Ionicons name="person-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Middle Name</Text>
                      <TextInput accessibilityLabel="Middle name (optional)" accessibilityHint={errors.middleName || undefined}
                        style={styles.fieldInput}
                        value={form.middleName}
                        onChangeText={(value) => update('middleName', value)}
                        onFocus={() => setFocusedField('middleName')}
                        onBlur={() => setFocusedField(null)}
                        placeholder="Santos"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                  </View>

                  <View style={styles.fieldBox}>
                    <Ionicons name="person-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Last Name <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="Last name (required)" accessibilityHint={errors.lastName || undefined}
                        style={styles.fieldInput}
                        value={form.lastName}
                        onChangeText={(value) => update('lastName', value)}
                        onFocus={() => setFocusedField('lastName')}
                        onBlur={() => setFocusedField(null)}
                        placeholder="Dela Cruz"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                  </View>
                  {!!errors.lastName && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.lastName}</Text>}

                  <Pressable accessibilityState={{ disabled: loading }}
                    accessibilityRole="button"
                    accessibilityLabel="Select suffix"
                    onPress={() => setShowSuffixPicker(true)}
                    disabled={loading}
                    style={({ pressed }) => [styles.fieldBox, pressed && !loading && { opacity: 0.85 }]}>
                    <Ionicons name="bookmark-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Suffix</Text>
                      <Text style={styles.suffixValue}>{form.suffix || 'None'}</Text>
                    </View>
                    <Ionicons name="chevron-down" size={20} color={muted} />
                  </Pressable>

                  <Modal
                    visible={showSuffixPicker}
                    transparent
                    animationType="fade"
                    onRequestClose={() => setShowSuffixPicker(false)}>
                    <Pressable accessible={false} style={styles.modalOverlay} onPress={() => setShowSuffixPicker(false)}>
                      <View style={styles.suffixSheet}>
                        <ScrollView style={{ flexGrow: 0 }} keyboardShouldPersistTaps="handled">
                        {SUFFIX_OPTIONS.map((option) => {
                          const active = form.suffix === option;
                          return (
                            <Pressable accessibilityRole="radio" accessibilityLabel={option || 'No suffix'} accessibilityState={{ checked: active }}
                              key={option}
                              onPress={() => {
                                update('suffix', option);
                                setShowSuffixPicker(false);
                              }}
                              style={({ pressed }) => [
                                styles.suffixOption,
                                active && styles.suffixOptionActive,
                                pressed && { opacity: 0.85 },
                              ]}>
                              <Text style={[styles.suffixOptionText, active && styles.suffixOptionTextActive]}>
                                {option || 'None'}
                              </Text>
                              {active && <Ionicons name="checkmark" size={18} color={accent} />}
                            </Pressable>
                          );
                        })}
                        </ScrollView>
                      </View>
                    </Pressable>
                  </Modal>

                  <Text style={styles.sectionHeading}>PERSONAL AND ADDRESS INFORMATION</Text>
                  {([
                    ['birthdate', 'Birthdate (YYYY-MM-DD)', 'calendar-outline'],
                    ['place_of_birth', 'Place of Birth', 'location-outline'],
                    ['gender', 'Gender', 'person-outline'],
                    ['house_no', 'House Number', 'home-outline'],
                    ['address', 'Address', 'location-outline'],
                    ['purok', 'Purok', 'home-outline'],
                  ] as const).map(([field, label, icon]) => <View key={field}>
                    <View style={styles.fieldBox}>
                      <Ionicons name={icon} size={20} color={muted} style={styles.fieldIcon} />
                      <View style={styles.fieldTextWrap}>
                        <Text style={styles.fieldLabel}>{label}</Text>
                        <TextInput accessibilityLabel={label} accessibilityHint={errors[field] || undefined} style={styles.fieldInput}
                          value={form[field]} onChangeText={value => update(field, value)} editable={!loading}
                          placeholder={field === 'birthdate' ? 'YYYY-MM-DD' : label} placeholderTextColor={muted} />
                      </View>
                    </View>
                    {!!errors[field] && <Text accessibilityRole="alert" style={authStyles.errorText}>{errors[field]}</Text>}
                  </View>)}

                  <Text style={styles.sectionHeading}>CONTACT INFORMATION</Text>

                  <View style={styles.fieldBox}>
                    <Ionicons name="call-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Phone Number <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="Mobile number" accessibilityHint={errors.phone_number || undefined}
                        style={styles.fieldInput}
                        value={form.phone_number}
                        onChangeText={(value) => update('phone_number', value)}
                        onFocus={() => setFocusedField('phone_number')}
                        onBlur={() => setFocusedField(null)}
                        keyboardType="phone-pad"
                        placeholder="09XXXXXXXXX"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                  </View>
                  {!!errors.phone_number && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.phone_number}</Text>}

                  <View style={styles.fieldBox}>
                    <Ionicons name="mail-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Email Address <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="Email address" accessibilityHint={errors.email || undefined}
                        style={styles.fieldInput}
                        value={form.email}
                        onChangeText={(value) => update('email', value)}
                        onFocus={() => setFocusedField('email')}
                        onBlur={() => setFocusedField(null)}
                        autoCapitalize="none"
                        autoCorrect={false}
                        keyboardType="email-address"
                        placeholder="you@example.com"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                  </View>
                  {!!errors.email && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.email}</Text>}

                  <View style={styles.infoNotice}>
                    <Ionicons name="mail-outline" size={18} color={accent} />
                    <Text style={styles.infoNoticeText}>Gmail OTP verification takes place in Review, after you confirm the extracted ID information. No code is sent at this step.</Text>
                  </View>

                  <Text style={styles.sectionHeading}>ACCOUNT SECURITY</Text>

                  <View style={styles.fieldBox}>
                    <Ionicons name="lock-closed-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Password <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="Password" accessibilityHint={errors.password || undefined}
                        style={styles.fieldInput}
                        value={form.password}
                        onChangeText={(value) => update('password', value)}
                        onFocus={() => setFocusedField('password')}
                        onBlur={() => setFocusedField(null)}
                        secureTextEntry={!showPassword}
                        placeholder="At least 8 characters"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                    <Pressable
                      accessibilityRole="button"
                      accessibilityLabel={showPassword ? 'Hide password' : 'Show password'}
                      onPress={() => setShowPassword((prev) => !prev)}
                      hitSlop={10}
                      style={styles.eyeButton}>
                      <Ionicons name={showPassword ? 'eye-off-outline' : 'eye-outline'} size={20} color={muted} />
                    </Pressable>
                  </View>
                  {!!errors.password && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.password}</Text>}

                  <View style={styles.fieldBox}>
                    <Ionicons name="lock-closed-outline" size={20} color={muted} style={styles.fieldIcon} />
                    <View style={styles.fieldTextWrap}>
                      <Text style={styles.fieldLabel}>Confirm Password <Text style={styles.requiredStar}>*</Text></Text>
                      <TextInput accessibilityLabel="Confirm password" accessibilityHint={errors.confirmPassword || undefined}
                        style={styles.fieldInput}
                        value={form.confirmPassword}
                        onChangeText={(value) => update('confirmPassword', value)}
                        onFocus={() => setFocusedField('confirmPassword')}
                        onBlur={() => setFocusedField(null)}
                        secureTextEntry={!showConfirmPassword}
                        placeholder="Re-enter your password"
                        placeholderTextColor={muted}
                        editable={!loading}
                      />
                    </View>
                    <Pressable
                      accessibilityRole="button"
                      accessibilityLabel={showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'}
                      onPress={() => setShowConfirmPassword((prev) => !prev)}
                      hitSlop={10}
                      style={styles.eyeButton}>
                      <Ionicons
                        name={showConfirmPassword ? 'eye-off-outline' : 'eye-outline'}
                        size={20}
                        color={muted}
                      />
                    </Pressable>
                  </View>
                  {!!errors.confirmPassword && <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={authStyles.errorText}>{errors.confirmPassword}</Text>}

                  <View style={styles.guideBox}>
                    <Ionicons name="shield-checkmark" size={30} color={success} />
                    <View style={styles.guideDivider} />
                    <View style={styles.guideTextWrap}>
                      <Text style={styles.guideTitle}>Password must:</Text>
                      <GuideRow
                        met={Array.from(form.password).length >= PASSWORD_MIN_LENGTH}
                        text={`Be at least ${PASSWORD_MIN_LENGTH} characters long`}
                      />
                      <GuideRow
                        met={form.password.length > 0 && form.password === form.confirmPassword}
                        text="Match with your confirm password"
                      />
                    </View>
                  </View>

                  <Pressable accessibilityState={{ disabled: loading }}
                    accessibilityRole="button"
                    accessibilityLabel="Continue to Step 2"
                    onPress={goStep1Continue}
                    disabled={loading}
                    style={({ pressed }) => [
                      styles.continueBtn,
                      loading && { opacity: 0.6 },
                      pressed && !loading && { opacity: 0.9 },
                    ]}>
                    <Text style={styles.continueBtnText}>Continue</Text>
                    <Ionicons name="arrow-forward" size={20} color="#FFFFFF" />
                  </Pressable>
                </View>
  </RegistrationFrame>;
}
function GuideRow({ met, text }: { met: boolean; text: string }) {
  return (
    <View style={progStyles.guideRow}>
      <View style={[progStyles.guideDot, met && progStyles.guideDotMet]}>
        {met && <Ionicons name="checkmark" size={9} color="#FFFFFF" />}
      </View>
      <Text style={[progStyles.guideText, met && progStyles.guideTextMet]}>{text}</Text>
    </View>
  );
}

