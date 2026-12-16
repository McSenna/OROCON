import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import { parse } from '@babel/parser'

// Execute the page's real async loading callback with controlled API completion.
// This checks the fetch/state boundary, without a browser or database requests.
const source = readFileSync(new URL('../../pages/Residents.jsx', import.meta.url), 'utf8')
const ast = parse(source, { sourceType: 'module', plugins: ['jsx'] })
const page = ast.program.body.find((node) => node.type === 'ExportDefaultDeclaration').declaration
const callback = page.body.body.find((node) => node.type === 'FunctionDeclaration' && node.id.name === 'openEdit')
let resolveFetch
let key = 0
let editor = null
let error = null
const context = {
  editorRequest: { current: 0 },
  api: { get: () => new Promise((resolve) => { resolveFetch = resolve }) },
  setFormError() {}, setFormFieldErrors() {}, setDuplicateCandidate() {},
  setEditorKey(update) { key = update(key) },
  setEditor(value) { editor = value },
  setError(value) { error = value },
  errMsg(failure) { return failure.message },
}
const openEdit = vm.runInNewContext(`(${source.slice(callback.start, callback.end)})`, context)
const pending = openEdit({ id: 7 })
assert.equal(key, 0, 'must not remount an empty form while the resident fetch is pending')
const first = { id: 7, occupation: 'Existing synthetic role', update_token: 'revision-one' }
resolveFetch({ data: { success: true, data: { resident: first } } })
await pending
assert.equal(key, 1)
assert.equal(editor, first, 'remount uses the fetched resident snapshot')
const second = { id: 8, occupation: 'Second synthetic role', update_token: 'revision-two' }
const reopened = openEdit({ id: 8 })
assert.equal(key, 1, 'reopening does not remount using the previous resident')
resolveFetch({ data: { success: true, data: { resident: second } } })
await reopened
assert.equal(key, 2)
assert.equal(editor, second)
context.api.get = async () => { throw new Error('Synthetic fetch failure') }
await openEdit({ id: 9 })
assert.equal(key, 2, 'failed fetch cannot reset or open an empty editor')
assert.equal(editor, second)
assert.equal(error, 'Synthetic fetch failure')
console.log('PASS: 9 asynchronous resident editor loading checks; no browser, HTTP or database access.')
