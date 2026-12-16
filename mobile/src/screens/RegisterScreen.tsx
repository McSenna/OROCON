import { typography } from '@/src/theme/typography';
/**
 * OROCONNECT — Register: 4-step resident onboarding with identity review.
 *
 * ONE controlled flow (internal currentStep state, NOT four navigation routes).
 * All form + identity state stays alive across steps; nothing resets on Back.
 *
 * Step 1: Account Setup (names, contact, address, passwords)
 * Step 2: Government ID + OCR (existing OcrUpload screen, result via route params)
 * Step 3: Face photo (single front-camera capture stored for administrator review)
 * Step 4: Review & Submit → confirmation modal → EXISTING POST /register handler.
 *
 * Preserved: POST /register multipart flow, validation behavior, loading state,
 * and OCR/camera/face integrations. Structured resident fields are included
 * alongside the legacy name field for the internal masterlist classifier.
 */

import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { Ionicons } from '@expo/vector-icons';
import { isAxiosError } from 'axios';
import { useEffect, useRef, useState } from 'react';
import {
    ActivityIndicator,
    Animated,
    Image,
    ImageBackground,
    KeyboardAvoidingView,
    Modal,
    Platform,
    Pressable,
    ScrollView,
    StyleSheet,
    Text,
    TextInput,
    View,
    useWindowDimensions,
} from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { PrimaryButton } from '@/src/components/PrimaryButton';
import { StepIndicator } from '@/src/components/StepIndicator';
import { ReviewRow } from '@/src/components/forms/ReviewRow';
import { FormNotice } from '@/src/components/forms/FormNotice';
import { useRegistration } from '@/src/context/RegistrationContext';
import type { RootStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { clearPreparedIdentityImages, prepareIdentityUpload } from '@/src/services/identityImages';
import { postIdentityMultipart } from '@/src/services/identityUpload';
import { identityUploadError } from '@/src/utils/identityImage';
import { authStyles } from '@/src/theme/authStyles';
import { accent, background, danger, muted, success, textPrimary, textSecondary, warning, navy, primary, gold } from '@/src/theme/colors';
import { spacing } from '@/src/theme/spacing';
import type { ApiResponse, User } from '@/src/types/user';
import { RegistrationOtpAttempt, type RegistrationOtpIssue } from '@/src/utils/registrationOtpAttempt';
import { registrationNames } from '@/src/utils/registrationNames';
import {
  EMAIL_REGEX,
  PASSWORD_MIN_LENGTH,
  isValidPhilippinePhone,
  registrationErrorMessage,
} from '@/src/utils/registrationValidation';

type Props = NativeStackScreenProps<RootStackParamList, 'Register'>;
type FieldName =
  | 'firstName'
  | 'middleName'
  | 'lastName'
  | 'suffix'
  | 'email'
  | 'phone_number'
  | 'address'
  | 'purok'
  | 'birthdate'
  | 'place_of_birth'
  | 'gender'
  | 'house_no'
  | 'id_number'
  | 'password'
  | 'confirmPassword';

type FormState = {
  firstName: string;
  middleName: string;
  lastName: string;
  suffix: string;
  email: string;
  phone_number: string;
  address: string;
  purok: string;
  birthdate: string;
  place_of_birth: string;
  gender: string;
  house_no: string;
  id_number: string;
  password: string;
  confirmPassword: string;
};

type FormErrors = Partial<Record<FieldName, string>>;

type RegisterData = {
  user?: User;
};

const LOGO = require('../../assets/oro-site-logo-transparent.png');
// Same local Mayon hero as Welcome/Login (bundled asset, no remote URL).
const heroImage = require('../../assets/welcome-hero-mayon.png');

const NAVY_HERO = navy;
const NAVY_BUTTON = primary;
const HERO_BLUE = primary;
const HERO_GOLD = gold;
const PAGE_BG = background;

const SUFFIX_OPTIONS = ['', 'Jr.', 'Sr.', 'II', 'III', 'IV'];

// Same three ID types the OCR endpoint accepts (keys must match OcrUploadScreen).
const ID_TYPE_OPTIONS: {
  key: 'national_id' | 'postal_id' | 'drivers_license';
  label: string;
  icon: keyof typeof Ionicons.glyphMap;
}[] = [
  { key: 'national_id', label: 'National ID', icon: 'card-outline' },
  { key: 'postal_id', label: 'Postal ID', icon: 'mail-outline' },
  { key: 'drivers_license', label: "Driver’s License", icon: 'car-outline' },
];

const STEPS = ['Account Setup', 'Government ID', 'Face Verification', 'Review & Submit'];

const CURVE_OVERHANG = 64;
// Same concentric-overlap technique as Welcome/Login (local copy, those files untouched):
// each accent band is tucked under the layer above so its straight top edge
// stays hidden; only a thin curved sliver peeks out below the shared curve.
const CURVE_OVERLAP = 28;
const BLUE_PEEK = 10;
const GOLD_PEEK = 5;

/** Backend still expects a single `name` — compose it from the split fields. */
function composeFullName(form: Pick<FormState, 'firstName' | 'middleName' | 'lastName' | 'suffix'>): string {
  const parts = [form.firstName.trim(), form.middleName.trim(), form.lastName.trim()].filter((p) => p.length > 0);
  const suffix = form.suffix.trim();
  if (suffix && suffix.toLowerCase() !== 'none') parts.push(suffix);
  return parts.join(' ').replace(/\s+/g, ' ');
}

const BIRTHDATE_MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

/**
 * Display-only birthdate formatting (Step 4). Pure string mapping — no Date
 * object, so no timezone/date-shift risk. Falls back to the raw value when
 * it is not a valid YYYY-MM-DD. Submission value is never altered.
 */
function formatBirthdateForDisplay(raw: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(raw.trim());
  if (!match) return raw.trim();
  const month = Number(match[2]);
  const day = Number(match[3]);
  if (month < 1 || month > 12 || day < 1 || day > 31) return raw.trim();
  return `${BIRTHDATE_MONTHS[month - 1]} ${day}, ${match[1]}`;
}

/** Naive split of an OCR full name into the Step 1 fields (resident reviews it). */
function splitFullName(fullName: string): Pick<FormState, 'firstName' | 'middleName' | 'lastName' | 'suffix'> {
  const tokens = fullName.trim().split(/\s+/).filter(Boolean);
  const empty = { firstName: '', middleName: '', lastName: '', suffix: '' };
  if (tokens.length === 0) return empty;
  const suffixToken = tokens[tokens.length - 1].replace(/\./g, '').toLowerCase();
  let suffix = '';
  let rest = tokens;
  if (['jr', 'sr', 'ii', 'iii', 'iv'].includes(suffixToken) && tokens.length > 1) {
    const match = SUFFIX_OPTIONS.find((o) => o.replace(/\./g, '').toLowerCase() === suffixToken);
    suffix = match ?? tokens[tokens.length - 1];
    rest = tokens.slice(0, -1);
  }
  if (rest.length === 1) return { ...empty, firstName: rest[0], suffix };
  return {
    firstName: rest[0],
    middleName: rest.slice(1, -1).join(' '),
    lastName: rest[rest.length - 1],
    suffix,
  };
}

const EMPTY_FORM: FormState = {
  firstName: '',
  middleName: '',
  lastName: '',
  suffix: '',
  email: '',
  phone_number: '',
  address: '',
  purok: '',
  birthdate: '',
  place_of_birth: '',
  gender: '',
  house_no: '',
  id_number: '',
  password: '',
  confirmPassword: '',
};

export function RegisterScreen({ navigation, route }: Props) {
  const {
    selfieUri,
    ocrData,
    idImageUri,
    idType,
    setIdType,
    setOcrData,
    resetRegistration,
  } = useRegistration();
  const [form, setForm] = useState<FormState>(EMPTY_FORM);
  const [errors, setErrors] = useState<FormErrors>({});
  const [, setFocusedField] = useState<FieldName | null>(null);
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<number | null>(null);
  const registerInFlight = useRef(false);
  const registrationAlive = useRef(true);
  const registrationController = useRef<AbortController | null>(null);
  const [apiError, setApiError] = useState('');
  const [successMessage, setSuccessMessage] = useState('');
  const [ocrHint, setOcrHint] = useState('');
  const [ocrNameSuggestion, setOcrNameSuggestion] = useState('');
  const [currentStep, setCurrentStep] = useState(1);
  const [confirmChecked, setConfirmChecked] = useState(false);
  const [showConfirmModal, setShowConfirmModal] = useState(false);
  const [showSuffixPicker, setShowSuffixPicker] = useState(false);
  // Email ownership proof (server-enforced at POST /register; the app only
  // collects the code — verification state lives in the backend database).
  const [otpCode, setOtpCode] = useState('');
  const [otpSent, setOtpSent] = useState(false);
  const [otpVerified, setOtpVerified] = useState(false);
  const [otpBusy, setOtpBusy] = useState(false);
  const otpInFlight = useRef(false);
  const [otpCooldown, setOtpCooldown] = useState(0);
  const [otpInfo, setOtpInfo] = useState('');
  const otpAttempt = useRef(new RegistrationOtpAttempt());
  const fadeAnim = useRef(new Animated.Value(0)).current;

  const fullName = composeFullName(form);
  const idComplete = Boolean(idImageUri && idType && ocrData);
  const faceComplete = Boolean(selfieUri);
  const identityComplete = idComplete && faceComplete;

  const { width } = useWindowDimensions();
  const insets = useSafeAreaInsets();

  // Hide this screen's native stack header (Register file only; AppNavigator untouched)
  // so the reference's "← Create Account" row can live inside the compact hero.
  useEffect(() => {
    navigation.setOptions({ headerShown: false });
  }, [navigation]);

  useEffect(() => {
    if (otpCooldown <= 0) return;
    const timer = setTimeout(() => setOtpCooldown((left) => Math.max(0, left - 1)), 1000);
    return () => clearTimeout(timer);
  }, [otpCooldown]);

  useEffect(() => {
    const timer = setInterval(() => {
      if (otpVerified && !otpAttempt.current.canSubmit(form.email)) {
        otpAttempt.current.reset();
        setOtpVerified(false);
        setOtpSent(false);
        setOtpCode('');
        setOtpInfo('Email verification expired. Please request a new code.');
      }
    }, 1000);
    return () => clearInterval(timer);
  }, [form.email, otpVerified]);

  useEffect(() => {
    const attempt = otpAttempt.current;
    registrationAlive.current = true;
    return () => {
      registrationAlive.current = false;
      registrationController.current?.abort();
      attempt.reset();
    };
  }, []);

  useEffect(() => {
    Animated.timing(fadeAnim, {
      toValue: 1,
      duration: 400,
      useNativeDriver: true,
    }).start();
  }, [fadeAnim]);

  useEffect(() => {
    const ocr = route.params?.ocrAutofill;
    if (!ocr) return;

    const ocrName = (ocr.full_name ?? '').trim();
    const ocrAddress = (ocr.address ?? '').trim();
    const ocrBirthdate = (ocr.birthdate ?? '').trim();
    const ocrIdNumber = (ocr.id_number ?? '').trim();

    setForm((prev) => {
      const next = { ...prev };
      // Never silently overwrite a manually entered name: fill split fields only
      // when empty, otherwise surface the difference for resident review.
      if (ocrName) {
        const manualName = composeFullName(prev);
        if (!manualName) {
          const split = splitFullName(ocrName);
          next.firstName = split.firstName;
          next.middleName = split.middleName;
          next.lastName = split.lastName;
          next.suffix = split.suffix;
          setOcrNameSuggestion('');
        } else if (manualName.toLowerCase() !== ocrName.toLowerCase()) {
          setOcrNameSuggestion(ocrName);
        } else {
          setOcrNameSuggestion('');
        }
      }
      if (ocrAddress && !prev.address.trim()) next.address = ocrAddress;
      if (ocrBirthdate && !prev.birthdate.trim()) next.birthdate = ocrBirthdate;
      if (ocrIdNumber && !prev.id_number.trim()) next.id_number = ocrIdNumber;
      return next;
    });

    const type = ocr.id_type === 'drivers_license' ? "Driver’s License" : ocr.id_type === 'postal_id' ? 'Postal ID' : 'National ID';
    setOcrHint(`Scanned ${type}. Please review and edit details before submitting.`);
    setOcrData(ocr);
    // Returning from the scan lands back on the dedicated ID step.
    setCurrentStep(2);
    navigation.setParams({ ocrAutofill: undefined });
  }, [navigation, route.params?.ocrAutofill, setOcrData]);

  const update = (key: FieldName, value: string) => {
    setForm((prev) => ({ ...prev, [key]: value }));
    setApiError('');
    setSuccessMessage('');
    if (key === 'email') {
      // A different address needs its own ownership proof.
      otpAttempt.current.reset();
      setOtpCooldown(0);
      setOtpSent(false);
      setOtpVerified(false);
      setOtpCode('');
      setOtpInfo('');
    }
    if (key === 'address' || key === 'birthdate' || key === 'id_number') {
      setOcrHint('');
    }
    if (errors[key]) {
      setErrors((prev) => ({ ...prev, [key]: undefined }));
    }
  };

  const applyOcrName = () => {
    if (!ocrNameSuggestion) return;
    const split = splitFullName(ocrNameSuggestion);
    setForm((prev) => ({
      ...prev,
      firstName: split.firstName,
      middleName: split.middleName,
      lastName: split.lastName,
      suffix: split.suffix,
    }));
    setOcrNameSuggestion('');
    setErrors((prev) => ({ ...prev, firstName: undefined, lastName: undefined }));
  };

  /** Dismiss an OCR name difference, keeping the Step 1 account name as-is. */
  const keepAccountName = () => {
    setOcrNameSuggestion('');
  };

  /** Step 1 fields only. Address/Purok/Birthdate/ID Number live in Step 2 (OCR)
   *  and are optional for the backend (/register accepts them empty), so they
   *  no longer gate Continue. Their state, OCR mapping, and payload are preserved. */
  const validateStep1 = (): boolean => {
    const nextErrors: FormErrors = {};
    const first = form.firstName.trim();
    const last = form.lastName.trim();
    const trimmedEmail = form.email.trim();
    const trimmedPhone = form.phone_number.trim();

    if (!first) {
      nextErrors.firstName = 'First name is required.';
    } else if (first.length < 2) {
      nextErrors.firstName = 'Please enter your first name.';
    }
    if (!last) {
      nextErrors.lastName = 'Last name is required.';
    } else if (last.length < 2) {
      nextErrors.lastName = 'Please enter your last name.';
    }
    if (!trimmedEmail) {
      nextErrors.email = 'Email address is required.';
    } else if (!EMAIL_REGEX.test(trimmedEmail)) {
      nextErrors.email = 'Enter a valid email address.';
    }
    if (!trimmedPhone) {
      nextErrors.phone_number = 'Phone number is required.';
    } else if (!isValidPhilippinePhone(trimmedPhone)) {
      nextErrors.phone_number = 'Enter a valid Philippine mobile number (e.g. 09XXXXXXXXX).';
    }
    if (!form.password) {
      nextErrors.password = 'Password is required.';
    } else if (form.password.length < PASSWORD_MIN_LENGTH) {
      nextErrors.password = `Password must be at least ${PASSWORD_MIN_LENGTH} characters.`;
    }
    if (!form.confirmPassword) {
      nextErrors.confirmPassword = 'Please confirm your password.';
    } else if (form.password !== form.confirmPassword) {
      nextErrors.confirmPassword = 'Passwords do not match.';
    }

    setErrors(nextErrors);
    return Object.keys(nextErrors).length === 0;
  };

  /** Ownership proof is mandatory server-side; the gate here only guides the flow. */
  const requireEmailVerified = (): boolean => {
    if (otpVerified && otpAttempt.current.canSubmit(form.email)) return true;
    setOtpVerified(false);
    setApiError('Please verify your email address again before continuing.');
    return false;
  };

  const sendEmailCode = async () => {
    if (loading || otpBusy || otpInFlight.current) return;
    const trimmedEmail = form.email.trim();
    if (!trimmedEmail || !EMAIL_REGEX.test(trimmedEmail)) {
      setApiError('Enter a valid email address first.');
      return;
    }
    if (otpCooldown > 0) return;
    otpInFlight.current = true;
    const binding = otpAttempt.current.binding;
    const startedAt = Date.now();
    const generation = otpAttempt.current.begin(trimmedEmail);
    setOtpVerified(false);
    setOtpSent(Boolean(otpAttempt.current.binding));
    setOtpCode('');
    setOtpInfo('');
    setOtpBusy(true);
    setApiError('');
    try {
      const response = await api.post<ApiResponse<RegistrationOtpIssue>>(
        '/register/email-otp/request',
        { email: trimmedEmail, ...binding }
      );
      if (generation !== otpAttempt.current.generation) return;
      const body = response.data;
      if (body?.success === true && otpAttempt.current.accept(generation, body.data, startedAt)) {
        setOtpSent(true);
        setOtpInfo('A 6-digit code was sent. It expires in 10 minutes.');
        if (typeof body.data.retry_after === 'number' && body.data.retry_after > 0) {
          setOtpCooldown(body.data.retry_after);
        }
      } else {
        setApiError(
          (body && typeof body === 'object' && 'message' in body && typeof body.message === 'string' && body.message) ||
            'Could not send the verification code.'
        );
      }
    } catch (err) {
      if (generation !== otpAttempt.current.generation) return;
      if (isAxiosError(err) && typeof err.response?.data?.data?.retry_after === 'number') {
        setOtpCooldown(err.response.data.data.retry_after);
      }
      if (isAxiosError(err) && [422, 503].includes(err.response?.status ?? 0)) {
        otpAttempt.current.reset();
        setOtpSent(false);
      }
      setApiError(registrationErrorMessage(err));
    } finally {
      otpInFlight.current = false;
      if (registrationAlive.current) setOtpBusy(false);
    }
  };

  const confirmEmailCode = async () => {
    if (loading || otpBusy || otpInFlight.current) return;
    const trimmedEmail = form.email.trim();
    const code = otpCode.trim();
    const binding = otpAttempt.current.binding;
    const generation = otpAttempt.current.generation;
    if (!binding) {
      setApiError('Please request a new verification code.');
      return;
    }
    if (code.length !== 6) {
      setApiError('Enter the 6-digit verification code.');
      return;
    }
    otpInFlight.current = true;
    setOtpBusy(true);
    setApiError('');
    try {
      const response = await api.post<{ success: boolean; message?: string }>(
        '/register/email-otp/verify',
        { email: trimmedEmail, otp: code, ...binding }
      );
      if (generation !== otpAttempt.current.generation) return;
      const body = response.data;
      if (body && typeof body === 'object' && 'success' in body && body.success === true) {
        otpAttempt.current.verify(generation);
        setOtpVerified(true);
        setOtpInfo('Email address verified.');
      } else {
        setApiError(
          (body && typeof body === 'object' && 'message' in body && typeof body.message === 'string' && body.message) ||
            'Email verification failed.'
        );
      }
    } catch (err) {
      if (generation !== otpAttempt.current.generation) return;
      if (isAxiosError(err) && [410, 422, 429].includes(err.response?.status ?? 0)) {
        if (!err.response?.data?.data?.attempts_remaining) {
          otpAttempt.current.reset();
          setOtpSent(false);
          setOtpCode('');
        }
      }
      setOtpVerified(false);
      setApiError(registrationErrorMessage(err));
    } finally {
      otpInFlight.current = false;
      if (registrationAlive.current) setOtpBusy(false);
    }
  };

  const goStep1Continue = () => {
    if (loading) return;
    setApiError('');
    if (!validateStep1()) return;
    if (!requireEmailVerified()) return;
    setCurrentStep(2);
  };

  const goStep2Continue = () => {
    if (loading) return;
    if (!idComplete) {
      setApiError('Please scan your government ID to continue.');
      return;
    }
    setApiError('');
    setCurrentStep(3);
  };

  const goStep3Continue = () => {
    if (loading) return;
    if (!faceComplete) {
      setApiError('Please complete the face verification step to continue.');
      return;
    }
    setApiError('');
    setCurrentStep(4);
  };

  const goBackStep = () => {
    if (loading) return;
    setApiError('');
    setCurrentStep((prev) => Math.max(1, prev - 1));
  };

  const goBackToAuth = () => {
    if (loading) return;
    if (navigation.canGoBack()) {
      navigation.goBack();
    } else {
      navigation.navigate('Welcome');
    }
  };

  const openSubmitConfirm = () => {
    if (loading) return;
    setApiError('');
    setSuccessMessage('');
    if (!validateStep1()) {
      setCurrentStep(1);
      return;
    }
    if (!requireEmailVerified()) {
      setCurrentStep(1);
      return;
    }
    if (!identityComplete) {
      setApiError('Complete the government ID and face-photo steps to continue.');
      return;
    }
    if (!confirmChecked) {
      setApiError('Please confirm that your information is correct.');
      return;
    }
    setShowConfirmModal(true);
  };

  /** EXISTING submission handler — same endpoint, payload keys, and handling. */
  const handleRegister = async () => {
    if (registerInFlight.current || loading) return;
    setShowConfirmModal(false);
    setApiError('');
    setSuccessMessage('');

    if (!validateStep1()) {
      setCurrentStep(1);
      return;
    }

    if (!requireEmailVerified()) {
      setCurrentStep(1);
      return;
    }

    if (!selfieUri || !idImageUri || !idType || !ocrData) {
      setApiError('Complete the government ID and face-photo steps to continue.');
      return;
    }

    registerInFlight.current = true;
    const controller = new AbortController();
    registrationController.current = controller;
    setLoading(true);
    setUploadProgress(null);
    try {
      const selfie = await prepareIdentityUpload(selfieUri);
      const governmentId = await prepareIdentityUpload(idImageUri);
      if (!registrationAlive.current || controller.signal.aborted) return;
      // Preparation can take time; do not submit an expired ownership proof.
      if (!requireEmailVerified()) { setCurrentStep(1); return; }
      const names = registrationNames(form);
      const binding = otpAttempt.current.binding!;
      const fields: Record<string, string> = {
        name: composeFullName(form), ...names,
        email: form.email.trim(), ...binding,
        phone_number: form.phone_number.trim(), id_number: form.id_number.trim(),
        birthdate: form.birthdate.trim(), place_of_birth: form.place_of_birth.trim(),
        gender: form.gender.trim(), house_no: form.house_no.trim(), address: form.address.trim(),
        purok: form.purok.trim(), password: form.password, id_type: idType,
        ocr_data: JSON.stringify(ocrData),
      };
      const response = await postIdentityMultipart<ApiResponse<RegisterData>>('/register', fields,
        { selfie, government_id: governmentId }, percent => {
          if (registrationAlive.current) setUploadProgress(percent);
        }, controller.signal);
      if (!registrationAlive.current || controller.signal.aborted) return;
      const body = response.data;

      if (
        body === null ||
        typeof body !== 'object' ||
        !('success' in body) ||
        typeof body.success !== 'boolean'
      ) {
        console.warn('[Register] Malformed API response');
        setApiError('Invalid server response. Please try again.');
        return;
      }

      if (!body.success) {
        setApiError(body.message || 'Registration failed. Please try again.');
        return;
      }

      resetRegistration();
      clearPreparedIdentityImages();
      otpAttempt.current.reset();
      setOtpVerified(false);
      setOtpSent(false);
      setOtpCode('');
      setOtpInfo('');
      setOtpCooldown(0);
      setShowPassword(false);
      setShowConfirmPassword(false);
      setSuccessMessage(body.data?.user?.verification_status === 'verified'
        ? 'Your account was approved through an exact masterlist name match. This does not verify your identity; documents and appointments still require additional identity verification.'
        : 'Registration submitted. Sign in to check your review status. Resident services unlock after administrator approval.');
      setForm(EMPTY_FORM);
      setOcrNameSuggestion('');
      setConfirmChecked(false);
      setCurrentStep(1);

      setTimeout(() => {
        navigation.navigate('Login');
      }, 1600);
    } catch (err) {
      if (!registrationAlive.current || controller.signal.aborted) return;
      if (isAxiosError(err) && err.response?.data?.data?.verification_required) {
        otpAttempt.current.reset();
        setOtpVerified(false);
        setOtpSent(false);
        setOtpCode('');
        setCurrentStep(1);
      }
      setApiError(identityUploadError(err, true));
    } finally {
      registerInFlight.current = false;
      if (registrationAlive.current) setLoading(false);
    }
  };

  const idTypeLabel =
    idType === 'drivers_license' ? "Driver’s License" : idType === 'postal_id' ? 'Postal ID' : idType === 'national_id' ? 'National ID' : '';

  return (
    <SafeAreaView style={styles.safeArea} edges={['top', 'bottom', 'left', 'right']}>
      <StatusBar style="light" />
      <KeyboardAvoidingView
        style={styles.keyboardView}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView
          contentContainerStyle={styles.scrollContent}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          showsVerticalScrollIndicator={false}
          bounces={false}>
          <Animated.View style={[styles.main, { opacity: fadeAnim }]}>
            {/* COMPACT MAYON HERO — branding context only, form stays the focus */}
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
                        onPress={goBackToAuth}
                        hitSlop={12}
                        style={styles.backButton}>
                        <Ionicons name="chevron-back" size={26} color="#FFFFFF" />
                      </Pressable>
                      <Text style={styles.topTitle}>Create Account</Text>
                    </View>
                    <View style={styles.brandRow}>
                      <Image
                        source={LOGO}
                        style={styles.heroLogo}
                        resizeMode="contain"
                        accessibilityRole="image"
                        accessibilityLabel="Barangay 34 Oro Site official logo"
                      />
                      <View style={styles.brandTextWrap}>
                        <View style={styles.nameRow}>
                          <Text style={styles.nameOro}>Oro</Text>
                          <Text style={styles.nameConnect}>Connect</Text>
                        </View>
                        <Text style={styles.barangayLine}>BARANGAY 34 ORO SITE</Text>
                      </View>
                    </View>
                  </View>
                </ImageBackground>
              </View>
              <View style={styles.curveBlue} pointerEvents="none" />
              <View style={styles.curveGold} pointerEvents="none" />
            </View>

            <View style={styles.bodyWrap}>
              <View style={styles.stepper}>
                <StepProgress current={currentStep} compact={width < 380} />
              </View>

              <View style={authStyles.formCard}>
              <View style={styles.bannerStack}>
                {!!apiError && (
                  <View style={styles.errorBanner}>
                    <Ionicons name="alert-circle-outline" size={16} color={danger} />
                    <Text accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.errorBannerText}>{apiError}</Text>
                  </View>
                )}
                {!!successMessage && (
                  <View style={styles.successBanner}>
                    <Ionicons name="checkmark-circle-outline" size={16} color={success} />
                    <Text accessibilityLiveRegion="polite" style={styles.successBannerText}>{successMessage}</Text>
                  </View>
                )}
                {/* Step 2 OCR hint only — never on Step 3 (stepper already shows ID complete). */}
                {!!ocrHint && currentStep <= 2 && !(currentStep === 2 && idComplete) && (
                  <View style={styles.ocrBanner}>
                    <Ionicons name="scan-outline" size={16} color={accent} />
                    <Text style={styles.ocrBannerText}>{ocrHint}</Text>
                  </View>
                )}
              </View>

              {currentStep === 1 && (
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

                  {otpVerified ? (
                    <View style={styles.step2SuccessCard}>
                      <Ionicons name="checkmark-circle" size={24} color={success} />
                      <View style={styles.statusTextWrap}>
                        <Text style={styles.statusTitle}>Email verified</Text>
                        <Text style={styles.statusSub}>{form.email.trim()}</Text>
                      </View>
                    </View>
                  ) : (
                    <View>
                      <Pressable accessibilityState={{ disabled: loading || otpBusy || otpCooldown > 0 }}
                        accessibilityRole="button"
                        accessibilityLabel="Send email verification code"
                        onPress={sendEmailCode}
                        disabled={loading || otpBusy || otpCooldown > 0}
                        style={({ pressed }) => [
                          styles.step2RetakeBtn,
                          (loading || otpBusy || otpCooldown > 0) && { opacity: 0.6 },
                          pressed && !(loading || otpBusy || otpCooldown > 0) && { opacity: 0.9 },
                        ]}>
                        <Ionicons name="mail-outline" size={17} color={accent} />
                        <Text style={styles.step2RetakeText}>
                          {otpBusy ? 'Sending…' : otpCooldown > 0 ? `Resend code (${otpCooldown}s)` : otpSent ? 'Resend code' : 'Send verification code'}
                        </Text>
                      </Pressable>
                      {otpSent && (
                        <View>
                          <View style={styles.fieldBox}>
                            <Ionicons name="key-outline" size={20} color={muted} style={styles.fieldIcon} />
                            <View style={styles.fieldTextWrap}>
                              <Text style={styles.fieldLabel}>Verification Code</Text>
                              <TextInput accessibilityLabel="Email verification code"
                                style={styles.fieldInput}
                                value={otpCode}
                                onChangeText={(value) => {
                                  setOtpCode(value.replace(/\D/g, '').slice(0, 6));
                                  setApiError('');
                                }}
                                keyboardType="number-pad"
                                placeholder="6-digit code"
                                placeholderTextColor={muted}
                                editable={!loading && !otpBusy}
                              />
                            </View>
                          </View>
                          <Pressable accessibilityState={{ disabled: loading || otpBusy }}
                            accessibilityRole="button"
                            accessibilityLabel="Verify email code"
                            onPress={confirmEmailCode}
                            disabled={loading || otpBusy}
                            style={({ pressed }) => [
                              styles.step2UseBtn,
                              (loading || otpBusy) && { opacity: 0.6 },
                              pressed && !(loading || otpBusy) && { opacity: 0.9 },
                            ]}>
                            <Text style={styles.step2UseText}>{otpBusy ? 'Verifying…' : 'Verify Email'}</Text>
                          </Pressable>
                        </View>
                      )}
                      {!!otpInfo && <Text style={styles.step2ReviewSub}>{otpInfo}</Text>}
                    </View>
                  )}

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
                        met={form.password.length >= PASSWORD_MIN_LENGTH}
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
              )}

              {currentStep === 2 && (
                <View>
                  <FormNotice message="Your ID details and face photo support barangay staff review. Capturing them does not automatically approve your account." />
                  <View style={styles.cardHeadRow}>
                    <View style={styles.cardHeadIcon}>
                      <Ionicons name="id-card-outline" size={26} color={accent} />
                    </View>
                    <View style={styles.cardHeadText}>
                      <Text style={styles.cardTitle}>Government ID Verification</Text>
                      <Text style={styles.cardSubtitle}>Scan a valid government-issued ID to verify your identity.</Text>
                    </View>
                  </View>

                  {idComplete ? (
                    <View>
                      <View style={styles.step2SuccessCard}>
                        <Ionicons name="checkmark-circle" size={24} color={success} />
                        <View style={styles.statusTextWrap}>
                          <Text style={styles.statusTitle}>Government ID captured</Text>
                          <Text style={styles.statusSub}>{idTypeLabel}</Text>
                        </View>
                      </View>

                      {idImageUri ? (
                        <View style={styles.step2PreviewWrap}>
                          <Image accessibilityLabel="Selected government ID photo" source={{ uri: idImageUri }} style={styles.step2Preview} resizeMode="contain" />
                        </View>
                      ) : null}

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Retake ID"
                        onPress={() => navigation.navigate('OcrUpload')}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.step2RetakeBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.9 },
                        ]}>
                        <Ionicons name="refresh-outline" size={17} color={accent} />
                        <Text style={styles.step2RetakeText}>Retake ID</Text>
                      </Pressable>

                      {!!ocrNameSuggestion && (
                        <View style={styles.step2WarnCard}>
                          <View style={styles.step2WarnHead}>
                            <Ionicons name="warning-outline" size={20} color={warning} />
                            <Text style={styles.step2WarnTitle}>Name needs review</Text>
                          </View>
                          <Text style={styles.step2WarnLabel}>Account name</Text>
                          <Text style={styles.step2WarnValue}>{fullName || '—'}</Text>
                          <Text style={styles.step2WarnLabel}>Scanned result</Text>
                          <Text style={styles.step2WarnValue}>{ocrNameSuggestion}</Text>
                          <Text style={styles.step2WarnNote}>
                            The scanned result differs from the name entered in Step 1.
                            OCR can make mistakes, so please review both.
                          </Text>
                          <View style={styles.step2ChoiceRow}>
                            <Pressable accessibilityState={{ disabled: loading }}
                              accessibilityRole="button"
                              accessibilityLabel="Keep account name"
                              onPress={keepAccountName}
                              disabled={loading}
                              style={({ pressed }) => [
                                styles.step2KeepBtn,
                                loading && { opacity: 0.6 },
                                pressed && !loading && { opacity: 0.85 },
                              ]}>
                              <Text style={styles.step2KeepText}>Keep Account Name</Text>
                            </Pressable>
                            <Pressable accessibilityState={{ disabled: loading }}
                              accessibilityRole="button"
                              accessibilityLabel="Use ID name"
                              onPress={applyOcrName}
                              disabled={loading}
                              style={({ pressed }) => [
                                styles.step2UseBtn,
                                loading && { opacity: 0.6 },
                                pressed && !loading && { opacity: 0.9 },
                              ]}>
                              <Text style={styles.step2UseText}>Use ID Name</Text>
                            </Pressable>
                          </View>
                        </View>
                      )}

                      <Text style={styles.sectionHeading}>INFORMATION DETECTED</Text>
                      <Text style={styles.step2ReviewSub}>
                        We filled these fields using your ID. Please review and correct
                        anything that was read incorrectly.
                      </Text>

                      <Text style={styles.sectionHeading}>PERSONAL DETAILS FROM ID</Text>

                      <View style={styles.fieldBox}>
                        <Ionicons name="calendar-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>Birthdate</Text>
                          <TextInput accessibilityLabel="Birthdate" accessibilityHint={errors.birthdate || undefined}
                            style={styles.fieldInput}
                            value={form.birthdate}
                            onChangeText={(value) => update('birthdate', value)}
                            onFocus={() => setFocusedField('birthdate')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="YYYY-MM-DD"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <View style={styles.fieldBox}>
                        <Ionicons name="location-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>Address</Text>
                          <TextInput accessibilityLabel="Address" accessibilityHint={errors.address || undefined}
                            style={styles.fieldInput}
                            value={form.address}
                            onChangeText={(value) => update('address', value)}
                            onFocus={() => setFocusedField('address')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="Street, Barangay, City"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <Text style={styles.sectionHeading}>ADDITIONAL INFORMATION</Text>
                      <Text style={styles.step2ReviewSub}>
                        Some details may not be detected. Please complete the remaining information.
                      </Text>

                      <View style={styles.fieldBox}>
                        <Ionicons name="business-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>Purok</Text>
                          <TextInput accessibilityLabel="Purok" accessibilityHint={errors.purok || undefined}
                            style={styles.fieldInput}
                            value={form.purok}
                            onChangeText={(value) => update('purok', value)}
                            onFocus={() => setFocusedField('purok')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="Purok 1"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <Text style={styles.sectionHeading}>OPTIONAL DEMOGRAPHICS</Text>
                      <Text style={styles.step2ReviewSub}>
                        These help complete your barangay record. You may leave them blank.
                      </Text>

                      <View style={styles.fieldBox}>
                        <Ionicons name="map-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>Place of Birth (Optional)</Text>
                          <TextInput accessibilityLabel="Place of birth" accessibilityHint={errors.place_of_birth || undefined}
                            style={styles.fieldInput}
                            value={form.place_of_birth}
                            onChangeText={(value) => update('place_of_birth', value)}
                            onFocus={() => setFocusedField('place_of_birth')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="City or municipality"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <View style={styles.fieldBox}>
                        <Ionicons name="people-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>Gender (Optional)</Text>
                          <TextInput accessibilityLabel="Gender" accessibilityHint={errors.gender || undefined}
                            style={styles.fieldInput}
                            value={form.gender}
                            onChangeText={(value) => update('gender', value)}
                            onFocus={() => setFocusedField('gender')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="e.g. Female"
                            placeholderTextColor={muted}
                            maxLength={20}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <View style={styles.fieldBox}>
                        <Ionicons name="home-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>House Number (Optional)</Text>
                          <TextInput accessibilityLabel="House number (optional)" accessibilityHint={errors.house_no || undefined}
                            style={styles.fieldInput}
                            value={form.house_no}
                            onChangeText={(value) => update('house_no', value)}
                            onFocus={() => setFocusedField('house_no')}
                            onBlur={() => setFocusedField(null)}
                            placeholder="e.g. 18-B"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <View style={styles.fieldBox}>
                        <Ionicons name="barcode-outline" size={20} color={muted} style={styles.fieldIcon} />
                        <View style={styles.fieldTextWrap}>
                          <Text style={styles.fieldLabel}>ID Number</Text>
                          <TextInput accessibilityLabel="ID number" accessibilityHint={errors.id_number || undefined}
                            style={styles.fieldInput}
                            value={form.id_number}
                            onChangeText={(value) => update('id_number', value)}
                            onFocus={() => setFocusedField('id_number')}
                            onBlur={() => setFocusedField(null)}
                            keyboardType="default"
                            placeholder="As printed on your ID"
                            placeholderTextColor={muted}
                            editable={!loading}
                          />
                        </View>
                      </View>

                      <View style={styles.step2Caution}>
                        <Ionicons name="alert-circle-outline" size={18} color={warning} />
                        <Text style={styles.step2CautionText}>
                          Please review your information carefully. Incorrect details may affect
                          account verification.
                        </Text>
                      </View>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Continue to Face Verification"
                        onPress={goStep2Continue}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.continueBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.9 },
                        ]}>
                        <Text style={styles.continueBtnText}>Continue to Face Verification</Text>
                        <Ionicons name="arrow-forward" size={20} color="#FFFFFF" />
                      </Pressable>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Back to Account"
                        onPress={goBackStep}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.step2BackBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.85 },
                        ]}>
                        <Ionicons name="arrow-back" size={17} color={accent} />
                        <Text style={styles.step2BackText}>Back to Account</Text>
                      </Pressable>
                    </View>
                  ) : (
                    <View>
                      <Text style={styles.sectionHeading}>SELECT ID TYPE</Text>

                      <View style={styles.step2TypeRow}>
                        {ID_TYPE_OPTIONS.map((opt) => {
                          const active = (idType ?? 'national_id') === opt.key;
                          return (
                            <Pressable
                              key={opt.key}
                              accessibilityRole="radio"
                              accessibilityState={{ checked: active }}
                              accessibilityLabel={opt.label}
                              onPress={() => setIdType(opt.key)}
                              disabled={loading}
                              style={({ pressed }) => [
                                styles.step2TypeCard,
                                active && styles.step2TypeCardActive,
                                pressed && !loading && { opacity: 0.9 },
                              ]}>
                              <Ionicons name={opt.icon} size={22} color={active ? accent : muted} />
                              <Text style={[styles.step2TypeLabel, active && styles.step2TypeLabelActive]}>
                                {opt.label}
                              </Text>
                            </Pressable>
                          );
                        })}
                      </View>

                      <View style={styles.step2Tips}>
                        <View style={styles.step2TipsHead}>
                          <Ionicons name="information-circle" size={18} color={accent} />
                          <Text style={styles.step2TipsTitle}>Make sure your ID is:</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Clear and not blurry</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Well-lit with minimal shadows</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Fully visible inside the frame</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Free from strong glare</Text>
                        </View>
                      </View>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Scan Government ID"
                        onPress={() => navigation.navigate('OcrUpload')}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.continueBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.9 },
                        ]}>
                        <Ionicons name="camera-outline" size={20} color="#FFFFFF" />
                        <Text style={styles.continueBtnText}>Scan Government ID</Text>
                        <Ionicons name="arrow-forward" size={20} color="#FFFFFF" />
                      </Pressable>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Back to Account"
                        onPress={goBackStep}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.step2BackBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.85 },
                        ]}>
                        <Ionicons name="arrow-back" size={17} color={accent} />
                        <Text style={styles.step2BackText}>Back to Account</Text>
                      </Pressable>
                    </View>
                  )}
                </View>
              )}

              {currentStep === 3 && (
                <View>
                  <View style={styles.cardHeadRow}>
                    <View style={styles.cardHeadIcon}>
                      <Ionicons name="person-circle-outline" size={26} color={accent} />
                    </View>
                    <View style={styles.cardHeadText}>
                      <Text style={styles.cardTitle}>Face Verification</Text>
                      <Text style={styles.cardSubtitle}>Take a clear face photo for administrator review.</Text>
                    </View>
                  </View>

                  <View style={styles.infoNotice}>
                    <Ionicons name="information-circle" size={18} color={accent} />
                    <View style={styles.step3WhyWrap}>
                      <Text style={styles.step3WhyTitle}>WHY WE NEED THIS</Text>
                      <Text style={styles.infoNoticeText}>
                        Your face photo will be included with your registration so barangay staff
                        can review your account information.
                      </Text>
                    </View>
                  </View>

                  {faceComplete ? (
                    <View>
                      <View style={styles.statusCard}>
                        <Ionicons name="checkmark-circle" size={22} color={success} />
                        <View style={styles.statusTextWrap}>
                          <Text style={styles.statusTitle}>Face photo captured</Text>
                          <Text style={styles.statusSub}>Your photo is ready for administrator review.</Text>
                        </View>
                      </View>
                      {selfieUri ? <Image accessibilityLabel="Face photo for administrator review" source={{ uri: selfieUri }} style={styles.selfiePreview} resizeMode="cover" /> : null}

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Retake face photo"
                        onPress={() => navigation.navigate('FaceVerification', { flow: 'registration' })}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.step2RetakeBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.85 },
                        ]}>
                        <Ionicons name="refresh-outline" size={17} color={accent} />
                        <Text style={styles.step2RetakeText}>Retake Photo</Text>
                      </Pressable>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Continue to Review"
                        onPress={goStep3Continue}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.continueBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.9 },
                        ]}>
                        <Text style={styles.continueBtnText}>Continue to Review</Text>
                        <Ionicons name="arrow-forward" size={20} color="#FFFFFF" />
                      </Pressable>
                    </View>
                  ) : (
                    <View>
                      <Text style={styles.sectionHeading}>BEFORE YOU START</Text>
                      <View style={styles.step2Tips}>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Use good lighting</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Look directly at the camera</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Keep your full face visible</Text>
                        </View>
                        <View style={styles.step2TipRow}>
                          <Ionicons name="checkmark" size={15} color={success} />
                          <Text style={styles.step2TipText}>Remove anything blocking your face</Text>
                        </View>
                      </View>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Start Face Verification"
                        onPress={() => navigation.navigate('FaceVerification', { flow: 'registration' })}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.continueBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.9 },
                        ]}>
                        <Text style={styles.continueBtnText}>Start Face Verification</Text>
                        <Ionicons name="arrow-forward" size={20} color="#FFFFFF" />
                      </Pressable>

                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Back to ID"
                        onPress={goBackStep}
                        disabled={loading}
                        style={({ pressed }) => [
                          styles.step2BackBtn,
                          loading && { opacity: 0.6 },
                          pressed && !loading && { opacity: 0.85 },
                        ]}>
                        <Ionicons name="arrow-back" size={17} color={accent} />
                        <Text style={styles.step2BackText}>Back to ID</Text>
                      </Pressable>
                    </View>
                  )}
                </View>
              )}

              {currentStep === 4 && (
                <View>
                  <View style={styles.cardHeadRow}>
                    <View style={styles.cardHeadIcon}>
                      <Ionicons name="clipboard-outline" size={26} color={accent} />
                    </View>
                    <View style={styles.cardHeadText}>
                      <Text style={styles.cardTitle}>Review Your Information</Text>
                      <Text style={styles.cardSubtitle}>Check your details and photos before submitting your registration.</Text>
                    </View>
                  </View>

                  <View style={styles.step4Card}>
                    <View style={styles.step4CardHead}>
                      <Text style={styles.step4CardTitle}>PERSONAL INFORMATION</Text>
                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Edit personal information"
                        onPress={() => setCurrentStep(1)}
                        disabled={loading}
                        hitSlop={8}
                        style={({ pressed }) => [styles.step4EditBtn, pressed && !loading && { opacity: 0.8 }]}>
                        <Ionicons name="create-outline" size={15} color={accent} />
                        <Text style={styles.step4EditText}>Edit</Text>
                      </Pressable>
                    </View>
                    <ReviewRow label="Full Name" value={fullName.trim() || 'Not provided'} />
                    <ReviewRow
                      label="Birthdate"
                      value={form.birthdate.trim() ? formatBirthdateForDisplay(form.birthdate) : 'Not provided'}
                    />
                    <ReviewRow label="Phone" value={form.phone_number.trim() || 'Not provided'} />
                    <ReviewRow label="Email" value={form.email.trim() || 'Not provided'} />
                    <ReviewRow label="Address" value={form.address.trim() || 'Not provided'} />
                    <ReviewRow label="Purok" value={form.purok.trim() || 'Not provided'} />
                  </View>

                  <View style={styles.step4Card}>
                    <View style={styles.step4CardHead}>
                      <Text style={styles.step4CardTitle}>GOVERNMENT ID</Text>
                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Edit government ID"
                        onPress={() => setCurrentStep(2)}
                        disabled={loading}
                        hitSlop={8}
                        style={({ pressed }) => [styles.step4EditBtn, pressed && !loading && { opacity: 0.8 }]}>
                        <Ionicons name="create-outline" size={15} color={accent} />
                        <Text style={styles.step4EditText}>Edit</Text>
                      </Pressable>
                    </View>
                    {idComplete ? (
                      <View>
                        <View style={styles.step4MediaRow}>
                          {idImageUri ? (
                            <Image accessibilityLabel="Selected government ID photo" source={{ uri: idImageUri }} style={styles.step4IdThumb} resizeMode="contain" />
                          ) : null}
                          <View style={styles.step4MediaText}>
                            <Text style={styles.step4MediaTitle}>{idTypeLabel || 'Government ID'}</Text>
                            <View style={styles.step4MediaLine}>
                              <Ionicons name="checkmark-circle" size={15} color={success} />
                              <Text style={styles.step4MediaSub}>ID photo captured</Text>
                            </View>
                            <View style={styles.step4MediaLine}>
                              <Ionicons name="checkmark-circle" size={15} color={success} />
                              <Text style={styles.step4MediaSub}>Details reviewed</Text>
                            </View>
                          </View>
                        </View>
                        <ReviewRow label="ID Number" value={form.id_number.trim() || 'Not provided'} />
                      </View>
                    ) : (
                      <Text style={styles.step4Missing}>Government ID missing. Please go back and scan your ID.</Text>
                    )}
                  </View>

                  <View style={styles.step4Card}>
                    <View style={styles.step4CardHead}>
                      <Text style={styles.step4CardTitle}>FACE PHOTO</Text>
                      <Pressable accessibilityState={{ disabled: loading }}
                        accessibilityRole="button"
                        accessibilityLabel="Retake face photo"
                        onPress={() => navigation.navigate('FaceVerification', { flow: 'registration' })}
                        disabled={loading}
                        hitSlop={8}
                        style={({ pressed }) => [styles.step4EditBtn, pressed && !loading && { opacity: 0.8 }]}>
                        <Ionicons name="refresh-outline" size={15} color={accent} />
                        <Text style={styles.step4EditText}>Retake</Text>
                      </Pressable>
                    </View>
                    {faceComplete && selfieUri ? (
                      <View style={styles.step4MediaRow}>
                        <Image accessibilityLabel="Face photo for administrator review" source={{ uri: selfieUri }} style={styles.step4FaceThumb} resizeMode="cover" />
                        <View style={styles.step4MediaText}>
                          <View style={styles.step4MediaLine}>
                            <Ionicons name="checkmark-circle" size={15} color={success} />
                            <Text style={styles.step4MediaSub}>Face photo captured</Text>
                          </View>
                          <Text style={styles.step4MediaSub}>Ready for administrator review.</Text>
                        </View>
                      </View>
                    ) : (
                      <Text style={styles.step4Missing}>Face photo missing. Please go back and take your photo.</Text>
                    )}
                  </View>

                  <Pressable
                    accessibilityRole="checkbox"
                    accessibilityState={{ checked: confirmChecked }}
                    accessibilityLabel="I confirm that the information above is correct"
                    onPress={() => setConfirmChecked((prev) => !prev)}
                    disabled={loading}
                    style={({ pressed }) => [styles.step4Confirm, pressed && !loading && { opacity: 0.9 }]}>
                    <View style={[styles.checkbox, confirmChecked && styles.checkboxChecked]}>
                      {confirmChecked && <Ionicons name="checkmark" size={15} color="#FFFFFF" />}
                    </View>
                    <Text style={styles.confirmText}>I confirm that the information above is correct.</Text>
                  </Pressable>

                  <View style={styles.step4SubmitWrap}>
                    <PrimaryButton
                      label="Submit Registration"
                      onPress={openSubmitConfirm}
                      disabled={!confirmChecked}
                      loading={loading}
                    />
                  </View>
                  {loading && <Text accessibilityLiveRegion="polite" style={styles.submitHint}>{uploadProgress === null ? 'Preparing photos and secure upload…' : uploadProgress < 100 ? `Uploading registration: ${uploadProgress}%` : 'Upload complete. Waiting for registration confirmation…'}</Text>}
                  {!identityComplete && !loading && (
                    <Text style={styles.submitHint}>Complete the ID and face-photo steps to continue.</Text>
                  )}

                  <StepNav showBack onBack={goBackStep} onNext={undefined} nextLabel="" loading={loading} hideNext />
                </View>
              )}

              <View style={styles.footerRow}>
                <Text style={styles.footerText}>Already have an account? </Text>
                <Pressable style={styles.textLink} accessibilityRole="button" accessibilityState={{ disabled: loading }} onPress={() => navigation.navigate('Login')} disabled={loading}>
                  <Text style={styles.footerLink}>Login</Text>
                </Pressable>
              </View>
              </View>
            </View>
          </Animated.View>
        </ScrollView>
      </KeyboardAvoidingView>

      <Modal visible={showConfirmModal} transparent animationType="fade" onRequestClose={() => setShowConfirmModal(false)}>
        <ScrollView style={styles.modalScroll} keyboardShouldPersistTaps="handled" contentContainerStyle={[styles.modalScrollContent, { paddingTop: insets.top + spacing.xl, paddingBottom: insets.bottom + spacing.xl }]}>
          <View style={styles.modalCard}>
            <View style={styles.modalIcon}>
              <Ionicons name="document-text-outline" size={30} color={accent} />
            </View>
            <Text style={styles.modalTitle}>Submit registration?</Text>
            <Text style={styles.modalBody}>
              Your registration will be sent to Barangay 34 Oro Site for review.
            </Text>
            <Text style={styles.modalBodySub}>
              Make sure your information and photos are correct before submitting.
            </Text>
            <View style={styles.modalRow}>
              <Pressable accessibilityRole="button" accessibilityLabel="Cancel registration submission" accessibilityState={{ disabled: loading }}
                onPress={() => setShowConfirmModal(false)}
                disabled={loading}
                style={({ pressed }) => [styles.modalCancel, pressed && !loading && { opacity: 0.85 }]}>
                <Text style={styles.modalCancelText}>Cancel</Text>
              </Pressable>
              <Pressable accessibilityRole="button" accessibilityLabel="Confirm registration submission" accessibilityState={{ disabled: loading, busy: loading }}
                onPress={() => void handleRegister()}
                disabled={loading}
                style={({ pressed }) => [styles.modalSubmit, pressed && !loading && { opacity: 0.9 }]}>
                {loading ? (
                  <ActivityIndicator size="small" color="#FFFFFF" />
                ) : (
                  <Text style={styles.modalSubmitText}>
                    Submit Registration
                  </Text>
                )}
              </Pressable>
            </View>
          </View>
        </ScrollView>
      </Modal>
    </SafeAreaView>
  );
}

function StepProgress({ current, compact }: { current: number; compact: boolean }) { return <StepIndicator current={current} total={4} labels={compact ? ['Account', 'ID', 'Face', 'Review'] : STEPS} />; }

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

function StepNav({
  showBack,
  hideNext,
  onBack,
  onNext,
  nextLabel,
  loading,
}: {
  showBack: boolean;
  hideNext?: boolean;
  onBack: () => void;
  onNext?: () => void;
  nextLabel: string;
  loading: boolean;
}) {
  return (
    <View style={styles.stepNav}>
      {showBack ? (
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: loading }}
          onPress={onBack}
          disabled={loading}
          style={({ pressed }) => [styles.backBtn, pressed && !loading && { opacity: 0.85 }]}>
          <Ionicons name="arrow-back" size={17} color={accent} />
          <Text style={styles.backBtnText}>Back</Text>
        </Pressable>
      ) : (
        <View style={styles.backBtnPlaceholder} />
      )}
      {!hideNext && onNext && (
        <Pressable accessibilityRole="button" accessibilityState={{ disabled: loading }}
          onPress={onNext}
          disabled={loading}
          style={({ pressed }) => [styles.nextBtn, pressed && !loading && { opacity: 0.9 }]}>
          <Text style={styles.nextBtnText}>{nextLabel}</Text>
          <Ionicons name="arrow-forward" size={17} color="#FFFFFF" />
        </Pressable>
      )}
    </View>
  );
}



const progStyles = StyleSheet.create({
  root: { gap: 8 },
  track: { flexDirection: 'row', alignItems: 'flex-start' },
  segment: { flex: 1, alignItems: 'center' },
  dotRow: { flexDirection: 'row', alignItems: 'center', width: '100%', justifyContent: 'center' },
  dot: {
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: '#C3CEDD',
    alignItems: 'center',
    justifyContent: 'center',
  },
  dotActive: { backgroundColor: accent },
  dotNumber: { ...typography.label, color: '#FFFFFF' },
  dotNumberActive: { color: '#FFFFFF' },
  connector: { flex: 1, height: 2, backgroundColor: '#CBD5E1', marginHorizontal: 4 },
  connectorActive: { backgroundColor: accent },
  dotLabel: { ...typography.label, marginTop: 5, color: textSecondary, textAlign: 'center', paddingHorizontal: 2 },
  dotLabelActive: { color: accent, fontWeight: '800' },
  guideRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 5 },
  guideDot: {
    width: 14,
    height: 14,
    borderRadius: 7,
    backgroundColor: '#C3CEDD',
    alignItems: 'center',
    justifyContent: 'center',
  },
  guideDotMet: { backgroundColor: success },
  guideText: { ...typography.bodySmall, flex: 1, color: textSecondary },
  guideTextMet: { color: textPrimary, fontWeight: '600' },
});

const styles = StyleSheet.create({
  textLink: { minHeight: 48, minWidth: 48, justifyContent: 'center', paddingVertical: 12 },
  modalScroll: { flex: 1 },
  modalScrollContent: { flexGrow: 1, backgroundColor: 'rgba(12,32,57,0.6)', alignItems: 'center', justifyContent: 'center', paddingHorizontal: spacing.lg },
  safeArea: {
    flex: 1,
    backgroundColor: PAGE_BG,
  },
  keyboardView: {
    flex: 1,
  },
  scrollContent: {
    flexGrow: 1,
    backgroundColor: PAGE_BG,
  },
  main: {
    width: '100%',
    maxWidth: 430,
    alignSelf: 'center',
  },
  heroOuter: {
    backgroundColor: PAGE_BG,
    overflow: 'hidden',
  },
  heroMain: {
    backgroundColor: NAVY_HERO,
    marginHorizontal: -CURVE_OVERHANG,
    paddingHorizontal: CURVE_OVERHANG,
    borderBottomLeftRadius: 120,
    borderBottomRightRadius: 120,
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
    backgroundColor: 'rgba(7, 25, 55, 0.42)',
  },
  heroShadeBottom: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    height: '60%',
    backgroundColor: 'rgba(5, 20, 46, 0.68)',
  },
  heroContent: {
    paddingHorizontal: 24,
    paddingTop: 8,
    paddingBottom: 34,
  },
  topRow: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  backButton: { alignItems: 'flex-start', justifyContent: 'center', marginLeft: -8, width: 48, height: undefined, minHeight: 48, minWidth: 48 },
  topTitle: { ...typography.heading, color: '#FFFFFF' },
  brandRow: { marginTop: 4, gap: 12, flexDirection: 'column', alignItems: 'center' },
  heroLogo: {
    width: 64,
    height: 53,
  },
  brandTextWrap: { flex: 0, width: '100%', alignItems: 'center' },
  nameRow: { flexDirection: 'row', alignItems: 'baseline', flexWrap: 'wrap', justifyContent: 'center' },
  nameOro: { ...typography.title, color: HERO_GOLD, letterSpacing: -0.5 },
  nameConnect: { ...typography.title, color: '#FFFFFF', letterSpacing: -0.5 },
  barangayLine: { ...typography.label, marginTop: 1, color: '#FFFFFF', letterSpacing: 2.4 },
  curveBlue: {
    height: CURVE_OVERLAP + BLUE_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: HERO_BLUE,
    borderBottomLeftRadius: 120,
    borderBottomRightRadius: 120,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 2,
    elevation: 2,
  },
  curveGold: {
    height: CURVE_OVERLAP + GOLD_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: HERO_GOLD,
    borderBottomLeftRadius: 120,
    borderBottomRightRadius: 120,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 1,
    elevation: 1,
  },
  bodyWrap: { backgroundColor: PAGE_BG, paddingTop: spacing.sm, paddingBottom: spacing.xl, paddingHorizontal: 16 },
  stepper: {
    width: '100%',
    marginTop: 2,
    marginBottom: spacing.sm,
    paddingHorizontal: 2,
  },
  bannerStack: {
    gap: spacing.xs,
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
  },
  errorBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${danger}80`,
    backgroundColor: `${danger}1F`,
    borderRadius: 10,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
  },
  errorBannerText: { ...typography.bodySmall, flex: 1, color: '#FFADB1' },
  successBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${success}80`,
    backgroundColor: `${success}1A`,
    borderRadius: 10,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
  },
  successBannerText: { ...typography.bodySmall, flex: 1, color: '#97E8B7' },
  ocrBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${accent}80`,
    backgroundColor: '#F1F6FF',
    borderRadius: 10,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
  },
  ocrBannerText: { ...typography.bodySmall, flex: 1, color: textSecondary },
  stepHeading: { ...typography.label, marginTop: spacing.md, marginBottom: spacing.xs, color: textPrimary, letterSpacing: 0.2 },
  stepNote: { ...typography.bodySmall, marginBottom: spacing.sm, color: textSecondary },
  cardHeadRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    marginTop: spacing.sm,
  },
  cardHeadIcon: {
    width: 52,
    height: 52,
    borderRadius: 26,
    backgroundColor: '#EAF1FB',
    alignItems: 'center',
    justifyContent: 'center',
  },
  cardHeadText: { flex: 1 },
  cardTitle: { ...typography.heading, color: textPrimary },
  cardSubtitle: { ...typography.bodySmall, marginTop: 2, color: textSecondary },
  infoNotice: {
    marginTop: spacing.sm,
    flexDirection: 'row',
    gap: 10,
    backgroundColor: '#EFF4FC',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: 10,
  },
  infoNoticeText: { ...typography.bodySmall, flex: 1, color: textPrimary },
  sectionHeading: { ...typography.label, marginTop: spacing.md, marginBottom: 2, color: textPrimary, letterSpacing: 1 },
  sectionSub: { ...typography.label, marginBottom: 0, color: textSecondary },
  fieldBox: {
    marginTop: 8,
    flexDirection: 'row',
    alignItems: 'center',
    borderWidth: 1,
    borderColor: '#DCE5EF',
    borderRadius: 12,
    backgroundColor: '#FFFFFF',
    paddingHorizontal: 14,
    paddingVertical: 7,
    minHeight: 58,
  },
  fieldIcon: { marginRight: 10 },
  fieldTextWrap: { flex: 1, minWidth: 0 },
  fieldLabel: { ...typography.label, color: textPrimary },
  requiredStar: { color: danger },
  fieldInput: { ...typography.bodySmall, marginTop: 1, paddingVertical: 2, color: textPrimary, minHeight: 48 },
  suffixValue: { ...typography.label, marginTop: 1, paddingVertical: 2, color: textPrimary },
  eyeButton: { width: 38, alignItems: 'center', justifyContent: 'center', marginLeft: 6, height: undefined, minHeight: 48, minWidth: 48 },
  suffixSheet: { maxHeight: '85%',
    backgroundColor: '#FFFFFF',
    borderRadius: 16,
    paddingVertical: 8,
    width: '100%',
  },
  suffixOption: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 20, paddingVertical: 13, minHeight: 48, minWidth: 48 },
  suffixOptionActive: {
    backgroundColor: '#EFF4FC',
  },
  suffixOptionText: { ...typography.bodySmall, color: textPrimary, flexShrink: 1, textAlign: 'center' },
  suffixOptionTextActive: {
    fontWeight: '800',
  },
  guideBox: {
    marginTop: spacing.md,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: '#EFF4FC',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
  },
  guideDivider: {
    width: 1,
    alignSelf: 'stretch',
    backgroundColor: '#CBD5E1',
  },
  guideTextWrap: { flex: 1 },
  guideTitle: { ...typography.label, color: textPrimary, marginBottom: 2 },
  continueBtn: { marginTop: spacing.md, borderRadius: 14, backgroundColor: NAVY_BUTTON, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, paddingHorizontal: 20, shadowColor: NAVY_BUTTON, shadowOpacity: 0.22, shadowRadius: 10, shadowOffset: { width: 0, height: 4 }, elevation: 4, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  continueBtnText: { ...typography.button, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  statusCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${success}66`,
    backgroundColor: `${success}14`,
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    marginBottom: spacing.sm,
  },
  statusTextWrap: { flex: 1 },
  statusTitle: { ...typography.label, color: textPrimary },
  statusSub: { ...typography.bodySmall, color: textSecondary, marginTop: 2 },
  idPreview: {
    width: '100%',
    height: 180,
    borderRadius: 12,
    marginBottom: spacing.sm,
    backgroundColor: background,
  },
  selfiePreview: {
    width: 140,
    height: 170,
    borderRadius: 12,
    marginBottom: spacing.sm,
    backgroundColor: background,
    alignSelf: 'center',
  },
  ocrSummary: {
    borderWidth: 1,
    borderColor: `${accent}55`,
    backgroundColor: '#F1F6FF',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    marginBottom: spacing.sm,
    gap: 4,
  },
  ocrSummaryTitle: { ...typography.label, color: textPrimary, marginBottom: 2 },
  ocrSummaryLine: { ...typography.bodySmall, color: textSecondary },
  nameDiffCard: {
    flexDirection: 'row',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${accent}80`,
    backgroundColor: '#FFFBEB',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    marginBottom: spacing.sm,
  },
  inlineLinkWrap: { marginTop: 6 },
  inlineLink: { ...typography.label, color: accent },
  verifyBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.xs, paddingVertical: 12, borderRadius: 12, borderWidth: 1, borderColor: `${accent}88`, backgroundColor: 'rgba(200,146,42,0.12)', marginBottom: spacing.xs, minHeight: 48, minWidth: 48 },
  verifyBtnDisabled: {
    opacity: 0.5,
  },
  verifyBtnText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  scanBtn: { marginTop: spacing.xs, marginBottom: spacing.xs, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.xs, paddingVertical: 10, borderRadius: 12, borderWidth: 1, borderColor: `${accent}66`, backgroundColor: 'rgba(200,146,42,0.08)', minHeight: 48, minWidth: 48 },
  scanBtnText: { ...typography.label, color: accent, letterSpacing: 0.2, flexShrink: 1, textAlign: 'center' },
  reviewSectionTitle: { ...typography.label, marginTop: spacing.md, marginBottom: spacing.xs, color: textSecondary, letterSpacing: 1 },
  reviewCard: {
    borderWidth: 1,
    borderColor: `${accent}44`,
    backgroundColor: background,
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
    gap: 8,
  },
  reviewRow: { paddingVertical: 2, flexDirection: 'column' },
  reviewLabel: { ...typography.label, color: textSecondary, letterSpacing: 0.4, width: undefined },
  reviewValue: { ...typography.label, color: textPrimary, marginTop: 1 },
  reviewIdentityRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingVertical: 2,
  },
  reviewIdentityText: { ...typography.label, flex: 1, color: textPrimary },
  editWrap: {
    marginTop: spacing.sm,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    alignSelf: 'flex-start',
    paddingVertical: 6,
    paddingRight: 12,
  },
  editText: { ...typography.label, color: accent },
  confirmRow: {
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
  },
  checkbox: {
    width: 22,
    height: 22,
    borderRadius: 6,
    borderWidth: 2,
    borderColor: muted,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 1,
  },
  checkboxChecked: {
    backgroundColor: accent,
    borderColor: accent,
  },
  confirmText: { ...typography.bodySmall, flex: 1, color: textPrimary },
  submitHint: { ...typography.bodySmall, marginTop: spacing.xs, color: textSecondary, textAlign: 'center' },
  stepNav: { marginTop: spacing.md, justifyContent: 'space-between', gap: spacing.sm, flexDirection: 'column', alignItems: 'stretch' },
  backBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 12, paddingHorizontal: 16, borderRadius: 12, borderWidth: 1, borderColor: `${accent}66`, minHeight: 48, minWidth: 48 },
  backBtnPlaceholder: { flex: 1 },
  backBtnText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  nextBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 13, borderRadius: 12, backgroundColor: accent, flex: 0, width: '100%', minHeight: 48, minWidth: 48 },
  nextBtnText: { ...typography.label, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  modalOverlay: { flex: 1, backgroundColor: 'rgba(5, 15, 30, 0.6)', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 24, paddingVertical: 24 },
  modalCard: { width: '100%', backgroundColor: '#FFFFFF', borderRadius: 16, paddingHorizontal: 20, paddingVertical: 20, maxWidth: 480 },
  modalTitle: { ...typography.button, color: textPrimary, textAlign: 'center' },
  modalBody: { ...typography.bodySmall, marginTop: 10, color: textSecondary, textAlign: 'center' },
  modalRow: { marginTop: 18, gap: 10, flexDirection: 'column' },
  modalCancel: { paddingVertical: 12, borderRadius: 12, borderWidth: 1, borderColor: muted, alignItems: 'center', flex: 0, width: '100%' },
  modalCancelText: { ...typography.label, color: textSecondary, flexShrink: 1, textAlign: 'center' },
  modalSubmit: { paddingVertical: 12, borderRadius: 12, backgroundColor: accent, alignItems: 'center', flex: 0, width: '100%' },
  modalSubmitText: { ...typography.label, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  footerRow: {
    marginTop: spacing.lg,
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
  },
  footerText: { ...typography.bodySmall, color: textSecondary },
  footerLink: { ...typography.label, color: accent },
  // ---- Step 2 (Government ID / OCR) only. Shared Step 1 styles above untouched. ----
  step2TypeRow: { marginTop: spacing.sm, gap: 10, flexDirection: 'column' },
  step2TypeCard: { alignItems: 'center', gap: 6, borderWidth: 1, borderColor: '#DCE5EF', borderRadius: 12, backgroundColor: '#FFFFFF', paddingHorizontal: 6, paddingVertical: 12, justifyContent: 'center', flex: 0, width: '100%', flexDirection: 'row', minHeight: 52 },
  step2TypeCardActive: {
    borderColor: accent,
    borderWidth: 1.5,
    backgroundColor: '#F1F6FF',
  },
  step2TypeLabel: { ...typography.label, color: textSecondary, textAlign: 'center', flexShrink: 1 },
  step2TypeLabelActive: {
    color: accent,
    fontWeight: '800',
  },
  step2Tips: {
    marginTop: spacing.md,
    backgroundColor: '#EFF4FC',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: 10,
    gap: 6,
  },
  step2TipsHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 2,
  },
  step2TipsTitle: { ...typography.label, color: textPrimary },
  step2TipRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  step2TipText: { ...typography.bodySmall, flex: 1, color: textPrimary },
  step2SuccessCard: {
    marginTop: spacing.sm,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    borderWidth: 1,
    borderColor: `${success}66`,
    backgroundColor: `${success}14`,
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
  },
  step2PreviewWrap: {
    marginTop: spacing.sm,
    borderWidth: 1,
    borderColor: '#DCE5EF',
    borderRadius: 12,
    backgroundColor: '#FFFFFF',
    padding: 8,
  },
  step2Preview: {
    width: '100%',
    height: 200,
    borderRadius: 8,
    backgroundColor: '#F6F9FD',
  },
  step2RetakeBtn: { marginTop: spacing.sm, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderRadius: 12, borderWidth: 1, borderColor: `${accent}66`, backgroundColor: '#FFFFFF', paddingHorizontal: 16, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  step2RetakeText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  step2WarnCard: {
    marginTop: spacing.sm,
    borderWidth: 1,
    borderColor: `${warning}80`,
    backgroundColor: '#FFFBEB',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    gap: 4,
  },
  step2WarnHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  step2WarnTitle: { ...typography.label, color: textPrimary },
  step2WarnLabel: { ...typography.label, marginTop: 6, color: textSecondary, letterSpacing: 0.4 },
  step2WarnValue: { ...typography.label, color: textPrimary },
  step2WarnNote: { ...typography.bodySmall, marginTop: 4, color: textSecondary },
  step2ChoiceRow: { marginTop: 8, gap: 10, flexDirection: 'column' },
  step2KeepBtn: { alignItems: 'center', justifyContent: 'center', borderRadius: 12, borderWidth: 1, borderColor: `${accent}66`, backgroundColor: '#FFFFFF', paddingHorizontal: 10, flex: 0, width: '100%', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  step2KeepText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  step2UseBtn: { alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: accent, paddingHorizontal: 10, flex: 0, width: '100%', minHeight: 48, minWidth: 48, paddingVertical: 12 },
  step2UseText: { ...typography.label, color: '#FFFFFF', flexShrink: 1, textAlign: 'center' },
  step2ReviewSub: { ...typography.bodySmall, marginTop: 4, color: textSecondary },
  step2Caution: {
    marginTop: spacing.md,
    flexDirection: 'row',
    gap: 10,
    borderWidth: 1,
    borderColor: `${warning}66`,
    backgroundColor: '#FFFBEB',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: 10,
  },
  step2CautionText: { ...typography.bodySmall, flex: 1, color: textPrimary },
  step2BackBtn: { marginTop: spacing.sm, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderRadius: 12, borderWidth: 1, borderColor: `${accent}55`, backgroundColor: '#FFFFFF', paddingHorizontal: 16, minHeight: 48, minWidth: 48, paddingVertical: 12 },
  step2BackText: { ...typography.label, color: accent, flexShrink: 1, textAlign: 'center' },
  // ---- Step 3 (Face Verification) only. Steps 1, 2, 4 styles above untouched. ----
  step3WhyWrap: { flex: 1 },
  step3WhyTitle: { ...typography.label, color: textPrimary, letterSpacing: 1, marginBottom: 2 },
  // ---- Step 4 (Review & Submit) only. Steps 1–3 styles above untouched. ----
  step4Card: {
    marginTop: spacing.md,
    borderWidth: 1,
    borderColor: '#DCE5EF',
    backgroundColor: '#FFFFFF',
    borderRadius: 16,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
  },
  step4CardHead: { justifyContent: 'space-between', marginBottom: 4, flexDirection: 'column', alignItems: 'flex-start' },
  step4CardTitle: { ...typography.label, color: NAVY_BUTTON, letterSpacing: 1 },
  step4EditBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: 8, paddingLeft: 12, minHeight: 48, minWidth: 48 },
  step4EditText: { ...typography.label, color: accent },
  step4MediaRow: { alignItems: 'center', gap: 12, marginBottom: 8, flexDirection: 'column' },
  step4IdThumb: {
    width: 112,
    height: 72,
    borderRadius: 8,
    borderWidth: 1,
    borderColor: '#DCE5EF',
    backgroundColor: '#F6F9FD',
  },
  step4FaceThumb: {
    width: 72,
    height: 88,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: '#DCE5EF',
    backgroundColor: '#F6F9FD',
  },
  step4MediaText: { gap: 4, flex: 0, width: '100%' },
  step4MediaTitle: { ...typography.label, color: textPrimary },
  step4MediaLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  step4MediaSub: { ...typography.bodySmall, flex: 1, color: textSecondary },
  step4Missing: { ...typography.bodySmall, color: textSecondary },
  step4Confirm: {
    minWidth: 48,
    marginTop: spacing.md,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    borderWidth: 1,
    borderColor: '#C9D7EA',
    backgroundColor: '#EFF4FC',
    borderRadius: 12,
    paddingHorizontal: spacing.sm,
    paddingVertical: 14,
    minHeight: 56,
  },
  step4SubmitWrap: {
    marginTop: spacing.md,
  },
  modalIcon: {
    width: 60,
    height: 60,
    borderRadius: 30,
    backgroundColor: '#EFF4FC',
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'center',
    marginBottom: 10,
  },
  modalBodySub: { ...typography.bodySmall, marginTop: 6, color: textSecondary, textAlign: 'center' },
});
