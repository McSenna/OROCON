/**
 * OroConnect Resident Mobile — Welcome Screen ONLY.
 * Visual reference: mobilewelcomescreenfinal.png
 *
 * Contents only: Mayon hero, slogan, official logo, OroConnect branding,
 * gold divider, tagline, curved navy/blue/gold transition, Create an Account,
 * Sign In row, PEOPLE footer. No service cards.
 */

import type { NativeStackScreenProps } from '@react-navigation/native-stack'
import { useCallback, useEffect, useRef } from 'react'
import {
  Animated,
  Image,
  ImageBackground,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
  useWindowDimensions,
} from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'
import { StatusBar } from 'expo-status-bar'

import type { RootStackParamList } from '@/src/navigation/types'

type Props = NativeStackScreenProps<RootStackParamList, 'Welcome'>

// Official transparent logo shared with Admin Web (copied asset only, no frontend change).
const logoImage = require('../../assets/oro-site-logo-transparent.png')
// Local Mayon/Legazpi hero (copied from frontend public asset, bundled locally).
const heroImage = require('../../assets/welcome-hero-mayon.png')

const NAVY = '#071E3E'
const NAVY_BUTTON = '#0A2F5C'
const BLUE = '#1464D2'
const GOLD = '#E5A614'
const GOLD_DARK = '#C98A0A'
const WHITE = '#FFFFFF'
const MUTED = '#5E7187'

const FADE_MS = 700

export function WelcomeScreen({ navigation }: Props) {
  const fadeOpacity = useRef(new Animated.Value(0)).current
  const { width, height } = useWindowDimensions()

  const goToLogin = useCallback(() => {
    navigation.navigate('Login')
  }, [navigation])

  const goToRegister = useCallback(() => {
    navigation.navigate('RegistrationIntake')
  }, [navigation])

  useEffect(() => {
    Animated.timing(fadeOpacity, {
      toValue: 1,
      duration: FADE_MS,
      useNativeDriver: true,
    }).start()
  }, [fadeOpacity])

  // Responsive, aspect-preserving sizes (no hardcoded full-screen layout).
  const logoWidth = Math.min(220, Math.max(160, width * 0.54))
  // Official asset is 1373x1145 (~1.199 ratio); preserve via aspectRatio.
  const heroMinHeight = Math.min(Math.max(height * 0.6, 460), 640)

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <StatusBar style="light" />
      <Animated.View style={[styles.fadeLayer, { opacity: fadeOpacity }]}>
        <ScrollView
          style={styles.scroll}
          contentContainerStyle={styles.scrollContent}
          showsVerticalScrollIndicator={false}
          bounces={false}>
          {/* HERO — Mayon background, navy treatment, curved transition */}
          <View style={styles.heroOuter}>
            <View style={[styles.heroMain, { minHeight: heroMinHeight }]}>
              <ImageBackground
                source={heroImage}
                style={styles.heroImage}
                imageStyle={styles.heroImageStyle}
                resizeMode="cover"
                accessibilityIgnoresInvertColors>
                {/* Dark navy treatment for contrast, heavier toward lower portion */}
                <View style={styles.heroShadeTop} pointerEvents="none" />
                <View style={styles.heroShadeBottom} pointerEvents="none" />

                <View style={styles.heroContent}>
                  <View style={styles.sloganWrap}>
                    <Text style={styles.slogan}>Serbisyong{'\n'}Mas Malapit{'\n'}sa Mamamayan</Text>
                    <View style={styles.sloganUnderline} />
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
                    <View style={styles.goldDivider} />
                    <Text style={styles.tagline}>
                      A simpler way to connect{'\n'}with your barangay services.
                    </Text>
                  </View>
                </View>
              </ImageBackground>
            </View>

            {/* Curved navy/blue/gold transition into white section */}
            <View style={styles.curveBlue} pointerEvents="none" />
            <View style={styles.curveGold} pointerEvents="none" />
          </View>

          {/* WHITE BOTTOM SECTION */}
          <View style={styles.bottom}>
            {__DEV__ ? <Pressable accessibilityRole="button" accessibilityLabel="Synthetic ID capture test"
              onPress={() => navigation.navigate('RegistrationIdSelect')} style={styles.primaryButton}>
              <Text style={styles.primaryLabel}>Synthetic ID capture test</Text>
            </Pressable> : null}
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Create an Account"
              onPress={goToRegister}
              style={({ pressed }) => [styles.primaryButton, pressed && styles.pressed]}>
              <Text style={styles.primaryLabel}>Create an Account</Text>
              <Text style={styles.primaryArrow} aria-hidden>
                →
              </Text>
            </Pressable>

            <View style={styles.signInRow}>
              <Text style={styles.signInPrompt}>Already have an account?</Text>
              <Text
                accessibilityRole="link"
                accessibilityLabel="Sign In"
                onPress={goToLogin}
                style={styles.signInLink}>
                {'  '}Sign In
              </Text>
            </View>

            <View style={styles.footerRow}>
              <View style={styles.footerLine} />
              <Text style={styles.footerText}>PEOPLE • SERVICES • A STRONGER COMMUNITY</Text>
              <View style={styles.footerLine} />
            </View>
          </View>
        </ScrollView>
      </Animated.View>
    </SafeAreaView>
  )
}

const CURVE_OVERHANG = 64
// Overlap hides each band's straight top edge behind the layer above;
// only the PEEK sliver shows, bounded below by the shared 190px curve.
const CURVE_OVERLAP = 30
const BLUE_PEEK = 12
const GOLD_PEEK = 6

const styles = StyleSheet.create({
  safe: {
    flex: 1,
    backgroundColor: WHITE,
  },
  fadeLayer: {
    flex: 1,
    backgroundColor: WHITE,
  },
  scroll: {
    flex: 1,
    backgroundColor: WHITE,
  },
  scrollContent: {
    flexGrow: 1,
    backgroundColor: WHITE,
  },
  heroOuter: {
    backgroundColor: WHITE,
    overflow: 'hidden',
  },
  heroMain: {
    backgroundColor: NAVY,
    marginHorizontal: -CURVE_OVERHANG,
    paddingHorizontal: CURVE_OVERHANG,
    borderBottomLeftRadius: 190,
    borderBottomRightRadius: 190,
    overflow: 'hidden',
    position: 'relative',
    zIndex: 3,
    elevation: 3,
  },
  heroImage: {
    flex: 1,
    width: '100%',
    justifyContent: 'flex-end',
  },
  heroImageStyle: {
    width: '100%',
    height: '100%',
  },
  heroShadeTop: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(7, 25, 55, 0.35)',
  },
  heroShadeBottom: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    height: '62%',
    backgroundColor: 'rgba(5, 20, 46, 0.72)',
  },
  heroContent: {
    paddingHorizontal: 24,
    paddingTop: 18,
    paddingBottom: 64,
  },
  sloganWrap: {
    alignSelf: 'flex-end',
    alignItems: 'flex-end',
    marginBottom: 6,
  },
  slogan: {
    color: WHITE,
    fontSize: 15,
    lineHeight: 19,
    fontStyle: 'italic',
    textAlign: 'right',
    textShadowColor: 'rgba(0,0,0,0.45)',
    textShadowOffset: { width: 0, height: 1 },
    textShadowRadius: 4,
  },
  sloganUnderline: {
    marginTop: 5,
    width: 108,
    height: 3,
    borderRadius: 2,
    backgroundColor: GOLD,
  },
  brandBlock: {
    alignItems: 'center',
    justifyContent: 'flex-end',
  },
  logo: {
    height: undefined,
  },
  nameRow: {
    flexDirection: 'row',
    alignItems: 'baseline',
    marginTop: 10,
  },
  nameOro: {
    color: GOLD,
    fontSize: 44,
    fontWeight: '800',
    letterSpacing: -0.5,
    textShadowColor: 'rgba(0,0,0,0.4)',
    textShadowOffset: { width: 0, height: 1 },
    textShadowRadius: 4,
  },
  nameConnect: {
    color: WHITE,
    fontSize: 44,
    fontWeight: '800',
    letterSpacing: -0.5,
    textShadowColor: 'rgba(0,0,0,0.4)',
    textShadowOffset: { width: 0, height: 1 },
    textShadowRadius: 4,
  },
  barangayLine: {
    marginTop: 4,
    color: WHITE,
    fontSize: 13,
    fontWeight: '600',
    letterSpacing: 4,
    textAlign: 'center',
  },
  goldDivider: {
    marginTop: 12,
    width: 150,
    height: 4,
    borderRadius: 2,
    backgroundColor: GOLD,
  },
  tagline: {
    marginTop: 14,
    color: WHITE,
    fontSize: 16,
    lineHeight: 22,
    fontWeight: '500',
    textAlign: 'center',
    textShadowColor: 'rgba(0,0,0,0.45)',
    textShadowOffset: { width: 0, height: 1 },
    textShadowRadius: 4,
  },
  // Layered wave: each band shares the hero's 190px bottom curve geometry and is
  // tucked underneath the layer above (negative margin + lower zIndex), so only a
  // curved sliver peeks out. Tops stay hidden behind the upper layer — no straight bars.
  curveBlue: {
    height: CURVE_OVERLAP + BLUE_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: BLUE,
    borderBottomLeftRadius: 190,
    borderBottomRightRadius: 190,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 2,
    elevation: 2,
  },
  curveGold: {
    height: CURVE_OVERLAP + GOLD_PEEK,
    marginHorizontal: -CURVE_OVERHANG,
    backgroundColor: GOLD,
    borderBottomLeftRadius: 190,
    borderBottomRightRadius: 190,
    marginTop: -CURVE_OVERLAP,
    position: 'relative',
    zIndex: 1,
    elevation: 1,
  },
  bottom: {
    flex: 1,
    backgroundColor: WHITE,
    paddingHorizontal: 24,
    paddingTop: 26,
    paddingBottom: 16,
  },
  primaryButton: {
    minHeight: 56,
    borderRadius: 16,
    backgroundColor: NAVY_BUTTON,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 20,
    shadowColor: '#0A2F5C',
    shadowOpacity: 0.22,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 4,
  },
  pressed: {
    opacity: 0.9,
  },
  primaryLabel: {
    flex: 1,
    color: WHITE,
    fontSize: 17,
    fontWeight: '700',
    textAlign: 'center',
  },
  primaryArrow: {
    color: WHITE,
    fontSize: 22,
    fontWeight: '700',
    marginLeft: 8,
  },
  signInRow: {
    marginTop: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    flexWrap: 'wrap',
  },
  signInPrompt: {
    color: MUTED,
    fontSize: 15,
  },
  signInLink: {
    color: GOLD_DARK,
    fontSize: 15,
    fontWeight: '700',
  },
  footerRow: {
    marginTop: 26,
    flexDirection: 'row',
    alignItems: 'center',
  },
  footerLine: {
    flex: 1,
    height: 1,
    backgroundColor: '#CBD5E1',
  },
  footerText: {
    paddingHorizontal: 12,
    color: '#8B9AAF',
    fontSize: 10.5,
    fontWeight: '600',
    letterSpacing: 1.1,
    textAlign: 'center',
  },
})
