import type { DocumentTypeOption, PurposeOption } from '@/src/types/document';

export interface PurposeSelectionState {
  selectedType: DocumentTypeOption;
  purposeCode: '';
  customPurpose: '';
  purposeMenuOpen: false;
}

function findOption(type: DocumentTypeOption | null | undefined, purposeCode: string): PurposeOption | undefined {
  return type?.purpose_options?.find((option) => option.value === purposeCode);
}

export function isPurposeComplete(type: DocumentTypeOption | null | undefined, purposeCode: string, customPurpose: string): boolean {
  const option = findOption(type, purposeCode);
  if (!option) return false;
  return option.custom === true ? customPurpose.trim().length > 0 && customPurpose.trim().length <= 2000 : true;
}

export function resolvePurposeLabel(type: DocumentTypeOption | null | undefined, purposeCode: string, customPurpose: string): string {
  const option = findOption(type, purposeCode);
  if (!option) return '';
  return option.custom === true ? customPurpose.trim() : option.label;
}

export function purposeRequestFields(type: DocumentTypeOption | null | undefined, purposeCode: string, customPurpose: string): {
  purpose_code: string;
  custom_purpose?: string;
} | null {
  if (!isPurposeComplete(type, purposeCode, customPurpose)) return null;
  const option = findOption(type, purposeCode);
  if (!option) return null;
  return option.custom === true
    ? { purpose_code: purposeCode, custom_purpose: customPurpose.trim() }
    : { purpose_code: purposeCode };
}

export function resetPurposeOnTypeChange(selectedType: DocumentTypeOption): PurposeSelectionState {
  return { selectedType, purposeCode: '', customPurpose: '', purposeMenuOpen: false };
}

