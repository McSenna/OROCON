/**
 * Reading text from a photographed government ID.
 *
 * OCR here is a convenience that pre-fills a form. It is never evidence. Three
 * rules follow from that, and none of them bend:
 *
 *   1. No result is ever invented. With no OCR provider configured, this
 *      service says extraction is unavailable and returns empty fields, so the
 *      resident types their details and a reviewer sees what they typed. It
 *      does not guess a name from a filename or echo back what was submitted
 *      as though a document had been read.
 *   2. Extracted text is never treated as verified. `authenticity_verified` is
 *      always false: reading characters off a card says nothing about whether
 *      the card is genuine.
 *   3. Whatever happens is logged, including failures, so the OCR analytics
 *      screens show what the system really did.
 */
import { withTransaction } from "../database/transaction.ts";
import { pool, type Queryable } from "../database/pool.ts";
import { badRequest, notFound, rateLimited, validationFailed } from "../errors/AppError.ts";
import * as audit from "../repositories/auditRepository.ts";
import { SUPPORTED_ID_TYPES } from "../config/constants.ts";
import { detectImageType } from "./storageService.ts";
import type { OcrLogRow } from "../types/models.ts";

/** Max OCR attempts per account (or per guest registration key) each minute. */
const RATE_LIMIT_PER_MINUTE = 12;
const MAX_IMAGE_BYTES = 5_000_000;

export type ExtractedFields = {
  full_name: string;
  address: string;
  birthdate: string;
  id_number: string;
};

export const EMPTY_FIELDS: ExtractedFields = {
  full_name: "",
  address: "",
  birthdate: "",
  id_number: "",
};

export type DocumentValidation = {
  outcome: "content_recognized" | "content_not_recognized" | "extraction_unavailable";
  recognized_type: string;
  /**
   * Always false. This system does not authenticate government documents, and
   * must never report that it has.
   */
  authenticity_verified: false;
};

export type OcrResult = {
  success: boolean;
  message: string;
  data: ExtractedFields;
  confidence: "high" | "medium" | "low";
  raw_text: string;
  processing_time_ms: number | null;
  document_validation: DocumentValidation;
};

/**
 * Whether an OCR provider is configured.
 *
 * Nothing is wired by default. When a provider is added it must return text it
 * actually read from the image; a model asked to "fill in" plausible details
 * is not an OCR provider and must not be used as one.
 */
export function isOcrConfigured(): boolean {
  return (process.env.OCR_PROVIDER ?? "none").trim().toLowerCase() !== "none";
}

/**
 * Parses recognized text into form fields.
 *
 * Conservative on purpose: a field that cannot be read with confidence stays
 * empty so the resident fills it in, rather than being filled with a wrong
 * value that then looks like it came off the card.
 */
export function parseIdentityText(rawText: string): ExtractedFields {
  const text = rawText.replace(/\r\n?/g, "\n");
  const lines = text
    .split("\n")
    .map((line) => line.trim().replace(/[\p{Z}\s]+/gu, " "))
    .filter((line) => line !== "");

  const fields: ExtractedFields = { ...EMPTY_FIELDS };

  const labelled = (pattern: RegExp): string => {
    for (const line of lines) {
      const match = line.match(pattern);
      if (match?.[1]) return match[1].trim();
    }
    return "";
  };

  fields.full_name = labelled(/(?:name|pangalan)\s*[:#-]\s*(.+)$/i);
  fields.address = labelled(/(?:address|tirahan)\s*[:#-]\s*(.+)$/i);
  fields.id_number = labelled(
    /(?:id\s*(?:no|number)|license\s*no|pcn)\s*[:#-]\s*([A-Za-z0-9-]{4,})$/i,
  );

  // Birthdates appear in several layouts on Philippine IDs. Only an
  // unambiguous, real calendar date is accepted.
  const birthLine =
    labelled(/(?:date\s*of\s*birth|birth\s*date|petsa\s*ng\s*kapanganakan|dob)\s*[:#-]\s*(.+)$/i) ||
    "";
  fields.birthdate = normalizeBirthdate(birthLine);

  return fields;
}

const MONTHS: Record<string, string> = {
  jan: "01", feb: "02", mar: "03", apr: "04", may: "05", jun: "06",
  jul: "07", aug: "08", sep: "09", oct: "10", nov: "11", dec: "12",
};

/** Returns YYYY-MM-DD, or '' when the text is not an unambiguous real date. */
export function normalizeBirthdate(value: string): string {
  const text = value.trim();
  if (text === "") return "";

  let year: number | null = null;
  let month: number | null = null;
  let day: number | null = null;

  const iso = text.match(/\b(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})\b/);
  const named = text.match(/\b([A-Za-z]{3,9})\.?\s+(\d{1,2}),?\s+(\d{4})\b/);
  const numeric = text.match(/\b(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})\b/);

  if (iso) {
    year = Number(iso[1]);
    month = Number(iso[2]);
    day = Number(iso[3]);
  } else if (named) {
    const key = named[1].slice(0, 3).toLowerCase();
    if (!MONTHS[key]) return "";
    year = Number(named[3]);
    month = Number(MONTHS[key]);
    day = Number(named[2]);
  } else if (numeric) {
    const first = Number(numeric[1]);
    const second = Number(numeric[2]);
    // A day/month pair that could be read either way is not unambiguous, so
    // it is left to the resident rather than guessed.
    if (first <= 12 && second <= 12 && first !== second) return "";
    year = Number(numeric[3]);
    month = first <= 12 ? first : second;
    day = first <= 12 ? second : first;
  } else {
    return "";
  }

  if (!year || !month || !day) return "";
  const padded = `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  const parsed = new Date(`${padded}T00:00:00Z`);
  if (Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== padded) return "";

  const today = new Date().toISOString().slice(0, 10);
  if (padded > today || year < 1900) return "";
  return padded;
}

/**
 * Extracts identity fields from an uploaded ID image.
 *
 * `subjectKey` scopes the rate limit: an account id for a signed-in resident,
 * or an opaque registration key for the guest path. The image itself is not
 * stored here — verification intake stores evidence under its own authority.
 */
export async function extractIdentityDocument(input: {
  bytes: Uint8Array;
  idType: string;
  userId: number | null;
  subjectKey: string;
}): Promise<OcrResult> {
  if (!(SUPPORTED_ID_TYPES as readonly string[]).includes(input.idType)) {
    throw validationFailed("Choose a supported government ID type.", {
      id_type: "Choose a National ID, driver's licence or postal ID.",
    });
  }
  if (input.bytes.length === 0) throw badRequest("Attach a photo of your ID.");
  if (input.bytes.length > MAX_IMAGE_BYTES) {
    throw badRequest("Upload an ID image of at most 5 MB.");
  }
  const detected = detectImageType(input.bytes);
  if (!detected || detected.contentType === "image/webp") {
    // The legacy intake accepted JPEG and PNG only; keeping that narrow for a
    // document photo also keeps the reviewer's view predictable.
    throw badRequest("Upload the ID photo as a JPEG or PNG image.");
  }

  const attempts = await withTransaction((client) =>
    audit.countAndRecordAttempt(client, "ocr_extract", input.subjectKey, 60),
  );
  if (attempts >= RATE_LIMIT_PER_MINUTE) {
    throw rateLimited("Too many extraction attempts. Wait a minute and try again.");
  }

  const startedAt = Date.now();

  if (!isOcrConfigured()) {
    // No provider: say so plainly and return nothing. Any value here would be
    // a value no document produced.
    await recordOcrLog({
      userId: input.userId,
      idType: input.idType,
      fields: EMPTY_FIELDS,
      confidence: "low",
      rawText: null,
      processingTimeMs: Date.now() - startedAt,
      status: "failed",
    });

    return {
      success: false,
      message:
        "Automatic text reading is not available. Please type the details from your ID; a barangay administrator will check them against your uploaded photo.",
      data: EMPTY_FIELDS,
      confidence: "low",
      raw_text: "",
      processing_time_ms: Date.now() - startedAt,
      document_validation: {
        outcome: "extraction_unavailable",
        recognized_type: input.idType,
        authenticity_verified: false,
      },
    };
  }

  // A configured provider is called here. It must return text read from the
  // supplied image; this service does not accept a provider that generates
  // fields without reading them.
  const provider = await runConfiguredProvider(input.bytes, input.idType);
  const fields = parseIdentityText(provider.rawText);
  const filled = Object.values(fields).filter((v) => v !== "").length;
  const confidence: "high" | "medium" | "low" =
    provider.rawText.trim() === "" ? "low" : filled >= 3 ? "high" : filled >= 1 ? "medium" : "low";
  const processingTimeMs = Date.now() - startedAt;

  await recordOcrLog({
    userId: input.userId,
    idType: input.idType,
    fields,
    confidence,
    rawText: provider.rawText,
    processingTimeMs,
    status: filled > 0 ? "success" : "failed",
  });

  return {
    success: filled > 0,
    message:
      filled > 0
        ? "Details were read from your ID. Check every field before continuing."
        : "Nothing could be read from that photo. Please type the details from your ID.",
    data: fields,
    confidence,
    raw_text: provider.rawText,
    processing_time_ms: processingTimeMs,
    document_validation: {
      outcome: filled > 0 ? "content_recognized" : "content_not_recognized",
      recognized_type: input.idType,
      authenticity_verified: false,
    },
  };
}

/**
 * Calls the configured OCR provider.
 *
 * Unimplemented on purpose: adding one is a deliberate decision about which
 * third party sees residents' government IDs, and about the data-privacy
 * consequences of sending them. Until that decision is made and recorded, the
 * unconfigured path above is the only path, and it tells the truth.
 */
async function runConfiguredProvider(
  _bytes: Uint8Array,
  _idType: string,
): Promise<{ rawText: string }> {
  throw badRequest(
    "An OCR provider is named in the configuration but no integration is installed. Set OCR_PROVIDER=none to use manual entry.",
  );
}

async function recordOcrLog(input: {
  userId: number | null;
  idType: string;
  fields: ExtractedFields;
  confidence: "high" | "medium" | "low";
  rawText: string | null;
  processingTimeMs: number;
  status: "success" | "failed";
  client?: Queryable;
}): Promise<void> {
  const db = input.client ?? pool;
  await db.query(
    `INSERT INTO ocr_logs
       (user_id, id_type, extracted_name, extracted_address, extracted_birthdate,
        extracted_id_number, confidence, raw_text, image_path, processing_time_ms, status)
     VALUES ($1, $2, $3, $4, $5::date, $6, $7, $8, NULL, $9, $10)`,
    [
      input.userId,
      input.idType,
      input.fields.full_name || null,
      input.fields.address || null,
      input.fields.birthdate || null,
      input.fields.id_number || null,
      input.confidence,
      input.rawText,
      input.processingTimeMs,
      input.status,
    ],
  );
}

// -- Analytics and history ------------------------------------------------------

export async function getOcrAnalytics(days = 30) {
  const { rows } = await pool.query<{
    id_type: string;
    status: string;
    confidence: string;
    total: string;
    median_ms: string | null;
  }>(
    `SELECT id_type, status, confidence, count(*)::text AS total,
            percentile_cont(0.5) WITHIN GROUP (ORDER BY processing_time_ms)::text AS median_ms
       FROM ocr_logs
      WHERE created_at >= now() - make_interval(days => $1)
      GROUP BY id_type, status, confidence
      ORDER BY count(*) DESC`,
    [days],
  );

  const totals = await pool.query<{ attempts: string; successes: string }>(
    `SELECT count(*)::text AS attempts,
            count(*) FILTER (WHERE status = 'success')::text AS successes
       FROM ocr_logs
      WHERE created_at >= now() - make_interval(days => $1)`,
    [days],
  );

  const attempts = Number(totals.rows[0].attempts);
  const successes = Number(totals.rows[0].successes);

  return {
    window_days: days,
    attempts,
    successes,
    // Reported as a measured rate over real attempts, or null when there are
    // none. Zero attempts is not a zero success rate.
    success_rate: attempts === 0 ? null : Math.round((successes / attempts) * 1000) / 10,
    breakdown: rows.map((r) => ({
      id_type: r.id_type,
      status: r.status,
      confidence: r.confidence,
      total: Number(r.total),
      median_processing_ms: r.median_ms === null ? null : Number(r.median_ms),
    })),
    provider_configured: isOcrConfigured(),
  };
}

export async function getRecentOcrLogs(limit = 50) {
  const { rows } = await pool.query<OcrLogRow & { account_email: string | null }>(
    `SELECT o.id, o.user_id, o.id_type, o.extracted_name, o.extracted_address,
            o.extracted_birthdate::text AS extracted_birthdate, o.extracted_id_number,
            o.confidence, o.image_path, o.processing_time_ms, o.status, o.created_at,
            NULL AS raw_text, u.email AS account_email
       FROM ocr_logs o
       LEFT JOIN users u ON u.id = o.user_id
      ORDER BY o.created_at DESC, o.id DESC
      LIMIT $1`,
    [limit],
  );
  // raw_text is withheld from the list: it is a verbatim copy of a government
  // ID's contents and is only read one record at a time, deliberately.
  return { logs: rows };
}

export async function getOcrLogDetail(id: number) {
  const { rows } = await pool.query<OcrLogRow>(
    `SELECT id, user_id, id_type, extracted_name, extracted_address,
            extracted_birthdate::text AS extracted_birthdate, extracted_id_number,
            confidence, raw_text, image_path, processing_time_ms, status, created_at
       FROM ocr_logs WHERE id = $1`,
    [id],
  );
  if (!rows[0]) throw notFound("OCR record not found.");
  return { log: rows[0] };
}
