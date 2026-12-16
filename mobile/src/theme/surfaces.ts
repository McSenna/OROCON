import { border, shadow, surface } from './colors';
import { radius, spacing } from './spacing';

export const cardSurface = {
  backgroundColor: surface,
  borderColor: border,
  borderWidth: 1,
  borderRadius: radius.lg,
  shadowColor: shadow.color,
  shadowOpacity: shadow.opacity,
  shadowRadius: shadow.radius,
  shadowOffset: shadow.offset,
  elevation: shadow.elevation,
} as const;

export const cardContent = { ...cardSurface, padding: spacing.lg } as const;
