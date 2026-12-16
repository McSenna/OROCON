import { Directory, File, Paths } from 'expo-file-system';
import * as ImageManipulator from 'expo-image-manipulator';
import { prepareIdentityImage, resizeIdentityImage } from '@/src/utils/identityImage';
import { validDimensions, validLocalUri, validateImage, type CaptureImage } from './captureImagePolicy';
import type { CaptureSource } from './captureProfiles';

export const CACHE_NAME = 'oroconnect-b1-synthetic';
const OWN_NAME = /^b1_[a-f0-9]{24}_[0-9]+\.jpg$/;
export interface CaptureStorage {
  root: string; cache: string;
  initialize(): void;
  list(): string[];
  exists(uri: string): boolean;
  copy(from: string, to: string): void;
  remove(uri: string): void;
  size(uri: string): number;
}
export type Encoder = (uri: string, edge: number, quality: number,
  generated: (uri: string) => void) => Promise<{ uri: string; base64?: string; width: number; height: number }>;
export function nativeStorage(cacheName: typeof CACHE_NAME | 'oroconnect-kyc-synthetic' | 'oroconnect-manual-face' = CACHE_NAME): CaptureStorage {
  if (![CACHE_NAME, 'oroconnect-kyc-synthetic', 'oroconnect-manual-face'].includes(cacheName)) throw new Error('Unsafe cache');
  const root = new Directory(Paths.cache, cacheName);
  return {
    root: root.uri.replace(/\/$/, ''), cache: Paths.cache.uri.replace(/\/$/, ''),
    initialize() { if (!root.exists) root.create({ intermediates: false, idempotent: false }); },
    list() { return root.list().map(item => { if (!(item instanceof File)) throw new Error('Unsafe cache entry'); return item.uri; }); },
    exists: uri => new File(uri).exists,
    copy: (from, to) => { if (new File(to).exists) throw new Error('Cache collision'); new File(from).copy(new File(to)); },
    remove: uri => { const file = new File(uri); if (file.exists) file.delete(); },
    size: uri => new File(uri).size,
  };
}
export const nativeEncoder: Encoder = async (uri, edge, quality, generated) => {
  let context: ImageManipulator.ImageManipulatorContext | undefined;
  const refs: ImageManipulator.ImageRef[] = [];
  try {
    context = ImageManipulator.ImageManipulator.manipulate(uri);
    let bitmap = await context.renderAsync(); refs.push(bitmap);
    if (!validDimensions(bitmap.width, bitmap.height)) throw new Error('Invalid dimensions');
    const [action] = resizeIdentityImage(bitmap, edge);
    if (action) { context.resize(action.resize); bitmap = await context.renderAsync(); refs.push(bitmap); }
    const encoded = await bitmap.saveAsync({ compress: quality, format: ImageManipulator.SaveFormat.JPEG, base64: true });
    generated(encoded.uri);
    return encoded;
  } finally {
    let failed = false;
    for (const ref of [...refs.reverse(), context]) {
      try { ref?.release(); } catch { failed = true; }
    }
    if (failed) throw new Error('Native image release failed');
  }
};

// Only this B1 instance's copies and exact native outputs can be deleted.
// Arbitrary source URIs and gallery originals never enter the owned set.
export class CaptureFiles {
  private owned = new Set<string>();
  private serial = 0;
  private prefix = Array.from({ length: 24 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
  failed = false;
  constructor(private storage: CaptureStorage, private encode: Encoder = nativeEncoder) {}
  private own(uri: string) {
    const start = this.storage.root + '/';
    return validLocalUri(uri) && uri.startsWith(start) && OWN_NAME.test(uri.slice(start.length));
  }
  initialize() {
    try {
      this.storage.initialize();
      const entries = this.storage.list();
      if (entries.some(uri => !this.own(uri))) throw new Error('Unexpected cache entry');
      for (const uri of entries) this.storage.remove(uri);
    } catch { this.failed = true; throw new Error('Temporary image cleanup failed. Exit this test flow.'); }
  }
  clear() {
    try { for (const uri of [...this.owned]) this.discard(uri); }
    catch { this.failed = true; throw new Error('Temporary image cleanup failed. Exit this test flow.'); }
  }
  discard(uri: string) {
    if (!this.owned.has(uri) || !this.own(uri)) { this.failed = true; throw new Error('Unsafe temporary image reference.'); }
    try { this.storage.remove(uri); this.owned.delete(uri); }
    catch { this.failed = true; throw new Error('Temporary image cleanup failed. Exit this test flow.'); }
  }
  /** Native upload may reference only a currently owned, unchanged prepared copy. */
  ownsForUpload(image: CaptureImage): boolean {
    if (this.failed || !validateImage(image) || !this.owned.has(image.uri) || !this.own(image.uri)) return false;
    try { return this.storage.exists(image.uri) && this.storage.size(image.uri) === image.bytes; }
    catch { return false; }
  }
  async prepare(uri: unknown, source: CaptureSource, side: 'front' | 'back' = 'front'): Promise<CaptureImage> {
    if (this.failed || !validLocalUri(uri) || !['camera', 'gallery'].includes(source)) throw new Error('Choose a synthetic camera or gallery image.');
    const scratch = new Set<string>(); let output: string | null = null;
    let dimensions: { width: number; height: number } | null = null;
    try {
      const image = await prepareIdentityImage(uri, async (input, edge, quality) => {
        const result = await this.encode(input, edge, quality, generated => {
          // ImageManipulator output only. Never erase an input, another owned flow,
          // or a gallery original even if a broken native adapter returns it.
          if (generated === uri || !validLocalUri(generated)
            || !generated.startsWith(this.storage.cache + '/ImageManipulator/')) throw new Error('Unsafe native output');
          scratch.add(generated);
        });
        if (!scratch.has(result.uri)) throw new Error('Untracked native output');
        dimensions = { width: result.width, height: result.height };
        return result;
      });
      output = this.storage.root + '/b1_' + this.prefix + '_' + (++this.serial) + '.jpg';
      if (this.storage.exists(output)) throw new Error('Cache collision');
      // Register before copy so a partial copy is also cleaned on failure.
      this.owned.add(output);
      this.storage.copy(image.uri, output);
      const actualBytes = this.storage.size(output);
      if (actualBytes !== image.bytes) throw new Error('Image byte count changed');
      const d = dimensions as { width: number; height: number } | null;
      const result = { uri: output, source, side, bytes: actualBytes, width: d?.width ?? 0, height: d?.height ?? 0 };
      if (!validateImage(result)) throw new Error('Invalid prepared image');
      return result;
    } catch {
      if (output && this.owned.has(output)) {
        try { this.discard(output); } catch { this.failed = true; }
      }
      throw new Error(this.failed ? 'Temporary image cleanup failed. Exit this test flow.' : 'Could not prepare this image. Choose a JPEG/PNG image or recapture it.');
    } finally {
      try { for (const path of scratch) this.storage.remove(path); }
      catch { this.failed = true; throw new Error('Temporary image cleanup failed. Exit this test flow.'); }
    }
  }
}
