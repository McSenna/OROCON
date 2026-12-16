/**
 * Printing official barangay documents.
 *
 * These are the barangay's own pre-printed forms. The templates in
 * `backend/templates` carry the letterhead, the wording and the blank
 * signature block; this service only writes the resident's details into the
 * spaces left for them, at the coordinates recovered from the legacy layout.
 *
 * What it will not do:
 *   - draw a signature, a seal, or any mark standing for an official's
 *     approval. The signature line is left blank for a person to sign;
 *   - present a draft as released. A document generated before the request is
 *     approved is a draft, and says so to the caller;
 *   - invent a field. An unknown age or birthdate stays blank rather than
 *     being estimated, because an official document stating a wrong birthdate
 *     is worse than one with a gap for it;
 *   - print text that will not fit legibly. A value too long for its space
 *     raises a layout error naming the field, so somebody fixes the record
 *     instead of issuing an unreadable certificate.
 */
import { readFile } from "node:fs/promises";
import path from "node:path";
import { PDFDocument, StandardFonts } from "pdf-lib";
import {
  beginText,
  endText,
  moveText,
  popGraphicsState,
  pushGraphicsState,
  setCharacterSqueeze,
  setFontAndSize,
  showText,
} from "pdf-lib";
import { pool } from "../database/pool.ts";
import { AppError, notFound, validationFailed } from "../errors/AppError.ts";
import { BUSINESS_APPLICATION_TYPES } from "../config/constants.ts";

/** Where the official templates live. Overridable for a packaged deployment. */
const TEMPLATE_DIR =
  process.env.DOCUMENT_TEMPLATE_DIR ?? path.join(process.cwd(), "templates");

/** Below this horizontal squeeze, text is no longer legible on the form. */
const MIN_SQUEEZE_PERCENT = 55;

type Placement = { x: number; y: number; size: number; max: number };

/**
 * Field coordinates in PDF user space, measured against each official
 * template. Changing one moves ink on a printed government document, so they
 * are kept exactly as the legacy layout had them.
 */
const CLEARANCE_LAYOUT: Record<string, Placement> = {
  full_name: { x: 318, y: 659, size: 10, max: 250 },
  address: { x: 318, y: 631, size: 9.5, max: 250 },
  birthdate: { x: 318, y: 603, size: 9.5, max: 250 },
  place_of_birth: { x: 318, y: 575, size: 9.5, max: 250 },
  gender: { x: 318, y: 547, size: 9.5, max: 250 },
  civil_status: { x: 318, y: 519, size: 9.5, max: 250 },
  height: { x: 318, y: 491, size: 9.5, max: 250 },
  weight: { x: 318, y: 463, size: 9.5, max: 250 },
  educational_attainment: { x: 381, y: 431, size: 9, max: 187 },
  purpose: { x: 318, y: 403, size: 9.5, max: 250 },
  issue_day: { x: 316, y: 267, size: 9, max: 36 },
  issue_month: { x: 380, y: 267, size: 9, max: 74 },
};

const CERTIFICATION_LAYOUT: Record<string, Placement> = {
  full_name: { x: 314, y: 582, size: 9.5, max: 168 },
  age: { x: 493, y: 582, size: 9.5, max: 30 },
  house_no: { x: 380, y: 562, size: 9.5, max: 42 },
  purok: { x: 447, y: 562, size: 9.5, max: 42 },
  purpose: { x: 203, y: 402, size: 9.5, max: 310 },
  issue_day: { x: 257, y: 346, size: 9, max: 36 },
  issue_month: { x: 337, y: 346, size: 9, max: 118 },
};

const INDIGENCY_LAYOUT: Record<string, Placement> = {
  full_name: { x: 326, y: 555, size: 9.5, max: 205 },
  age: { x: 540, y: 555, size: 9.5, max: 25 },
  house_no: { x: 465, y: 532, size: 9.5, max: 42 },
  purok: { x: 548, y: 532, size: 9.5, max: 28 },
  purpose: { x: 203, y: 376, size: 9.5, max: 310 },
  issue_day: { x: 257, y: 331, size: 9, max: 36 },
  issue_month: { x: 337, y: 331, size: 9, max: 118 },
};

const BUSINESS_LAYOUT: Record<string, Placement> = {
  business_name: { x: 330, y: 634, size: 9.5, max: 245 },
  business_location: { x: 330, y: 605, size: 9.5, max: 245 },
  owner_manager: { x: 330, y: 577, size: 9.5, max: 245 },
  postal_address: { x: 330, y: 548, size: 9.5, max: 245 },
  issue_day: { x: 291, y: 464, size: 9, max: 25 },
  issue_month: { x: 365, y: 464, size: 9, max: 96 },
  new_mark: { x: 469, y: 665, size: 10, max: 20 },
  renewal_mark: { x: 519, y: 665, size: 10, max: 20 },
};

export type DocumentKind = "clearance" | "certification" | "indigency" | "business_clearance";

const TEMPLATES: Record<DocumentKind, { file: string; layout: Record<string, Placement>; label: string }> = {
  clearance: {
    file: "barangay-clearance.pdf",
    layout: CLEARANCE_LAYOUT,
    label: "Barangay Clearance",
  },
  certification: {
    file: "certification.pdf",
    layout: CERTIFICATION_LAYOUT,
    label: "Certification",
  },
  indigency: {
    file: "certificate-of-indigency.pdf",
    layout: INDIGENCY_LAYOUT,
    label: "Certificate of Indigency",
  },
  business_clearance: {
    file: "barangay-business-clearance.pdf",
    layout: BUSINESS_LAYOUT,
    label: "Barangay Business Clearance",
  },
};

/** Document types each printable form may be issued for. */
const ACCEPTED_DOCUMENT_TYPES: Record<DocumentKind, string[]> = {
  clearance: ["barangay clearance"],
  certification: ["certification", "barangay certification"],
  indigency: ["certificate of indigency", "indigency", "barangay indigency"],
  business_clearance: ["business clearance", "barangay business clearance"],
};

/** A value that will not print legibly in the space the form leaves for it. */
export class LayoutError extends AppError {
  readonly field: string;

  constructor(field: string) {
    super(
      422,
      "VALIDATION_ERROR",
      "Stored text cannot be printed legibly in the official template. Review the indicated field and print layout.",
      { data: { layout_fields: [field] } },
    );
    this.field = field;
  }
}

// -- Manila date helpers --------------------------------------------------------

const MANILA = "Asia/Manila";

/** Today's date in Manila, as the issue date printed on the document. */
export function issueDate(now = new Date()): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: MANILA,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(now);
}

function issueDayAndMonth(isoDate: string): { day: string; month: string } {
  const date = new Date(`${isoDate}T00:00:00Z`);
  return {
    day: String(Number(isoDate.slice(8, 10))),
    month: new Intl.DateTimeFormat("en-US", { timeZone: "UTC", month: "long" }).format(date),
  };
}

/**
 * Age in whole years on the issue date.
 *
 * Returns '' for an unknown birthdate: the form has a blank for it, and an
 * official document must not carry an age nobody computed from a real date.
 */
export function ageOn(birthdate: string | null, issuedOn: string): string {
  const value = (birthdate ?? "").trim();
  if (value === "") return "";
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value) || value > issuedOn) {
    throw validationFailed("Resident birthdate is invalid for age calculation.", {
      birthdate: "Correct the resident's birthdate before printing.",
    });
  }
  let years = Number(issuedOn.slice(0, 4)) - Number(value.slice(0, 4));
  if (issuedOn.slice(5) < value.slice(5)) years -= 1;
  return String(Math.max(0, years));
}

/** "1998-04-07" printed as "April 7, 1998"; anything else printed as given. */
export function formatBirthdate(value: string | null): string {
  const text = (value ?? "").trim();
  if (!/^\d{4}-\d{2}-\d{2}$/.test(text)) return text;
  const date = new Date(`${text}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return text;
  return new Intl.DateTimeFormat("en-US", {
    timeZone: "UTC",
    month: "long",
    day: "numeric",
    year: "numeric",
  }).format(date);
}

/** "62.00 kg" printed as "62 kg". */
export function formatWeight(value: string | null): string {
  const text = (value ?? "").trim();
  const match = text.match(/^(\d+)(?:\.0+)?\s*(.*)$/);
  return match ? `${match[1]}${match[2] ? ` ${match[2]}` : ""}`.trim() : text;
}

// -- Rendering --------------------------------------------------------------------

/**
 * WinAnsi is what the form's Helvetica can show. A character outside it would
 * print as a wrong glyph or nothing at all, so the field is refused instead.
 */
function assertPrintable(field: string, text: string): string {
  const flattened = text.replace(/[\r\n]+/g, " ");
  // eslint-disable-next-line no-control-regex
  if (/[^\u0000-ÿ]/.test(flattened)) throw new LayoutError(field);
  return flattened;
}

export type RenderedPdf = {
  bytes: Uint8Array;
  issue_date: string;
  /** False until the request has been approved; a draft says so. */
  official: boolean;
};

/**
 * Draws the given values onto an official template.
 *
 * Text is condensed horizontally to fit its space, exactly as the legacy
 * printer did, so a long name still sits on its line. Below 55% it is refused.
 */
async function renderOnTemplate(
  kind: DocumentKind,
  values: Record<string, string>,
  options: { issuedOn: string; official: boolean },
): Promise<RenderedPdf> {
  const template = TEMPLATES[kind];

  let source: Buffer;
  try {
    source = await readFile(path.join(TEMPLATE_DIR, template.file));
  } catch {
    // Never substituted with a generated look-alike: an official form that
    // this system drew itself would not be the barangay's document.
    throw new AppError(
      503,
      "SERVICE_UNAVAILABLE",
      `The official ${template.label} template is not installed on this server, so the document cannot be printed.`,
      { data: { template: template.file } },
    );
  }

  const pdf = await PDFDocument.load(source);
  const page = pdf.getPage(0);
  const font = await pdf.embedFont(StandardFonts.Helvetica);
  const fontKey = page.node.newFontDictionary("OroHelv", font.ref);

  for (const [field, placement] of Object.entries(template.layout)) {
    const raw = values[field] ?? "";
    if (raw === "") continue;
    const text = assertPrintable(field, raw);

    const width = font.widthOfTextAtSize(text, placement.size);
    let squeeze = 100;
    if (width > placement.max && width > 0) {
      squeeze = Math.floor((placement.max / width) * 10_000) / 100;
      if (squeeze < MIN_SQUEEZE_PERCENT) throw new LayoutError(field);
    }

    page.pushOperators(
      pushGraphicsState(),
      beginText(),
      setFontAndSize(fontKey, placement.size),
      setCharacterSqueeze(squeeze),
      moveText(placement.x, placement.y),
      showText(font.encodeText(text)),
      endText(),
      popGraphicsState(),
    );
  }

  return { bytes: await pdf.save(), issue_date: options.issuedOn, official: options.official };
}

// -- Request loading ----------------------------------------------------------------

type PrintableRequest = {
  id: number;
  resident_id: number | null;
  document_type: string;
  purpose: string | null;
  status: string;
  request_user_id: number | null;
  resident_user_id: number | null;
  first_name: string | null;
  middle_name: string | null;
  last_name: string | null;
  suffix: string | null;
  address: string | null;
  house_no: string | null;
  purok: string | null;
  birthdate: string | null;
  place_of_birth: string | null;
  gender: string | null;
  civil_status: string | null;
  height: string | null;
  weight: string | null;
  weight_unit: string | null;
  educational_attainment: string | null;
};

async function loadRequest(requestId: number): Promise<PrintableRequest> {
  const { rows } = await pool.query<PrintableRequest>(
    `SELECT dr.id, dr.resident_id, dr.document_type, dr.purpose, dr.status,
            dr.user_id AS request_user_id, r.user_id AS resident_user_id,
            r.first_name, r.middle_name, r.last_name, r.suffix,
            r.address, r.house_no, r.purok, r.birthdate::text AS birthdate,
            r.place_of_birth, r.gender, r.civil_status, r.height,
            r.weight::text AS weight, r.weight_unit, r.educational_attainment
       FROM document_requests dr
       LEFT JOIN residents r ON r.id = dr.resident_id
      WHERE dr.id = $1`,
    [requestId],
  );
  const row = rows[0];
  if (!row) throw notFound("Document request not found.");
  return row;
}

/**
 * Ownership must agree before anything is printed.
 *
 * A walk-in request has no account, which is fine. An online request must
 * belong to the same account the resident record is linked to — otherwise the
 * document would name one person on another person's request.
 */
function assertOwnershipConsistent(row: PrintableRequest): void {
  if (!row.resident_id) {
    throw validationFailed("This document request has no resident ownership.", {
      resident_id: "Attach the official resident record before printing.",
    });
  }
  const consistent =
    row.request_user_id === null ||
    (row.request_user_id > 0 && row.request_user_id === row.resident_user_id);
  if (!consistent) {
    throw validationFailed(
      "Document request and resident account ownership do not agree. Administrator review is required.",
      { resident_ownership: "The request and the resident record belong to different accounts." },
    );
  }
}

function assertDocumentType(row: PrintableRequest, kind: DocumentKind): void {
  const actual = (row.document_type ?? "").trim().toLowerCase();
  if (!ACCEPTED_DOCUMENT_TYPES[kind].includes(actual)) {
    throw validationFailed(
      `This PDF is only available for ${TEMPLATES[kind].label} requests.`,
      { document_type: `This request is for "${row.document_type}".` },
    );
  }
}

function requireFields(row: PrintableRequest, fields: (keyof PrintableRequest)[]): void {
  const missing = fields.filter((field) => String(row[field] ?? "").trim() === "");
  if (missing.length > 0) {
    throw validationFailed(
      "Complete the required resident and request fields before generating a PDF.",
      Object.fromEntries(missing.map((f) => [String(f), "This field is required before printing."])),
      { missing_fields: missing },
    );
  }
}

function fullName(row: PrintableRequest): string {
  return [row.first_name, row.middle_name, row.last_name, row.suffix]
    .map((v) => (v ?? "").trim())
    .filter((v) => v !== "")
    .join(" ");
}

/**
 * A request is only an official released document once it has been approved
 * and released. Anything earlier is explicitly a draft.
 */
function isOfficial(status: string): boolean {
  return status === "released";
}

// -- Public entry points ----------------------------------------------------------

export async function renderClearancePdf(requestId: number): Promise<RenderedPdf> {
  const row = await loadRequest(requestId);
  assertOwnershipConsistent(row);
  assertDocumentType(row, "clearance");
  requireFields(row, ["first_name", "last_name", "purpose"]);

  const issuedOn = issueDate();
  const { day, month } = issueDayAndMonth(issuedOn);

  return renderOnTemplate(
    "clearance",
    {
      full_name: fullName(row),
      address: [row.house_no, row.address].map((v) => (v ?? "").trim()).filter(Boolean).join(", "),
      birthdate: formatBirthdate(row.birthdate),
      place_of_birth: row.place_of_birth ?? "",
      gender: row.gender ?? "",
      civil_status: row.civil_status ?? "",
      height: row.height ?? "",
      weight: formatWeight([row.weight, row.weight_unit].filter(Boolean).join(" ")),
      educational_attainment: row.educational_attainment ?? "",
      purpose: row.purpose ?? "",
      issue_day: day,
      issue_month: month,
    },
    { issuedOn, official: isOfficial(row.status) },
  );
}

export async function renderCertificationPdf(requestId: number): Promise<RenderedPdf> {
  const row = await loadRequest(requestId);
  assertOwnershipConsistent(row);
  assertDocumentType(row, "certification");
  requireFields(row, ["first_name", "last_name", "purpose"]);

  const issuedOn = issueDate();
  const { day, month } = issueDayAndMonth(issuedOn);

  return renderOnTemplate(
    "certification",
    {
      full_name: fullName(row),
      age: ageOn(row.birthdate, issuedOn),
      house_no: row.house_no ?? "",
      purok: row.purok ?? "",
      purpose: row.purpose ?? "",
      issue_day: day,
      issue_month: month,
    },
    { issuedOn, official: isOfficial(row.status) },
  );
}

export async function renderIndigencyPdf(requestId: number): Promise<RenderedPdf> {
  const row = await loadRequest(requestId);
  assertOwnershipConsistent(row);
  assertDocumentType(row, "indigency");
  requireFields(row, ["first_name", "last_name", "purpose"]);

  const issuedOn = issueDate();
  const { day, month } = issueDayAndMonth(issuedOn);

  return renderOnTemplate(
    "indigency",
    {
      full_name: fullName(row),
      age: ageOn(row.birthdate, issuedOn),
      house_no: row.house_no ?? "",
      purok: row.purok ?? "",
      purpose: row.purpose ?? "",
      issue_day: day,
      issue_month: month,
    },
    { issuedOn, official: isOfficial(row.status) },
  );
}

export async function renderBusinessClearancePdf(requestId: number): Promise<RenderedPdf> {
  const row = await loadRequest(requestId);
  assertOwnershipConsistent(row);
  assertDocumentType(row, "business_clearance");

  const details = await pool.query<{
    business_name: string;
    business_location: string;
    owner_manager: string | null;
    postal_address: string | null;
    application_type: string;
  }>(
    `SELECT business_name, business_location, owner_manager, postal_address, application_type
       FROM business_clearance_details WHERE document_request_id = $1`,
    [requestId],
  );
  const detail = details.rows[0];
  if (!detail) {
    throw validationFailed("This business clearance request has no business details recorded.", {
      business_name: "Record the business details before printing.",
    });
  }

  const applicationType = detail.application_type;
  if (!(BUSINESS_APPLICATION_TYPES as readonly string[]).includes(applicationType)) {
    throw validationFailed("The recorded application type is not one this form can mark.", {
      application_type: "Set the application type to new or renewal.",
    });
  }

  const issuedOn = issueDate();
  const { day, month } = issueDayAndMonth(issuedOn);

  return renderOnTemplate(
    "business_clearance",
    {
      business_name: detail.business_name,
      business_location: detail.business_location,
      owner_manager: detail.owner_manager ?? fullName(row),
      postal_address: detail.postal_address ?? "",
      issue_day: day,
      issue_month: month,
      // The form has two boxes; exactly the recorded one is marked.
      new_mark: applicationType === "new" ? "X" : "",
      renewal_mark: applicationType === "renewal" ? "X" : "",
    },
    { issuedOn, official: isOfficial(row.status) },
  );
}

export async function renderDocumentPdf(
  kind: DocumentKind,
  requestId: number,
): Promise<RenderedPdf> {
  switch (kind) {
    case "clearance":
      return renderClearancePdf(requestId);
    case "certification":
      return renderCertificationPdf(requestId);
    case "indigency":
      return renderIndigencyPdf(requestId);
    case "business_clearance":
      return renderBusinessClearancePdf(requestId);
  }
}

/**
 * Headers for returning a document to the browser.
 *
 * A draft is named as a draft in the filename, so a printed copy of an
 * unapproved request cannot be mistaken for a released document.
 */
export function pdfHeaders(kind: DocumentKind, requestId: number, official: boolean) {
  const stem = official ? TEMPLATES[kind].file.replace(/\.pdf$/, "") : `draft-${kind}`;
  return {
    "Content-Type": "application/pdf",
    "Cache-Control": "private, no-store, max-age=0",
    "Content-Disposition": `inline; filename="${stem}-${requestId}.pdf"`,
    "X-Content-Type-Options": "nosniff",
    "X-Oroconnect-Document-State": official ? "released" : "draft",
  };
}
