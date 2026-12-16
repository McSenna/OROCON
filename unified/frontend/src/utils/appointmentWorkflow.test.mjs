import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createAppointmentEditor } from './appointmentWorkflow.js'
const deferred = () => { let resolve, reject; const promise = new Promise((a, b) => { resolve = a; reject = b }); return { promise, resolve, reject } }
const settings = (date, start = '08:00', revision = 'a'.repeat(64)) => ({ data: { success: true, data: { settings: { date, start_working_time: `${start}:00`, end_working_time: '17:00:00', uses_default: false, revision } } } })

test('slow date A cannot overwrite loaded date B or clear its loading state', async () => {
  const a = deferred(), b = deferred()
  const editor = createAppointmentEditor({ get: (_url, { params }) => params.date === '2081-01-01' ? a.promise : b.promise }, '2081-01-01')
  const first = editor.load(); const second = editor.select('2081-01-02')
  a.resolve(settings('2081-01-01', '10:00')); await first
  assert.equal(editor.getSnapshot().date, '2081-01-02'); assert.equal(editor.getSnapshot().loading, true)
  b.resolve(settings('2081-01-02', '09:00')); await second
  assert.equal(editor.getSnapshot().start, '09:00'); assert.equal(editor.getSnapshot().loading, false)
})

test('save captures date/hours/revision and cannot populate a newly selected date', async () => {
  const write = deferred(); const posts = []
  const api = { get: async (_url, { params }) => settings(params.date), post: (_url, body) => { posts.push(body); return write.promise } }
  const editor = createAppointmentEditor(api, '2081-01-01'); await editor.load(); editor.edit({ start: '09:00' })
  const saving = editor.save(); await editor.select('2081-01-02'); editor.edit({ start: '11:00' })
  write.resolve(settings('2081-01-01', '09:00', 'b'.repeat(64))); await saving
  assert.equal(posts[0].date, '2081-01-01'); assert.equal(posts[0].start_working_time, '09:00:00'); assert.equal(posts[0].expected_revision, 'a'.repeat(64))
  assert.equal(editor.getSnapshot().date, '2081-01-02'); assert.equal(editor.getSnapshot().start, '11:00'); assert.equal(editor.getSnapshot().notice, '')
})

test('failed load cannot save defaults over persisted settings', async () => {
  let posts = 0
  const editor = createAppointmentEditor({ get: async () => { throw new Error('Unavailable') }, post: async () => { posts++ } }, '2081-01-01')
  await editor.load(); editor.edit({ start: '10:00' }); await editor.save()
  assert.equal(posts, 0); assert.equal(editor.getSnapshot().loaded, false); assert.match(editor.getSnapshot().error, /Unavailable/)
})

test('save errors stay on their date and switching away/back tracks the outstanding save', async () => {
  const write = deferred()
  const editor = createAppointmentEditor({ get: async (_url, { params }) => settings(params.date), post: () => write.promise }, '2081-01-01')
  await editor.load(); editor.edit({ start: '09:00' }); const saving = editor.save()
  await editor.select('2081-01-02'); assert.equal(editor.getSnapshot().saving, false)
  await editor.select('2081-01-01'); assert.equal(editor.getSnapshot().saving, true)
  write.reject(new Error('Date-specific validation failure')); await saving
  assert.equal(editor.getSnapshot().saving, false); assert.match(editor.getSnapshot().error, /validation failure/)
  await editor.select('2081-01-02'); assert.equal(editor.getSnapshot().error, '')
})

test('validation failure received on another date is visible when returning to its date', async () => {
  const write = deferred()
  const editor = createAppointmentEditor({ get: async (_url, { params }) => settings(params.date), post: () => write.promise }, '2081-01-01')
  await editor.load(); editor.edit({ start: '09:00' }); const saving = editor.save()
  await editor.select('2081-01-02'); write.reject(new Error('Existing booking conflict')); await saving
  assert.equal(editor.getSnapshot().error, '')
  await editor.select('2081-01-01'); assert.match(editor.getSnapshot().error, /2081-01-01.*booking conflict/)
})
