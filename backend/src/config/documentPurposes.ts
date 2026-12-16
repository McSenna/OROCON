/**
 * The purposes a resident may give for each document service.
 *
 * Ported verbatim from the legacy DocumentRequestCatalog, because all three
 * clients depend on it: they render `purpose_options` from GET /documents/types
 * and submit a `purpose_code` from that list, never free text. The server
 * resolves the code to the stored purpose itself, so a client cannot invent a
 * purpose that the barangay has not approved.
 *
 * The labels are marked provisional, exactly as before: they are awaiting
 * barangay confirmation, and both clients show that notice to the resident.
 */
import { badRequest } from "../errors/AppError.ts";
import { DOCUMENT_CATALOG, type DocumentTypeName } from "./constants.ts";

export type PurposeOption = {
  value: string;
  label: string;
  /** The "Other (Specify)" entry: the resident types the purpose themselves. */
  custom?: true;
};

const OTHER: PurposeOption = { value: "other", label: "Other (Specify)", custom: true };

export const DOCUMENT_PURPOSES: Record<DocumentTypeName, readonly PurposeOption[]> = {
  "Barangay Business Clearance": [
    { value: "new_business_registration", label: "New Business Registration" },
    { value: "business_permit_renewal", label: "Business Permit Renewal" },
    { value: "mayors_permit_requirement", label: "Mayor's Permit Requirement" },
    { value: "business_location_verification", label: "Business Location Verification" },
    { value: "business_compliance", label: "Business Compliance" },
    { value: "change_of_business_address", label: "Change of Business Address" },
    OTHER,
  ],
  "Barangay Certification": [
    { value: "proof_of_residency", label: "Proof of Residency" },
    { value: "employment_requirement", label: "Employment Requirement" },
    { value: "school_requirement", label: "School Requirement" },
    { value: "scholarship_application", label: "Scholarship Application" },
    { value: "government_transaction", label: "Government Transaction" },
    { value: "financial_assistance", label: "Financial Assistance" },
    { value: "legal_requirement", label: "Legal Requirement" },
    OTHER,
  ],
  "Certificate of Indigency": [
    { value: "medical_assistance", label: "Medical Assistance" },
    { value: "educational_assistance", label: "Educational Assistance" },
    { value: "scholarship_application", label: "Scholarship Application" },
    { value: "financial_assistance", label: "Financial Assistance" },
    { value: "burial_assistance", label: "Burial Assistance" },
    { value: "hospital_requirement", label: "Hospital Requirement" },
    { value: "social_welfare_assistance", label: "Social Welfare Assistance" },
    { value: "legal_assistance", label: "Legal Assistance" },
    { value: "government_aid", label: "Government Aid" },
    OTHER,
  ],
};

/** Suggested purposes are pending barangay confirmation; the clients say so. */
export const PURPOSES_PROVISIONAL = true;

/** The longest custom purpose accepted, matching the legacy limit. */
export const MAX_CUSTOM_PURPOSE = 2000;

/** Control characters would corrupt a printed document; the legacy code rejected them. */
const CONTROL_CHARACTERS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

/** Case-insensitive match against the three supported services. */
export function canonicalType(type: string): DocumentTypeName | null {
  const needle = type.trim().toLowerCase();
  return DOCUMENT_CATALOG.find((name) => name.toLowerCase() === needle) ?? null;
}

export function isRequestable(type: string): boolean {
  return canonicalType(type) !== null;
}

export function purposeOptionsFor(type: string): readonly PurposeOption[] {
  const canonical = canonicalType(type);
  return canonical ? DOCUMENT_PURPOSES[canonical] : [];
}

/**
 * Turns a client's purpose code into the purpose stored on the request.
 *
 * A listed option stores its own label, so the wording on the released document
 * is the barangay's, not the client's. "Other (Specify)" stores the resident's
 * text after trimming and length checks. Anything else is refused.
 */
export function resolvePurpose(
  type: string,
  purposeCode: unknown,
  customPurpose: unknown,
): string {
  const canonical = canonicalType(type);
  if (canonical === null) {
    throw badRequest("This document service is not available for new requests.");
  }
  if (typeof purposeCode !== "string" || purposeCode === "") {
    throw badRequest("Select a purpose for this request.");
  }

  const option = DOCUMENT_PURPOSES[canonical].find((o) => o.value === purposeCode);
  if (!option) {
    throw badRequest("Select a supported purpose for this document service.");
  }

  if (option.custom) {
    if (typeof customPurpose !== "string") {
      throw badRequest("Enter the purpose in the Other (Specify) field.");
    }
    const custom = customPurpose.trim();
    if (custom === "" || [...custom].length > MAX_CUSTOM_PURPOSE || CONTROL_CHARACTERS.test(custom)) {
      throw badRequest(`Enter a valid purpose of at most ${MAX_CUSTOM_PURPOSE} characters.`);
    }
    return custom;
  }

  if (customPurpose !== null && customPurpose !== undefined && customPurpose !== "") {
    throw badRequest("Custom purpose is only allowed with Other (Specify).");
  }
  return option.label;
}
