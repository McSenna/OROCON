/** Exact decimal PHP input; never round a float or turn a blank into free. */
export function documentCentavos(value) {
  if (typeof value !== 'string' || !/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/.test(value)) throw Error('Enter a price in PHP with at most two decimal places, including 0 for free documents.')
  const [whole, fraction = ''] = value.split('.')
  const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'))
  if (!Number.isSafeInteger(cents) || cents > 2147483647) throw Error('Document price exceeds the supported limit.')
  return cents
}
