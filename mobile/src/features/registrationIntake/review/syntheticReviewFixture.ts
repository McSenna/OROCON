// Fictional, offline development fixture generated through the unchanged Group C PHP contract.
import type { Binding } from './reviewModel';
export const SYNTHETIC_AUTOFILL: unknown = {
  "schema_version": "registration-intake.autofill.v1",
  "intake_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "revision": 1,
  "extraction_id": "cccccccccccccccccccccccccccccccc",
  "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "suggested_values": {
    "first_name": "ANA",
    "last_name": "SAMPLE",
    "birthdate": "1990-01-23",
    "address": "SYNTHETIC STREET",
    "id_number": "1234567890123456"
  },
  "observations": {
    "full_name": {
      "value": null,
      "quality": "missing",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": null,
        "line": null
      }
    },
    "first_name": {
      "value": "ANA",
      "quality": "observed",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": "First Name",
        "line": 3
      }
    },
    "middle_name": {
      "value": null,
      "quality": "missing",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": null,
        "line": null
      }
    },
    "last_name": {
      "value": "SAMPLE",
      "quality": "observed",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": "Last Name",
        "line": 4
      }
    },
    "suffix": {
      "value": null,
      "quality": "missing",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": null,
        "line": null
      }
    },
    "address": {
      "value": "SYNTHETIC STREET",
      "quality": "observed",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": "Address",
        "line": 7
      }
    },
    "birthdate": {
      "value": "1990-01-23",
      "quality": "observed",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": "Date of Birth",
        "line": 5
      }
    },
    "id_number": {
      "value": "1234567890123456",
      "quality": "observed",
      "source": {
        "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
        "side": "front",
        "label": "PCN",
        "line": 6
      }
    }
  },
  "review_fields": [
    "middle_name",
    "suffix"
  ],
  "resident_confirmation_required": true,
  "authenticity_verified": false,
  "contact_password_and_required_completion": "resident_input_required",
  "automatic_activation": false,
  "parser_version": "synthetic-labeled-v1",
  "result_sha256": "2395430b9b2b022b28b9686610c0d9cce63295acceeee1bdfa6d6db1f8172050"
};
export const SYNTHETIC_BINDING: Binding = {
  "intake_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "revision": 1,
  "evidence_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "extraction_id": "cccccccccccccccccccccccccccccccc",
  "result_sha256": "2395430b9b2b022b28b9686610c0d9cce63295acceeee1bdfa6d6db1f8172050",
  "idType": "national_id"
};
export const SYNTHETIC_NOTICES: unknown = {
  "upload_ocr": {
    "version": "synthetic-d-upload_ocr-v1",
    "sha256": "516c76f6d4861e8d38b7a567abc46573564c672f45942cca74409f949f5eabaf",
    "body": "SYNTHETIC DEVELOPMENT FIXTURE ONLY. Not an approved privacy notice. Fictional information only. Purpose: upload_ocr. No production permission or submission is enabled."
  },
  "registration_submission": {
    "version": "synthetic-d-registration_submission-v1",
    "sha256": "835414f70f52e984ab7974f2978f1e862c26903ad758db142026a65c1fc5ff79",
    "body": "SYNTHETIC DEVELOPMENT FIXTURE ONLY. Not an approved privacy notice. Fictional information only. Purpose: registration_submission. No production permission or submission is enabled."
  }
};
