import { navy, primary, textPrimary, gold, primaryDark, surface, background, textSecondary, border } from '@/src/theme/colors';
import { typography } from '@/src/theme/typography';
/**
 * OroConnect Resident Mobile — Login Screen ONLY.
 * Visual reference: mobilelogin.png (compact Mayon hero + white login card).
 *
 * Preserved exactly: POST /login via shared api instance, AuthContext setUser,
 * Alert-based error handling, loading behavior, password visibility toggle,
 * Register and PasswordRecovery navigation through the guest stack.
 */

import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { Ionicons } from '@expo/vector-icons';
import { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    ActivityIndicator,
    Alert,
    Animated,
    Image,
    ImageBackground,
    KeyboardAvoidingView,
    Platform,
    Pressable,
    ScrollView,
    StyleSheet,
    Text,
    TextInput,
    View,
    useWindowDimensions,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { useAuth } from '@/src/context/AuthContext';
import type { RootStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import type { ApiResponse, LoginSuccessData } from '@/src/types/user';
import { showAxiosFailure } from '@/src/utils/axiosAlert';
import { loginAccess } from '@/src/utils/registrationStatus';

type Props = NativeStackScreenProps<RootStackParamList, 'Login'>;

type FormState = {
  email: string;
  password: string;
};

// Reuse the same local bundled assets as the completed Welcome Screen.
const logoImage = require('../../assets/oro-site-logo-transparent.png');
const heroImage = require('../../assets/welcome-hero-mayon.png');

const NAVY = navy;
const NAVY_DEEP = primary;
const NAVY_TEXT = textPrimary;
const BLUE = primary;
const GOLD = gold;
const GOLD_DARK = primaryDark;
const WHITE = surface;
const PAGE = background;
const MUTED = textSecondary;
const FIELD_BORDER = border;
const ICON_MUTED = textSecondary;

export function LoginScreen({ navigation }: Props) {
  const { setUser } = useAuth();
  const [form, setForm] = useState<FormState>({ email: '', password: '' });
  const [loading, setLoading] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const fadeAnim = useRef(new Animated.Value(0)).current;
  const passwordRef = useRef<TextInput>(null);
  const { width } = useWindowDimensions();

  // Hide this screen's native stack header (Login file only; AppNavigator untouched)
  // so the reference's "← Sign In" row can live inside the hero.
  useEffect(() => {
    navigation.setOptions({ headerShown: false });
  }, [navigation]);

  useEffect(() => {
    Animated.timing(fadeAnim, {
      toValue: 1,
      duration: 420,
      useNativeDriver: true,
    }).start();
  }, [fadeAnim]);

  const update = (key: keyof FormState, value: string) => {
    setForm((prev) => ({ ...prev, [key]: value }));
  };

  const goBack = useCallback(() => {
    if (navigation.canGoBack()) {
      navigation.goBack();
    } else {
      navigation.navigate('Welcome');
    }
  }, [navigation]);

  const goToRegister = useCallback(() => {
    navigation.navigate('RegistrationIntake');
  }, [navigation]);

  const handleForgotPassword = useCallback(() => navigation.navigate('PasswordRecovery'), [navigation]);

  const handleLogin = async () => {
    const email = form.email.trim();
    const password = form.password;

    if (!email || !password) {
      Alert.alert('Validation', 'Please enter email and password.');
      return;
    }

    setLoading(true);
    try {
      const res = await api.post<ApiResponse<LoginSuccessData>>('/login', { email, password });
      const data = res.data;

      if (loginAccess(data, res.status) === 'resident' && data.data?.user) {
        // Persist + switch navigator to resident tabs (MainTabs).
        setUser(data.data.user);
      } else {
        Alert.alert('Login failed', data.message || 'Unknown error.');
      }
    } catch (err) {
      if (isAxiosError(err)) {
        const body = err.response?.data as ApiResponse | undefined;
        if (loginAccess(body, err.response?.status ?? 0) === 'status') {
          setForm((prev) => ({ ...prev, password: '' }));
          navigation.navigate('RegistrationStatus');
          return;
        }
        if (body && typeof body.message === 'string' && err.response) {
          Alert.alert('Login failed', body.message);
        } else {
          showAxiosFailure(err, 'Login failed');
        }
      } else {
        showAxiosFailure(err, 'Login failed');
      }
    } finally {
      setLoading(false);
    }
  };

  // Compact auth header: strong branding but secondary to the login task.
  // Noticeably smaller than Welcome (logo ~0.30 width vs 0.54, no slogan/tagline).
  const logoWidth = Math.min(120, Math.max(96, width * 0.3));

  return (
    <SafeAreaView style={styles.safeArea} edges={['top', 'bottom', 'left', 'right']}>
      <StatusBar style="light" />
      <KeyboardAvoidingView
        style={styles.keyboardView}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          style={styles.scroll}
          contentContainerStyle={styles.scrollContent}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          showsVerticalScrollIndicator={false}
          bounces={false}>
          <Animated.View style={[styles.animatedWrap, { opacity: fadeAnim }]}>
            {/* COMPACT MAYON HERO */}
            <View style={styles.heroOuter}>
              <View style={styles.heroMain}>
                <ImageBackground
                  source={heroImage}
                  style={styles.heroImage}
                  imageStyle={styles.heroImageStyle}
                  resizeMode="cover"
                  accessibilityIgnoresInvertColors>
                  <View style={styles.heroShade} pointerEvents="none" />
                  <View style={styles.heroShadeBottom} pointerEvents="none" />

                  <View style={styles.heroContent}>
                    <View style={styles.topRow}>
                      <Pressable
                        accessibilityRole="button"
                        accessibilityLabel="Go back"
                        onPress={goBack}
                        hitSlop={12}
                        style={styles.backButton}>
                        <Ionicons name="chevron-back" size={26} color={WHITE} />
                      </Pressable>
                      <Text style={styles.topTitle}>Sign In</Text>
                      <View style={styles.topSpacer} />
                    </View>

                    <View style={styles.brandBlock}>
                      <Image
                        source={logoImage}
                        style={[styles.logo, { width: logoWidth, aspectRatio: 1373 / 1145 }]}
                        resizeMode="contain"
                        accessibilityRole="image"
                        accessibilityLabel="Barangay 34 Oro Site official logo"
                      />
                      <View style={styles.nameRow}>
                        <Text style={styles.nameOro}>Oro</Text>
                        <Text style={styles.nameConnect}>Connect</Text>
                      </View>
                      <Text style={styles.barangayLine}>BARANGAY 34 ORO SITE</Text>
                    </View>
                  </View>
                </ImageBackground>
              </View>

              {/* Curved navy/blue/gold transition (same technique as Welcome) */}
              <View style={styles.curveBlue} pointerEvents="none" />
              <View style={styles.curveGold} pointerEvents="none" />
            </View>

            {/* LOGIN FORM CARD */}
            <View style={styles.formArea}>
              <View style={styles.card}>
                <Text style={styles.cardTitle}>Welcome back!</Text>
                <Text style={styles.cardSubtitle}>
                  Sign in to access services or check your registration status.
                </Text>

                <View style={styles.fieldBox}>
                  <Ionicons name="mail" size={22} color={ICON_MUTED} style={styles.fieldIcon} />
                  <View style={styles.fieldTextWrap}>
                    <Text style={styles.fieldLabel}>Email address</Text>
                    <TextInput accessibilityLabel="Email address"
                      style={styles.fieldInput}
                      placeholder="you@example.com"
                      placeholderTextColor={ICON_MUTED}
                      autoCapitalize="none"
                      autoCorrect={false}
                      keyboardType="email-address"
                      returnKeyType="next"
                      onSubmitEditing={() => passwordRef.current?.focus()}
                      value={form.email}
                      onChangeText={(t) => update('email', t)}
                      editable={!loading}
                    />
                  </View>
                </View>

                <View style={styles.fieldBox}>
                  <Ionicons name="lock-closed" size={22} color={ICON_MUTED} style={styles.fieldIcon} />
                  <View style={styles.fieldTextWrap}>
                    <Text style={styles.fieldLabel}>Password</Text>
                    <TextInput accessibilityLabel="Password"
                      ref={passwordRef}
                      style={styles.fieldInput}
                      placeholder="Enter your password"
                      placeholderTextColor={ICON_MUTED}
                      secureTextEntry={!showPassword}
                      returnKeyType="done"
                      onSubmitEditing={handleLogin}
                      value={form.password}
                      onChangeText={(t) => update('password', t)}
                      editable={!loading}
                    />
                  </View>
                  <Pressable
                    accessibilityRole="button"
                    accessibilityLabel={showPassword ? 'Hide password' : 'Show password'}
                    onPress={() => setShowPassword((value) => !value)}
                    hitSlop={10}
                    style={styles.eyeButton}>
                    <Ionicons
                      name={showPassword ? 'eye-off-outline' : 'eye-outline'}
                      size={21}
                      color={ICON_MUTED}
                    />
                  </Pressable>
                </View>

                <Pressable
                  accessibilityRole="link"
                  accessibilityLabel="Forgot Password"
                  onPress={handleForgotPassword}
                  hitSlop={8}
                  style={styles.forgotWrap}>
                  <Text style={styles.forgotText}>Forgot Password?</Text>
                </Pressable>

                <Pressable
                  accessibilityRole="button"
                  accessibilityLabel="Sign In"
                  accessibilityState={{ disabled: loading, busy: loading }}
                  onPress={handleLogin}
                  disabled={loading}
                  style={({ pressed }) => [
                    styles.signInButton,
                    loading && styles.signInDisabled,
                    pressed && !loading && styles.pressed,
                  ]}>
                  {loading ? (
                    <ActivityIndicator color={WHITE} />
                  ) : (
                    <>
                      <Text style={styles.signInLabel}>Sign In</Text>
                      <Text style={styles.signInArrow} aria-hidden>
                        →
                      </Text>
                    </>
                  )}
                </Pressable>

                <View style={styles.orRow}>
                  <View style={styles.orLine} />
                  <Text style={styles.orText}>OR</Text>
                  <View style={styles.orLine} />
                </View>

                {loading ? <Text accessibilityLiveRegion="polite" style={styles.cardSubtitle}>Signing in…</Text> : null}
                <View style={styles.createRow}>
                  <Text style={styles.createMuted}>Don&apos;t have an account? </Text>
                  <Pressable style={styles.textLink} accessibilityRole="button" accessibilityState={{ disabled: loading }} onPress={goToRegister} disabled={loading}>
                    <Text style={styles.createAccent}>Create an Account</Text>
                  </Pressable>
                </View>
              </View>

              <View style={styles.footerRow}>
                <View style={styles.footerLine} />
                <Text style={styles.footerText}>PEOPLE • SERVICES • A STRONGER COMMUNITY</Text>
                <View style={styles.footerLine} />
              </View>
            </View>
          </Animated.View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const CURVE_OVERHANG = 64;
// Same concentric-overlap technique as Welcome (local copy, Welcome untouched):
// each accent band is tucked under the layer above so its straight top edge
// stays hidden; only a thin curved sliver peeks out below the shared curve.
const CURVE_OVERLAP = 28;
const BLUE_PEEK = 10;
const GOLD_PEEK = 5;

const styles = StyleSheet.create({
  textLink: { minHeight: 48, minWidth: 48, justifyContent: 'center', paddingVertical: 12 },
  safeArea: {
    flex: 1,
    backgroundColor: PAGE,
  },
  keyboardView: {
    flex: 1,
  },
  scroll: {
    flex: 1,
    backgroundColor: PAGE,
  },
  scrollContent: {
    flexGrow: 1,
    backgroundColor: PAGE,
  },
  animatedWrap: { width: '100%', maxWidth: 640, alignSelf: 'center', flexGrow: 1 },
  heroOuter: {
    backgroundColor: PAGE,
    overflow: 'hidden',
  },
  heroMain: {
    backgroundColor: NAVY,
    marginHorizontal: -CURVE_OVERHANG,
    paddingHorizontal: CURVE_OVERHANG,
    borderBottomLeftRadius: 150,
    borderBottomRightRadius: 150,
    overflow: 'hidden',
    position: 'relative',
    zIndex: 3,
    elevation: 3,
  },
  heroImage: {
    width: '100%',
    justifyContent: 'flex-end',
  },
  heroImageStyle: {
    width: '100%',
    height: '100%',
  },
  heroShade: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(7, 25, 55, 0.38)',
  },
  heroShadeBottom: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    height: '58%',
    backgroundColor: 'rgba(5, 20, 46, 0.7)',
  },
  heroContent: {
    paddingHorizontal: 24,
    paddingTop: 8,
    paddingBottom: 40,
  },
  topRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 2,
  },
  backButton: { alignItems: 'flex-start', justifyContent: 'center', marginLeft: -8, width: 48, height: undefined, minHeight: 48, minWidth: 48 },
  topTitle: { ...typography.heading, color: WHITE },
  topSpacer: {
    flex: 1,
  },
  brandBlock: {
    alignItems: 'center',
    marginTop: 2,
  },
  logo: {
    height: undefined,
  },
  nameRow: { flexDirection: 'row', alignItems: 'baseline', marginTop: 4, flexWrap: 'wrap', justifyContent: 'center' },
  nameOro: { ...typography.title, color: GOLD, letterSpacing: -0.5, textShadowColor: 'rgba(0,0,0,0.4)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  nameConnect: { ...typography.title, color: WHITE, letterSpacing: -0.5, textShadowColor: 'rgba(0,0,0,0.4)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  barangayLine: { ...typography.label, marginTop: 2, color: WHITE, letterSpacing: 3.2, textAlign: 'center' },
  curveBlue: {
    height: CURVE_OVERLAP + BLUE_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: BLUE,
    borderBottomLeftRadius: 150,
    borderBottomRightRadius: 150,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 2,
    elevation: 2,
  },
  curveGold: {
    height: CURVE_OVERLAP + GOLD_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: GOLD,
    borderBottomLeftRadius: 150,
    borderBottomRightRadius: 150,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 1,
    elevation: 1,
  },
  formArea: {
    backgroundColor: PAGE,
    paddingHorizontal: 20,
    paddingTop: 16,
    paddingBottom: 18,
  },
  card: { backgroundColor: WHITE, borderRadius: 20, borderWidth: 1, borderColor: '#E4EAF2', paddingTop: 22, paddingBottom: 20, shadowColor: '#163A63', shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, paddingHorizontal: 16, shadowOpacity: 0.05, elevation: 1 },
  cardTitle: { ...typography.title, color: NAVY_TEXT },
  cardSubtitle: { ...typography.bodySmall, marginTop: 4, color: MUTED },
  fieldBox: { marginTop: 14, flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: FIELD_BORDER, borderRadius: 14, backgroundColor: WHITE, paddingVertical: 10, minHeight: 62, paddingHorizontal: 12, gap: 8 },
  fieldIcon: { marginRight: 0 },
  fieldTextWrap: { flex: 1, minWidth: 0 },
  fieldLabel: { ...typography.label, color: NAVY_TEXT },
  fieldInput: { ...typography.bodySmall, marginTop: 1, paddingVertical: 2, color: NAVY_TEXT, minHeight: 48 },
  eyeButton: { alignItems: 'center', justifyContent: 'center', marginLeft: 6, width: 48, height: undefined, minHeight: 48, minWidth: 48 },
  forgotWrap: { marginTop: 10, alignSelf: 'flex-end', paddingVertical: 4, paddingLeft: 12, minHeight: 48, minWidth: 48, justifyContent: 'center' },
  forgotText: { ...typography.label, color: GOLD_DARK },
  signInButton: { marginTop: 10, borderRadius: 14, backgroundColor: NAVY_DEEP, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 20, shadowColor: NAVY_DEEP, shadowOpacity: 0.22, shadowRadius: 10, shadowOffset: { width: 0, height: 4 }, elevation: 4, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  signInDisabled: {
    opacity: 0.7,
  },
  pressed: {
    opacity: 0.9,
  },
  signInLabel: { ...typography.button, flex: 1, color: WHITE, flexShrink: 1, textAlign: 'center' },
  signInArrow: { ...typography.heading, color: WHITE, marginLeft: 8 },
  orRow: {
    marginTop: 18,
    flexDirection: 'row',
    alignItems: 'center',
  },
  orLine: {
    flex: 1,
    height: 1,
    backgroundColor: '#CBD5E1',
  },
  orText: { ...typography.label, paddingHorizontal: 14, color: MUTED, letterSpacing: 1 },
  createRow: {
    marginTop: 14,
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'center',
    alignItems: 'center',
  },
  createMuted: { ...typography.bodySmall, color: NAVY_TEXT },
  createAccent: { ...typography.label, color: GOLD_DARK },
  footerRow: {
    marginTop: 20,
    flexDirection: 'row',
    alignItems: 'center',
  },
  footerLine: {
    flex: 1,
    height: 1,
    backgroundColor: '#CBD5E1',
  },
  footerText: { ...typography.label, paddingHorizontal: 12, color: ICON_MUTED, letterSpacing: 1.1, textAlign: 'center' },
});
