/** OroConnect light service-app palette. */
export const primary = '#1769C5';
export const primaryDark = '#0B4EA2';
export const background = '#F3F6FA';
export const surface = '#FFFFFF';
export const navy = '#0C2039';
export const gold = '#E5B342';
export const onNavy = '#FFFFFF';
export const heroSecondary = '#CEDBEA';
export const primarySoft = '#E5EFFB';
export const successSoft = '#E4F5EC';
export const warningSoft = '#FFF1DD';
export const dangerSoft = '#FDE9E9';
export const textPrimary = navy;
export const textSecondary = '#52657B';
export const muted = '#617287';
export const border = '#DCE5EF';
export const success = '#16734B';
export const warning = '#925700';
export const info = '#2D78D4';
export const danger = '#B83030';
export const onPrimary = '#FFFFFF';

// Compatibility aliases for existing screens while they migrate to semantic names.
export const backgroundPrimary = background;
export const backgroundSecondary = surface;
export const accent = primary;
export const onAccent = onPrimary;

export const shadow = {
	color: '#163A63',
	opacity: 0.1,
	radius: 8,
	offset: { width: 0, height: 3 },
	elevation: 3,
} as const;
