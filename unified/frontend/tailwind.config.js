/** @type {import('tailwindcss').Config} */
export default {
  content: { relative: true, files: ['./index.html', './src/**/*.{js,jsx}'] },
  // Tone/status classes are selected from validated data,so keep their shared
  // component rules in the optimized CSS as well as the default navy style.
  safelist: ['oc-summary-icon-gold', 'oc-summary-icon-green', 'oc-state-badge-unconfigured', 'oc-state-badge-free', 'oc-state-badge-priced'],
  theme: {
    extend: {
      colors: {
        // Clean admin palette (light gray background + blue primary)
        brand: {
          50: '#eff6ff',
          100: '#dbeafe',
          200: '#bfdbfe',
          300: '#93c5fd',
          400: '#60a5fa',
          500: '#3b82f6',
          600: '#2563eb',
          700: '#1d4ed8',
          800: '#1e40af',
          900: '#1e3a8a',
        },
        navy: {
          50: '#f0f4fa',
          100: '#dce6f2',
          600: '#1e3a5f',
          700: '#16294a',
          800: '#0f2040',
          900: '#0a1628',
          950: '#071120',
        },
        gold: {
          50: '#fdf9ec',
          100: '#f9efcb',
          200: '#f2dd94',
          300: '#eac65c',
          400: '#dfae35',
          500: '#c8922a',
          600: '#a97721',
          700: '#87591d',
        },
        workspace: '#f3f4f6',
      },
      boxShadow: {
        soft: '0 10px 25px -12px rgba(15, 23, 42, 0.25)',
      },
    },
  },
  plugins: [],
}

