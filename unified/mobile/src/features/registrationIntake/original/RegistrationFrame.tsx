import React, { type ReactNode } from 'react';
import { Image, ImageBackground, KeyboardAvoidingView, Platform, Pressable, ScrollView, Text, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { Ionicons } from '@expo/vector-icons';
import { StepIndicator } from '@/src/components/StepIndicator';
import { authStyles } from '@/src/theme/authStyles';
import { styles, progStyles } from './registrationStyles';
const LOGO = require('../../../../assets/oro-site-logo-transparent.png');
const heroImage = require('../../../../assets/welcome-hero-mayon.png');
function RegistrationProgress({ step }: { step: number }) {
  const { width, fontScale } = useWindowDimensions();
  const labels = ['ID & Details', 'Gmail & Account', 'Review & Submit'];
  if (width < 360 || fontScale > 1.3) return <StepIndicator current={step} total={3} labels={labels} />;
  return <View accessible accessibilityRole="progressbar" accessibilityLabel={`Step ${step} of 3: ${labels[step - 1]}`}
    accessibilityValue={{ min: 1, max: 3, now: step }} style={progStyles.root}>
    <View style={progStyles.track} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      {labels.map((label, index) => <View key={label} style={progStyles.segment}>
        <View style={progStyles.dotRow}>
          <View style={[progStyles.connector, index === 0 && { opacity: 0 }]} />
          <View style={[progStyles.dot, index + 1 <= step && progStyles.dotActive]}><Text style={progStyles.dotNumber}>{index + 1}</Text></View>
          <View style={[progStyles.connector, index === 3 && { opacity: 0 }]} />
        </View>
        <Text style={[progStyles.dotLabel, index + 1 === step && progStyles.dotLabelActive]}>{label}</Text>
      </View>)}
    </View>
  </View>;
}
/** Original branding and cards; no capture, consent or authentication side effects. */
export function RegistrationFrame({ step, onBack, children, scroll = true }: {
  step: number; onBack?: () => void; children: ReactNode; scroll?: boolean;
}) {
  const { width, fontScale } = useWindowDimensions();
  const sideBySide = width >= 360 && fontScale <= 1.3;
  const content = <View style={styles.main}>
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
                        onPress={onBack}
                        hitSlop={12}
                        style={styles.backButton}>
                        <Ionicons name="chevron-back" size={26} color="#FFFFFF" />
                      </Pressable>
                      <Text style={styles.topTitle}>Create Account</Text>
                    </View>
                    <View style={[styles.brandRow, sideBySide && { flexDirection: 'row' }]}>
                      <Image
                        source={LOGO}
                        style={styles.heroLogo}
                        resizeMode="contain"
                        accessibilityRole="image"
                        accessibilityLabel="Barangay 34 Oro Site official logo"
                      />
                      <View style={[styles.brandTextWrap, sideBySide && { flex: 1, width: undefined, alignItems: 'flex-start' }]}>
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
      <View style={styles.stepper}><RegistrationProgress step={step} /></View>
      <View style={authStyles.formCard}>{children}</View>
    </View>
  </View>;
  return <SafeAreaView style={styles.safeArea} edges={['top', 'bottom', 'left', 'right']}>
    <StatusBar style="light" /><KeyboardAvoidingView style={styles.keyboardView} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      {scroll ? <ScrollView contentContainerStyle={styles.scrollContent} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" bounces={false}>{content}</ScrollView> : content}
    </KeyboardAvoidingView>
  </SafeAreaView>;
}
