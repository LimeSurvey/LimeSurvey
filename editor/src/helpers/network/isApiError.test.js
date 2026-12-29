import { isApiError } from './axiosErrorHandler'

describe('isApiError', () => {
  test('Should tell the error of a refused or failed request', () => {
    expect(
      isApiError({ code: 'UNAUTHORIZED', message: 'x', httpStatus: 401 })
    ).toBe(true)
  })

  test.each([
    ['a map of field names', { 12: [{ fieldname: '1X2X12' }] }],
    ['an empty result', {}],
    ['no result', undefined],
    ['null', null],
    ['a text', 'httpStatus'],
  ])('Should not take %s for an error', (_case, payload) => {
    expect(isApiError(payload)).toBe(false)
  })
})
