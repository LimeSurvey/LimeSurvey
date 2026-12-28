import { getParticipantsSettingsBlocks } from './getParticipantsSettingsBlocks'

describe('Access code length setting', () => {
  const originalT = globalThis.t

  const checkLength = (value, isOn = true) =>
    getParticipantsSettingsBlocks().PARTICIPANTS.settings.TOKEN_LENGTH.condition.update.check(
      value,
      [{ value }, { value: isOn }]
    )

  beforeAll(() => {
    // Mark translated texts, so that an untranslated message fails the test
    globalThis.t = (text) => `translated: ${text}`
  })

  afterAll(() => {
    globalThis.t = originalT
  })

  test.each(['4', '1', '0', '-1', ''])(
    'Should show a translated error for the invalid length "%s"',
    (value) => {
      expect(checkLength(value)).toEqual({
        valid: false,
        errorMessage:
          'translated: Access code length must be between 5 and 36.',
      })
    }
  )

  test.each(['5', '15', '36'])(
    'Should show no error for the valid length "%s"',
    (value) => {
      expect(checkLength(value)).toEqual({ valid: true, errorMessage: '' })
    }
  )

  test('Should show no error when the access code length is not set', () => {
    expect(checkLength(-1, false)).toEqual({ valid: true, errorMessage: '' })
  })
})
