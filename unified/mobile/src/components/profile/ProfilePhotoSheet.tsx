import { Ionicons } from '@expo/vector-icons'
import * as ImageManipulator from 'expo-image-manipulator'
import * as ImagePicker from 'expo-image-picker'
import { useState, type ComponentProps } from 'react'
import { ActivityIndicator, Alert, Image, Modal, Pressable, StyleSheet, Text, View } from 'react-native'
import { useSafeAreaInsets } from 'react-native-safe-area-context'

import { border, danger, primary, surface, textPrimary, textSecondary } from '@/src/theme/colors'

type IonIconName = ComponentProps<typeof Ionicons>['name']

type Props = {
  visible: boolean
  hasPhoto: boolean
  /** True while the parent is uploading/removing (disables actions). */
  busy: boolean
  /** Final processed local file URI, ready to upload. */
  onConfirmPhoto: (localUri: string) => void
  onRemovePhoto: () => void
  onClose: () => void
}

/**
 * Bottom sheet for the cosmetic profile avatar. Decoupled from the
 * registration CameraScreen/verification state: uses expo-image-picker
 * directly, then a square-crop preview confirmation before upload.
 */
export function ProfilePhotoSheet({ visible, hasPhoto, busy, onConfirmPhoto, onRemovePhoto, onClose }: Props) {
  const insets = useSafeAreaInsets()
  const [previewUri, setPreviewUri] = useState<string | null>(null)
  const [working, setWorking] = useState(false)

  const disabled = busy || working

  const close = () => {
    if (disabled) return
    setPreviewUri(null)
    onClose()
  }

  const processPicked = async (uri: string) => {
    setWorking(true)
    try {
      // Square-ish, JPEG, bounded size — same manipulateAsync shape as CameraScreen.
      const result = await ImageManipulator.manipulateAsync(
        uri,
        [{ resize: { width: 768 } }],
        { compress: 0.8, format: ImageManipulator.SaveFormat.JPEG }
      )
      setPreviewUri(result.uri)
    } catch {
      Alert.alert('Photo', 'Could not prepare that image. Please try another.')
    } finally {
      setWorking(false)
    }
  }

  const takePhoto = async () => {
    if (disabled) return
    const perm = await ImagePicker.requestCameraPermissionsAsync()
    if (!perm.granted) {
      Alert.alert('Camera permission', 'Allow camera access to take a profile photo. You can still choose from your gallery.')
      return
    }
    const res = await ImagePicker.launchCameraAsync({
      mediaTypes: ImagePicker.MediaTypeOptions.Images,
      allowsEditing: true,
      aspect: [1, 1],
      quality: 0.8,
    })
    if (!res.canceled && res.assets?.[0]?.uri) {
      void processPicked(res.assets[0].uri)
    }
  }

  const chooseFromGallery = async () => {
    if (disabled) return
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync()
    if (!perm.granted) {
      Alert.alert('Gallery permission', 'Allow photo library access to choose a profile photo.')
      return
    }
    const res = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ImagePicker.MediaTypeOptions.Images,
      allowsEditing: true,
      aspect: [1, 1],
      quality: 0.8,
    })
    if (!res.canceled && res.assets?.[0]?.uri) {
      void processPicked(res.assets[0].uri)
    }
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={close}>
      <Pressable style={styles.backdrop} onPress={close} accessibilityLabel="Close photo options" />
      <View style={[styles.sheet, { paddingBottom: 16 + insets.bottom }]}>
        <View style={styles.grabber} />
        {previewUri ? (
          <>
            <Text style={styles.title}>Profile Photo</Text>
            <View style={styles.previewWrap}>
              <Image source={{ uri: previewUri }} style={styles.preview} resizeMode="cover" />
            </View>
            <View style={styles.row}>
              <Pressable
                accessibilityRole="button"
                onPress={() => setPreviewUri(null)}
                disabled={disabled}
                style={({ pressed }) => [styles.cancelBtn, pressed && !disabled && { opacity: 0.9 }]}>
                <Text style={styles.cancelText}>Cancel</Text>
              </Pressable>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Use this photo"
                onPress={() => {
                  const uri = previewUri
                  setPreviewUri(null)
                  onConfirmPhoto(uri)
                }}
                disabled={disabled}
                style={({ pressed }) => [styles.useBtn, disabled && styles.btnDisabled, pressed && !disabled && { opacity: 0.9 }]}>
                <Text style={styles.useText}>Use Photo</Text>
              </Pressable>
            </View>
          </>
        ) : (
          <>
            <Text style={styles.title}>Profile Photo</Text>
            {working ? (
              <View style={styles.workingRow}>
                <ActivityIndicator color={primary} />
                <Text style={styles.workingText}>Preparing image…</Text>
              </View>
            ) : null}
            <SheetOption icon="camera-outline" label="Take Photo" onPress={() => void takePhoto()} disabled={disabled} />
            <SheetOption icon="image-outline" label="Choose from Gallery" onPress={() => void chooseFromGallery()} disabled={disabled} />
            {hasPhoto ? (
              <SheetOption
                icon="trash-outline"
                label="Remove Photo"
                destructive
                onPress={onRemovePhoto}
                disabled={disabled}
              />
            ) : null}
            <SheetOption icon="close-outline" label="Cancel" onPress={close} disabled={disabled} />
          </>
        )}
      </View>
    </Modal>
  )
}

function SheetOption({
  icon,
  label,
  onPress,
  disabled,
  destructive,
}: {
  icon: IonIconName
  label: string
  onPress: () => void
  disabled: boolean
  destructive?: boolean
}) {
  const color = destructive ? danger : textPrimary
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={onPress}
      disabled={disabled}
      style={({ pressed }) => [styles.option, disabled && styles.btnDisabled, pressed && !disabled && { opacity: 0.9 }]}>
      <Ionicons name={icon} size={22} color={destructive ? danger : primary} />
      <Text style={[styles.optionText, { color }]}>{label}</Text>
    </Pressable>
  )
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(10, 22, 40, 0.5)' },
  sheet: {
    backgroundColor: surface,
    borderTopLeftRadius: 24,
    borderTopRightRadius: 24,
    paddingHorizontal: 20,
    paddingTop: 8,
  },
  grabber: { width: 44, height: 4, borderRadius: 2, backgroundColor: border, alignSelf: 'center', marginBottom: 8 },
  title: { color: textPrimary, fontSize: 18, fontWeight: '800', marginBottom: 8, textAlign: 'center' },
  workingRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, paddingVertical: 8 },
  workingText: { color: textSecondary, fontSize: 14 },
  option: {
    minHeight: 56,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    paddingHorizontal: 8,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: border,
  },
  optionText: { fontSize: 16, fontWeight: '600' },
  btnDisabled: { opacity: 0.5 },
  previewWrap: { alignItems: 'center', paddingVertical: 12 },
  preview: { width: 200, height: 200, borderRadius: 100, backgroundColor: '#EAF2FF' },
  row: { flexDirection: 'row', gap: 10, marginTop: 4 },
  cancelBtn: {
    flex: 1,
    minHeight: 52,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: primary,
    backgroundColor: surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cancelText: { color: primary, fontSize: 16, fontWeight: '700' },
  useBtn: {
    flex: 2,
    minHeight: 52,
    borderRadius: 12,
    backgroundColor: primary,
    alignItems: 'center',
    justifyContent: 'center',
  },
  useText: { color: '#FFFFFF', fontSize: 16, fontWeight: '700' },
})
