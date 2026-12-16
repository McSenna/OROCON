import { test } from "node:test";
import assert from "node:assert/strict";
import * as service from "../src/services/documentService.ts";

test("getAdminDocumentTypesWithFees includes fee_centavos from current fee version", async () => {
  const result = await service.getAdminDocumentTypesWithFees();
  assert.ok(Array.isArray(result.types));
  for (const t of result.types) {
    assert.ok("fee_centavos" in t, `fee_centavos missing on type ${t.name}`);
    assert.ok("fee_policy_ref" in t, `fee_policy_ref missing on type ${t.name}`);
  }
});
