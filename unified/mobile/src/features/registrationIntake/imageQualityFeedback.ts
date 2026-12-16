/** Fixed safe codes only. Never display arbitrary provider, path or image text. */
export function imageQualityFeedback(code: string): string {
  const messages: Record<string, string> = {
    INTAKE_QUALITY_TOO_SMALL: 'Retake at a higher resolution. Capture the entire document with readable text.',
    INTAKE_QUALITY_LOW_FOCUS: 'Hold the camera steady, focus on the text and retake the photo.',
    INTAKE_QUALITY_TOO_DARK: 'Improve lighting and retake the photo. Avoid shadows.',
    INTAKE_QUALITY_TOO_BRIGHT: 'Reduce strong lighting, avoid reflections and retake the photo.',
    INTAKE_QUALITY_INVALID_IMAGE: 'The image cannot be decoded. Retake the photo.',
    INTAKE_QUALITY_INVALID_DIMENSIONS: 'Use a supported image resolution and retake the entire document.',
    INTAKE_QUALITY_UNAVAILABLE: 'Server image assessment is unavailable. Stop and reconcile before another upload.',
    INTAKE_QUALITY_RETAKE_REQUIRED: 'A current server assessment is required. Preserve the old evidence and use an explicit fresh retake revision.',
    INTAKE_QUALITY_BOUNDARY_UNRESOLVED: 'The document boundary could not be established. Show all four edges against a plain contrasting background.',
    INTAKE_QUALITY_FRAMING_MARGIN: 'Leave space around the entire document and retake without cutting off an edge.',
    INTAKE_QUALITY_CLIPPED_HIGHLIGHT: 'Strong clipped highlights may hide information. Change the lighting angle and retake.',
    INTAKE_QUALITY_READABILITY_UNCERTAIN: 'Text detail is insufficient for the selected profile. Focus and retake at the required resolution.',
    INTAKE_QUALITY_PROFILE_ORIENTATION: 'Rotate the document to the orientation required by the selected profile and retake.',
    INTAKE_QUALITY_CORNERS_UNRESOLVED: 'Show all four document corners against a plain contrasting background and retake.',
    INTAKE_QUALITY_CLIPPED_EDGES: 'An edge may be cut off. Leave space around the complete document and retake.',
    INTAKE_QUALITY_PERSPECTIVE_DISTORTION: 'Hold the camera parallel to the document and retake without tilting.',
    INTAKE_QUALITY_DOCUMENT_SKEW: 'Align the document with the capture guide and retake.',
    INTAKE_TEXT_ROTATION_RETAKE: 'Rotate the document so its text is upright and retake.',
    INTAKE_TEXT_ORIENTATION_UNRESOLVED: 'Text orientation could not be established. Improve text clarity and retake.',
    INTAKE_TEXT_ORIENTATION_UNAVAILABLE: 'Text assessment is unavailable. Stop and reconcile this attempt.',
  };
  return messages[code] ?? code;
}
export function imageQualityAdvice(report: unknown): string[] {
  if (!report || typeof report !== 'object') return [];
  const hints = (report as { review_hints?: unknown }).review_hints;
  if (!Array.isArray(hints)) return [];
  return [hints.includes('possible_reflection') ? 'Check for reflections; retake if they obscure any text.' : '',
    hints.includes('framing_unconfirmed') || hints.includes('boundary_unresolved') || hints.includes('corners_unresolved') ? 'Framing is unconfirmed. Check all document edges; recapture if anything is missing.' : '',
    hints.includes('clipped_edges') ? 'An edge may be clipped. Leave a clear margin around the whole document.' : ''].filter(Boolean);
}
