/**
 * Private file storage.
 *
 * Everything this system stores is sensitive: government ID images, selfies
 * submitted as verification evidence, complaint photographs that may show
 * people or property, and issued barangay documents. The rules here follow
 * from that:
 *
 *   - the bucket is private and no object is ever made publicly readable;
 *   - no presigned URL is issued. A presigned link is a bearer credential that
 *     outlives the authorization check and can be forwarded; instead every read
 *     goes through an authenticated endpoint that re-checks who is asking;
 *   - a file's type is decided by inspecting its bytes, never by trusting the
 *     declared Content-Type or the filename, so an executable cannot be stored
 *     and later served as an image;
 *   - the stored key never contains any part of a caller-supplied filename.
 */
import { DeleteObjectCommand, GetObjectCommand, PutObjectCommand, S3Client } from "@aws-sdk/client-s3";
import { env } from "../config/env.ts";
import { badRequest, notFound, serviceUnavailable } from "../errors/AppError.ts";
import { sha256Hex } from "../utils/crypto.ts";

// Credentials, endpoint and region arrive as injected AWS_* environment
// variables. They stay on the backend and are never sent to a client.
const s3 = new S3Client({ forcePathStyle: true });

/** Where an object lives. One namespace per kind of evidence. */
export const NAMESPACES = {
  profilePhoto: "profile-photos",
  complaintEvidence: "complaint-evidence",
  verificationSelfie: "verification-selfies",
  verificationId: "verification-ids",
  documentPdf: "document-pdfs",
} as const;

export type Namespace = (typeof NAMESPACES)[keyof typeof NAMESPACES];

const ALL_NAMESPACES: readonly string[] = Object.values(NAMESPACES);

/** Image types accepted as evidence or as a profile photo. */
const IMAGE_TYPES: Record<string, { extension: string; matches: (b: Uint8Array) => boolean }> = {
  "image/jpeg": {
    extension: "jpg",
    matches: (b) => b.length > 3 && b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff,
  },
  "image/png": {
    extension: "png",
    matches: (b) =>
      b.length > 8 &&
      b[0] === 0x89 && b[1] === 0x50 && b[2] === 0x4e && b[3] === 0x47 &&
      b[4] === 0x0d && b[5] === 0x0a && b[6] === 0x1a && b[7] === 0x0a,
  },
  "image/webp": {
    extension: "webp",
    matches: (b) =>
      b.length > 12 &&
      String.fromCharCode(b[0], b[1], b[2], b[3]) === "RIFF" &&
      String.fromCharCode(b[8], b[9], b[10], b[11]) === "WEBP",
  },
};

/**
 * The real type of an upload, from its leading bytes.
 *
 * Returns null when the bytes match nothing accepted, which the callers treat
 * as a rejected upload rather than storing an unknown file.
 */
export function detectImageType(bytes: Uint8Array): { contentType: string; extension: string } | null {
  for (const [contentType, spec] of Object.entries(IMAGE_TYPES)) {
    if (spec.matches(bytes)) return { contentType, extension: spec.extension };
  }
  return null;
}

export function isPdf(bytes: Uint8Array): boolean {
  return (
    bytes.length > 5 &&
    String.fromCharCode(bytes[0], bytes[1], bytes[2], bytes[3], bytes[4]) === "%PDF-"
  );
}

/**
 * Validates a stored key before it is used in a request.
 *
 * Keys come from the database, but a key that reached the database through an
 * older code path is still input as far as this function is concerned. Only a
 * known namespace, and only safe characters: no traversal, no absolute path.
 */
export function assertValidKey(key: string, namespace?: Namespace): void {
  if (
    typeof key !== "string" ||
    key.length === 0 ||
    key.length > 400 ||
    key.includes("..") ||
    key.startsWith("/") ||
    !/^[a-z0-9-]+(?:\/[A-Za-z0-9._-]+)+$/.test(key)
  ) {
    throw badRequest("That file reference is not valid.");
  }
  const prefix = key.slice(0, key.indexOf("/"));
  if (!ALL_NAMESPACES.includes(prefix)) throw badRequest("That file reference is not valid.");
  if (namespace && prefix !== namespace) throw badRequest("That file reference is not valid.");
}

export type StoredFile = {
  key: string;
  contentType: string;
  sizeBytes: number;
  /** Lets a caller prove later that the bytes it stored are the bytes it reads. */
  sha256: string;
};

/**
 * Stores an image under a generated key.
 *
 * `scope` groups objects (a user id, a complaint id). It is checked here rather
 * than interpolated blindly, because it becomes part of the key.
 */
export async function putImage(input: {
  namespace: Namespace;
  scope: string | number;
  bytes: Uint8Array;
}): Promise<StoredFile> {
  if (input.bytes.length === 0) throw badRequest("The uploaded file is empty.");
  if (input.bytes.length > env.maxUploadBytes) {
    throw badRequest(
      `Upload a file of at most ${Math.floor(env.maxUploadBytes / 1_000_000)} MB.`,
    );
  }

  const detected = detectImageType(input.bytes);
  if (!detected) throw badRequest("Upload a JPEG, PNG or WebP image.");

  const scope = String(input.scope);
  if (!/^[A-Za-z0-9_-]{1,64}$/.test(scope)) throw badRequest("That upload target is not valid.");

  const key = `${input.namespace}/${scope}/${crypto.randomUUID()}.${detected.extension}`;
  return putBytes(key, input.bytes, detected.contentType);
}

/** Stores already-generated bytes (a PDF this system produced) at a known key. */
export async function putBytes(
  key: string,
  bytes: Uint8Array,
  contentType: string,
): Promise<StoredFile> {
  assertValidKey(key);
  try {
    await s3.send(
      new PutObjectCommand({
        Bucket: env.storageBucket,
        Key: key,
        Body: bytes,
        ContentType: contentType,
        // Stops a browser from reinterpreting the bytes as something else.
        ContentDisposition: "attachment",
      }),
    );
  } catch (cause) {
    // Never report a stored file when the write did not complete.
    throw serviceUnavailable("The file could not be stored. Please try again.", cause);
  }
  return { key, contentType, sizeBytes: bytes.length, sha256: sha256Hex(bytes) };
}

export type FetchedFile = { body: Uint8Array; contentType: string; sizeBytes: number };

/**
 * Reads an object for an already-authorized caller.
 *
 * Authorization is the caller's job and happens before this is reached; this
 * function only guards the key itself.
 */
export async function readObject(key: string, namespace?: Namespace): Promise<FetchedFile> {
  assertValidKey(key, namespace);
  try {
    const result = await s3.send(
      new GetObjectCommand({ Bucket: env.storageBucket, Key: key }),
    );
    if (!result.Body) throw notFound("That file is no longer available.");
    const body = await result.Body.transformToByteArray();
    return {
      body,
      contentType: result.ContentType ?? "application/octet-stream",
      sizeBytes: body.length,
    };
  } catch (cause) {
    if (cause instanceof Error && /NoSuchKey|NotFound/i.test(cause.name)) {
      throw notFound("That file is no longer available.");
    }
    throw cause;
  }
}

/**
 * Deletes an object.
 *
 * Only used where the database row that referenced it is going away in the
 * same operation; evidence attached to a live record is never deleted.
 */
export async function deleteObject(key: string, namespace?: Namespace): Promise<void> {
  assertValidKey(key, namespace);
  await s3.send(new DeleteObjectCommand({ Bucket: env.storageBucket, Key: key }));
}

/**
 * Response headers for streaming a private file back to its authorized reader.
 *
 * no-store keeps the image out of shared caches, and the sandbox CSP stops an
 * SVG or HTML payload that slipped past type detection from executing.
 */
export function privateFileHeaders(contentType: string, sizeBytes: number): Record<string, string> {
  return {
    "Content-Type": contentType,
    "Content-Length": String(sizeBytes),
    "Cache-Control": "no-store, private",
    "Content-Security-Policy": "default-src 'none'; sandbox",
    "X-Content-Type-Options": "nosniff",
    "Content-Disposition": "inline",
  };
}
