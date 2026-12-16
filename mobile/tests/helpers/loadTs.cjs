/* global __dirname */
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ts = require('typescript');

// Execute the production TypeScript; substitute only platform/network boundaries.
module.exports = function createLoader(mocks = {}, globals = {}) {
  const root = path.resolve(__dirname, '../..');
  const modules = new Map();
  function load(file) {
    const absolute = path.resolve(root, file);
    if (modules.has(absolute)) return modules.get(absolute).exports;
    const result = { exports: {} };
    modules.set(absolute, result);
    const requireModule = (name) => {
      if (Object.hasOwn(mocks, name)) return mocks[name];
      if (name.startsWith('@/') || name.startsWith('.')) {
        const base = name.startsWith('@/') ? path.resolve(root, name.slice(2)) : path.resolve(path.dirname(absolute), name);
        const target = [base, base + '.ts', base + '.tsx'].find((candidate) => fs.existsSync(candidate) && fs.statSync(candidate).isFile());
        if (!target) throw new Error('Missing local module: ' + name);
        return load(target);
      }
      return require(name);
    };
    const compiled = ts.transpileModule(fs.readFileSync(absolute, 'utf8'), {
      compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX, esModuleInterop: true, target: ts.ScriptTarget.ES2022 },
    }).outputText;
    vm.runInNewContext(compiled, { exports: result.exports, module: result, require: requireModule,
      console, AbortController, setTimeout, clearTimeout, Date, __DEV__: false, ...globals }, { filename: absolute });
    return result.exports;
  }
  return load;
};
