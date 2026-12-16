import * as ImageManipulator from 'expo-image-manipulator';
import { prepareIdentityImage, resizeIdentityImage, type IdentityImageDiagnostic, type PreparedIdentityImage } from '@/src/utils/identityImage';

function report(event: IdentityImageDiagnostic) {
  if (__DEV__) console.info('[identity-image-preparation]', event);
}

// Metadata only; image/base64 bytes never enter context, storage or logs.
const prepared = new Map<string, PreparedIdentityImage>();
export function clearPreparedIdentityImages() { prepared.clear(); }
export async function prepareIdentityUpload(uri: string): Promise<PreparedIdentityImage> {
  const cached = prepared.get(uri);
  if (cached) return cached;
  const image = await prepareIdentityImage(uri, async (original, edge, compress) => {
    let context: ImageManipulator.ImageManipulatorContext | undefined;
    const references: ImageManipulator.ImageRef[] = [];
    let stage: 'decode' | 'resize' | 'jpeg-save' = 'decode';
    try {
      context = ImageManipulator.ImageManipulator.manipulate(original);
      let bitmap = await context.renderAsync();
      references.push(bitmap);
      // Choose the axis from the very bitmap Expo resizes, after native EXIF
      // decoding. Image.getSize can report the opposite orientation on Android.
      const [action] = resizeIdentityImage(bitmap, edge);
      report({ stage, width: bitmap.width, height: bitmap.height, edge });
      if (action) {
        stage = 'resize';
        context.resize(action.resize);
        bitmap = await context.renderAsync();
        references.push(bitmap);
        report({ stage, width: bitmap.width, height: bitmap.height, edge });
      }
      stage = 'jpeg-save';
      const result = await bitmap.saveAsync({ compress, format: ImageManipulator.SaveFormat.JPEG, base64: true });
      report({ stage });
      return result;
    } catch (error) {
      report({ stage, reason: 'native-failure' });
      throw error; // The policy replaces native exceptions with a safe message.
    } finally {
      // Explicitly release native pixel buffers on success and on every failure.
      for (const reference of [...references.reverse(), context]) {
        try { reference?.release(); }
        catch { report({ stage: 'release', reason: 'native-failure' }); }
      }
    }
  }, report);
  if (prepared.size >= 8) prepared.clear();
  prepared.set(uri, image);
  prepared.set(image.uri, image);
  return image;
}
