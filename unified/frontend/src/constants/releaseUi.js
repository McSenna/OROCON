// Synthetic web tools are opt-in on a private development server only. Retain
// the implementation and CLI maintenance tooling without an operational route.
export const privateSyntheticToolsEnabled = import.meta.env.DEV && import.meta.env.VITE_PRIVATE_SYNTHETIC_TOOLS === 'true'
