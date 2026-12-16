import type { NativeStackScreenProps } from '@react-navigation/native-stack'
import { CameraView, useCameraPermissions } from 'expo-camera'
import React, { useEffect, useRef, useState } from 'react'
import {
  Animated,
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native'
import { SafeAreaView } from 'react-native-safe-area-context'

import { useRegistration } from '@/src/context/RegistrationContext'
import type { RootStackParamList } from '@/src/navigation/types'

type Props = NativeStackScreenProps<RootStackParamList, 'LivenessCheck'>

type Step = {
  key: string
  title: string
  instruction: string
  cta: string
}

const STEPS: Step[] = [
  { key: 'blink', title: 'Blink', instruction: 'Blink your eyes naturally', cta: 'Blink complete' },
  { key: 'left', title: 'Look Left', instruction: 'Slowly turn your head to the left', cta: 'Left turn complete' },
  { key: 'right', title: 'Look Right', instruction: 'Slowly turn your head to the right', cta: 'Right turn complete' },
  { key: 'smile', title: 'Smile', instruction: 'Give a clear, natural smile', cta: 'Smile complete' },
]

export default function LivenessCheckScreen({ navigation, route }: Props) {
  const flow = route.params?.flow ?? 'registration'
  const { setLivenessPassed } = useRegistration()
  const [permission, requestPermission] = useCameraPermissions()
  const [index, setIndex] = useState(0)
  const [busy, setBusy] = useState(false)
  const [cameraReady, setCameraReady] = useState(false)

  const cardFade = useRef(new Animated.Value(0)).current
  const ringPulse = useRef(new Animated.Value(1)).current

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(ringPulse, { toValue: 1.03, duration: 900, useNativeDriver: true }),
        Animated.timing(ringPulse, { toValue: 1, duration: 900, useNativeDriver: true }),
      ])
    )
    loop.start()
    return () => loop.stop()
  }, [ringPulse])

  useEffect(() => {
    cardFade.setValue(0)
    Animated.timing(cardFade, { toValue: 1, duration: 280, useNativeDriver: true }).start()
  }, [index, cardFade])

  async function confirmStep() {
    if (busy || !cameraReady) return
    setBusy(true)
    await new Promise((r) => setTimeout(r, 420))
    const next = index + 1
    if (next >= STEPS.length) {
      setLivenessPassed(true)
      if (flow === 'registration') {
        navigation.reset({
          index: 0,
          routes: [{ name: 'Register', params: { livenessPassed: true } }],
        })
      } else {
        navigation.goBack()
      }
      setBusy(false)
      return
    }
    setIndex(next)
    setBusy(false)
  }

  const step = STEPS[index]
  const progress = (index / STEPS.length) * 100

  if (!permission) {
    return (
      <SafeAreaView style={styles.safe}>
        <Text style={styles.muted}>Checking camera permission…</Text>
      </SafeAreaView>
    )
  }

  if (!permission.granted) {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={styles.permissionPanel}>
          <Text style={styles.permissionTitle}>Camera access required</Text>
          <Text style={styles.permissionBody}>
            The guided capture check uses your front camera for the full session. It is not biometric proof.
          </Text>
          <Pressable style={styles.primaryBtn} onPress={() => void requestPermission()}>
            <Text style={styles.primaryBtnText}>Grant permission</Text>
          </Pressable>
          <Pressable style={styles.linkBtn} onPress={() => navigation.goBack()}>
            <Text style={styles.linkText}>Go back</Text>
          </Pressable>
        </View>
      </SafeAreaView>
    )
  }

  return (
    <View style={styles.root}>
      <CameraView
        style={StyleSheet.absoluteFill}
        facing="front"
        onCameraReady={() => setCameraReady(true)}
      />

      <View style={styles.dim} pointerEvents="none" />
      <Animated.View style={[styles.faceRing, { transform: [{ scale: ringPulse }] }]} pointerEvents="none" />

      <SafeAreaView style={styles.overlay} edges={['top', 'bottom']}>
        <View style={styles.topBar}>
          <Pressable onPress={() => navigation.goBack()} hitSlop={12}>
            <Text style={styles.backText}>← Back</Text>
          </Pressable>
          <Text style={styles.kicker}>Capture check</Text>
          <View style={{ width: 52 }} />
        </View>

        <View style={styles.progressTrack}>
          <View style={[styles.progressFill, { width: `${progress}%` }]} />
        </View>
        <Text style={styles.progressLabel}>
          Step {Math.min(index + 1, STEPS.length)} of {STEPS.length}
        </Text>

        <View style={styles.stepList}>
          {STEPS.map((s, i) => {
            const done = i < index
            const active = i === index
            return (
              <View key={s.key} style={styles.stepRow}>
                <Text style={[styles.stepMark, done && styles.stepDone, active && styles.stepActive]}>
                  {done ? '✓' : active ? '●' : '○'}
                </Text>
                <Text style={[styles.stepName, done && styles.stepDone, active && styles.stepActiveText]}>
                  {s.title}
                </Text>
              </View>
            )
          })}
        </View>

        <View style={{ flex: 1 }} />

        <Animated.View style={[styles.instructionCard, { opacity: cardFade }]}>
          <Text style={styles.instructionLabel}>Now</Text>
          <Text style={styles.instructionTitle}>{step.instruction}</Text>
          <Pressable
            disabled={busy || !cameraReady}
            style={({ pressed }) => [
              styles.primaryBtn,
              (pressed || busy || !cameraReady) && { opacity: 0.85 },
            ]}
            onPress={() => void confirmStep()}
          >
            <Text style={styles.primaryBtnText}>
              {!cameraReady ? 'Preparing camera…' : busy ? 'Processing…' : step.cta}
            </Text>
          </Pressable>
        </Animated.View>
      </SafeAreaView>
    </View>
  )
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#000' },
  safe: { flex: 1, backgroundColor: '#0A1628', padding: 18 },
  muted: { color: '#8A9BB5', padding: 16 },
  dim: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(10, 22, 40, 0.28)',
  },
  faceRing: {
    position: 'absolute',
    alignSelf: 'center',
    top: '22%',
    width: 260,
    height: 260,
    borderRadius: 999,
    borderWidth: 3,
    borderColor: 'rgba(200,146,42,0.95)',
    shadowColor: '#C8922A',
    shadowOpacity: 0.35,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 0 },
  },
  overlay: {
    flex: 1,
    paddingHorizontal: 18,
  },
  topBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingTop: 4,
    marginBottom: 12,
  },
  backText: { color: '#F0EAD6', fontSize: 15, fontWeight: '700' },
  kicker: {
    color: '#C8922A',
    fontSize: 13,
    fontWeight: '800',
    letterSpacing: 0.5,
    textTransform: 'uppercase',
  },
  progressTrack: {
    height: 6,
    borderRadius: 999,
    backgroundColor: 'rgba(15,32,64,0.65)',
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: 'rgba(200,146,42,0.2)',
  },
  progressFill: {
    height: '100%',
    backgroundColor: '#C8922A',
    borderRadius: 999,
  },
  progressLabel: {
    marginTop: 8,
    color: '#8A9BB5',
    fontSize: 12,
    fontWeight: '600',
    textAlign: 'center',
  },
  stepList: {
    marginTop: 14,
    padding: 12,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: 'rgba(200,146,42,0.22)',
    backgroundColor: 'rgba(15,32,64,0.72)',
    gap: 8,
  },
  stepRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  stepMark: { width: 22, textAlign: 'center', color: '#8A9BB5', fontWeight: '900' },
  stepActive: { color: '#C8922A' },
  stepDone: { color: '#22C55E' },
  stepName: { color: '#F0EAD6', fontSize: 14, fontWeight: '600' },
  stepActiveText: { color: '#C8922A' },
  instructionCard: {
    marginBottom: 8,
    padding: 16,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: 'rgba(200,146,42,0.28)',
    backgroundColor: 'rgba(15,32,64,0.88)',
    gap: 10,
  },
  instructionLabel: {
    color: '#C8922A',
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 0.8,
    textTransform: 'uppercase',
  },
  instructionTitle: {
    color: '#F0EAD6',
    fontSize: 22,
    fontWeight: '900',
    lineHeight: 28,
  },
  primaryBtn: {
    backgroundColor: '#C8922A',
    paddingVertical: 14,
    borderRadius: 14,
    alignItems: 'center',
  },
  primaryBtnText: { color: '#0A1628', fontSize: 16, fontWeight: '900' },
  permissionPanel: { flex: 1, justifyContent: 'center', gap: 12, padding: 18 },
  permissionTitle: { color: '#F0EAD6', fontSize: 22, fontWeight: '800' },
  permissionBody: { color: '#8A9BB5', fontSize: 14, lineHeight: 20 },
  linkBtn: { paddingVertical: 10, alignItems: 'center' },
  linkText: { color: '#8A9BB5', fontSize: 14, fontWeight: '700' },
})
