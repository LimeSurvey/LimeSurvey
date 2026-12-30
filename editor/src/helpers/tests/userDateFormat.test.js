import {
  getDayMonthFormat,
  getUserDateFormat,
  toDateFnsFormat,
} from '../userDateFormat'

const dateFormats = {
  1: { dateformat: 'dd.mm.yyyy', jsdate: 'DD.MM.YYYY' },
  7: { dateformat: 'yyyy/mm/dd', jsdate: 'YYYY/MM/DD' },
}

describe('getUserDateFormat', () => {
  it('returns the dayjs format of the user preference', () => {
    expect(getUserDateFormat(1, dateFormats)).toBe('DD.MM.YYYY')
    expect(getUserDateFormat('7', dateFormats)).toBe('YYYY/MM/DD')
  })

  it('returns undefined while the preference or the formats are unknown', () => {
    expect(getUserDateFormat(undefined, dateFormats)).toBeUndefined()
    expect(getUserDateFormat(3, dateFormats)).toBeUndefined()
    expect(getUserDateFormat(1, undefined)).toBeUndefined()
  })
})

describe('toDateFnsFormat', () => {
  it('writes the day and year in lowercase', () => {
    expect(toDateFnsFormat('DD.MM.YYYY')).toBe('dd.MM.yyyy')
    expect(toDateFnsFormat('D/M/YYYY')).toBe('d/M/yyyy')
  })
})

describe('getDayMonthFormat', () => {
  it('keeps the day and month in the order and with the separator of the format', () => {
    expect(getDayMonthFormat('DD.MM.YYYY')).toBe('DD.MM')
    expect(getDayMonthFormat('YYYY/MM/DD')).toBe('MM/DD')
    expect(getDayMonthFormat('MM-DD-YYYY')).toBe('MM-DD')
    expect(getDayMonthFormat('D-M-YYYY')).toBe('D-M')
  })
})
