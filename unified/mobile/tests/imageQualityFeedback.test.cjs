const { test } = require('node:test'), assert = require('node:assert/strict');
const load = require('./helpers/loadTs.cjs')();
const { imageQualityFeedback, imageQualityAdvice } = load('src/features/registrationIntake/imageQualityFeedback.ts');
test('quality failures give concrete retake advice without a fake verification result', () => {
  for (const [code, advice] of Object.entries({ TOO_SMALL: /higher resolution/, LOW_FOCUS: /steady/, TOO_DARK: /lighting/, TOO_BRIGHT: /reflections/, INVALID_IMAGE: /decoded/, INVALID_DIMENSIONS: /resolution/, UNAVAILABLE: /reconcile/, RETAKE_REQUIRED: /fresh retake revision/ })) {
    const message = imageQualityFeedback('INTAKE_QUALITY_' + code); assert.match(message, advice); assert.doesNotMatch(message, /identity approved|100%/);
  }
  assert.equal(imageQualityFeedback('INTAKE_REPLAY'), 'INTAKE_REPLAY');
});
test('review hints remain manual advice and never surface arbitrary server text', () => {
  const messages = imageQualityAdvice({ review_hints: ['possible_reflection', 'framing_unconfirmed', 'PRIVATE UNKNOWN'], verified: true });
  assert.equal(messages.length, 2); assert.match(messages.join(' '), /reflections.*all document edges/); assert.doesNotMatch(messages.join(' '), /PRIVATE|verified/);
  assert.equal(imageQualityAdvice(null).length, 0);
});
