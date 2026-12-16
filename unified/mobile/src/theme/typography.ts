/** Native system font (Roboto on Android); respect the user's text scale. */
export const typography = {
  display: { fontSize: 32, lineHeight: 40, fontWeight: '800' },
  title: { fontSize: 24, lineHeight: 32, fontWeight: '700' },
  heading: { fontSize: 20, lineHeight: 28, fontWeight: '700' },
  body: { fontSize: 16, lineHeight: 24, fontWeight: '400' },
  bodySmall: { fontSize: 14, lineHeight: 21, fontWeight: '400' },
  label: { fontSize: 14, lineHeight: 21, fontWeight: '600' },
  button: { fontSize: 16, lineHeight: 24, fontWeight: '700' },
  caption: { fontSize: 12, lineHeight: 18, fontWeight: '500' },
  tab: { fontSize: 12, lineHeight: 18, fontWeight: '600' },
} as const;
