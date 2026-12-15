import { getDayPickerLocale } from 'helpers/dateRangeUtils'

import { formatChipDate, formatRange } from './formatFilterValues'

describe('formatChipDate', () => {
  test('writes a day as day, short month and year', () => {
    expect(formatChipDate('2026-04-10')).toBe('10 Apr 2026')
  })

  test('uses the given language', () => {
    expect(formatChipDate('2026-04-10', getDayPickerLocale('de'))).toBe(
      '10 Apr. 2026'
    )
  })

  test('leaves a value that is not a day as it is', () => {
    expect(formatChipDate('2026-13-40')).toBe('2026-13-40')
  })
})

describe('formatRange', () => {
  test.each([
    ['10', '50', '10 – 50'],
    ['10', '', '≥ 10'],
    ['', '50', '≤ 50'],
    ['', '', ''],
  ])('writes %p to %p as %p', (min, max, expected) => {
    expect(formatRange(min, max)).toBe(expected)
  })

  test('formats each bound', () => {
    expect(formatRange('2026-04-10', '2026-04-22', formatChipDate)).toBe(
      '10 Apr 2026 – 22 Apr 2026'
    )
  })
})
