import { queryClient } from 'queryClient'
import { STATES } from 'helpers'

import {
  markSurveyPermissionsHashOutdated,
  rememberLoadedPermissionsHash,
  updateSurveyPermissionsHash,
} from './surveyPermissionsHash'

describe('updateSurveyPermissionsHash', () => {
  beforeEach(() => {
    queryClient.removeQueries({ queryKey: [STATES.SURVEY_PERMISSIONS_HASH] })
    queryClient.removeQueries({
      queryKey: [STATES.SURVEY_REQUEST_UTC_TIMESTAMP],
    })
  })

  test('Should not report a change for the first hash of a survey', () => {
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  test('Should not report a change while the hash stays the same', () => {
    updateSurveyPermissionsHash('1', 'a')
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  test('Should report a changed hash once', () => {
    updateSurveyPermissionsHash('1', 'a')
    expect(updateSurveyPermissionsHash('1', 'b')).toBe(true)
    expect(updateSurveyPermissionsHash('1', 'b')).toBe(false)
  })

  // The whole survey is loaded until an answer is applied: One loaded while
  // changes are queued is not, and would be answered "not changed" later
  test('Should drop the survey timestamp when the hash changed', () => {
    queryClient.setQueryData([STATES.SURVEY_REQUEST_UTC_TIMESTAMP], {
      1: 100,
      2: 200,
    })
    updateSurveyPermissionsHash('1', 'a')
    expect(
      queryClient.getQueryData([STATES.SURVEY_REQUEST_UTC_TIMESTAMP])
    ).toEqual({ 1: 100, 2: 200 })

    updateSurveyPermissionsHash('1', 'b')
    expect(
      queryClient.getQueryData([STATES.SURVEY_REQUEST_UTC_TIMESTAMP])
    ).toEqual({ 2: 200 })
  })

  // E.g. an empty one, loaded without a permission that shows the questions
  test('Should load the question field names again when the hash changed', () => {
    const invalidate = jest.spyOn(queryClient, 'invalidateQueries')
    updateSurveyPermissionsHash('1', 'a')
    expect(invalidate).not.toHaveBeenCalled()

    updateSurveyPermissionsHash('1', 'b')
    expect(invalidate).toHaveBeenCalledWith({
      queryKey: [STATES.SURVEY_QUESTIONS_FIELDNAME],
    })
    invalidate.mockRestore()
  })

  // E.g. when loading the changed permissions failed: Tried again
  test('Should report a change again once the hash is marked outdated', () => {
    updateSurveyPermissionsHash('1', 'a')
    markSurveyPermissionsHashOutdated('1')
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(true)
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  test('Should not mark a survey without a hash', () => {
    markSurveyPermissionsHashOutdated('1')
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  // Nothing observes it: The survey check while idle runs only every few
  // minutes, longer than queries are kept by default
  test('Should never garbage collect the hashes', () => {
    updateSurveyPermissionsHash('1', 'a')

    const query = queryClient
      .getQueryCache()
      .find({ queryKey: [STATES.SURVEY_PERMISSIONS_HASH], exact: true })
    expect(query.gcTime).toBe(Infinity)
  })

  test('Should keep the hashes of the surveys apart', () => {
    updateSurveyPermissionsHash('1', 'a')
    expect(updateSurveyPermissionsHash('2', 'b')).toBe(false)
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  test('Should ignore answers without a hash, e.g. of an older server', () => {
    updateSurveyPermissionsHash('1', 'a')
    expect(updateSurveyPermissionsHash('1', undefined)).toBe(false)
    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })

  // The permissions were loaded before the first survey check: A change in
  // between is noticed by comparing with the fingerprint they came with
  test('Should compare with the fingerprint of the loaded permissions', () => {
    rememberLoadedPermissionsHash('1', 'loaded')

    expect(updateSurveyPermissionsHash('1', 'loaded')).toBe(false)
    expect(updateSurveyPermissionsHash('1', 'changed')).toBe(true)
  })

  test('Should replace the hash of a survey check with the loaded permissions one', () => {
    updateSurveyPermissionsHash('1', 'checked')
    rememberLoadedPermissionsHash('1', 'loaded')

    expect(updateSurveyPermissionsHash('1', 'checked')).toBe(true)
  })

  test('Should keep the hash when the loaded permissions came without one', () => {
    updateSurveyPermissionsHash('1', 'a')
    rememberLoadedPermissionsHash('1', undefined)

    expect(updateSurveyPermissionsHash('1', 'a')).toBe(false)
  })
})
