// https://docs.expo.dev/guides/using-eslint/
const { defineConfig } = require('eslint/config');
const expoConfig = require('eslint-config-expo/flat');

module.exports = defineConfig([
  expoConfig,
  {
    ignores: ['dist/**', '.build/**', '.build-private/**', '.expo/**', 'android/**'],
  },
  {
    // node --test suites: CommonJS scripts run by Node, with inline component mocks.
    files: ['tests/**/*.cjs'],
    languageOptions: {
      sourceType: 'commonjs',
      globals: { __dirname: 'readonly', __filename: 'readonly', require: 'readonly', module: 'writable', exports: 'writable', process: 'readonly', Buffer: 'readonly' },
    },
    rules: { 'react/display-name': 'off', 'no-redeclare': ['warn', { builtinGlobals: false }] },
  },
]);
