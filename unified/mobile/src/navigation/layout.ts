/** Extra bottom padding so scroll content clears the floating tab bar */
export const TAB_BAR_SCROLL_PADDING = 128

/** Layout thresholds use available logical width and the user's font scale. */
export function homeLayout(width: number, fontScale: number) {
  return {
    singleColumn: width < 360 || fontScale > 1.2,
    stackedHeader: width < 360 || fontScale > 1.4,
    singleOverview: width < 360 || fontScale > 1.6,
  }
}

export function tabMetrics(fontScale: number, bottomInset: number, width = 400) {
  const scale = Math.max(1, fontScale)
  const labelWidth = Math.max(48, (width - 32) / 4)
  const charactersPerLine = Math.max(1, Math.floor(labelWidth / (12 * 0.65 * scale)))
  const labelLines = Math.ceil('Services'.length / charactersPerLine)
  // Reserve scalable label lines, a 24dp icon and vertical padding; never cap text scaling.
  const contentHeight = Math.max(72, 44 + 18 * scale * labelLines)
  return { height: contentHeight + bottomInset, paddingBottom: bottomInset + 8 }
}
