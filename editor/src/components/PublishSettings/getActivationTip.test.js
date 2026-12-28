import { getActivationTip } from './getActivationTip'

global.t = (key) => key

const tipFor = (overrides) =>
  getActivationTip({
    isSurveyActive: false,
    numberOfQuestions: 1,
    hasOperations: false,
    hasSurveyActivationPermission: true,
    surveyHasArchivedResponses: false,
    ...overrides,
  })

describe('getActivationTip', () => {
  test('Should tell a user without the activation permission why the button is disabled, also on an active survey', () => {
    expect(tipFor({ hasSurveyActivationPermission: false })).toBe(
      'No permission.'
    )
    expect(
      tipFor({ hasSurveyActivationPermission: false, isSurveyActive: true })
    ).toBe('No permission.')
  })

  test('Should explain deactivating on an active survey', () => {
    expect(tipFor({ isSurveyActive: true })).toMatch(/^When deactivated/)
  })

  test('Should tell why an inactive survey cannot be activated yet', () => {
    expect(tipFor({ numberOfQuestions: 0 })).toBe(
      'You must have at least one question.'
    )
    expect(tipFor({ hasOperations: true })).toBe(
      'Waiting for changes to be saved...'
    )
  })

  test('Should tell why an active survey cannot be deactivated yet', () => {
    expect(tipFor({ isSurveyActive: true, hasOperations: true })).toBe(
      'Waiting for changes to be saved...'
    )
  })

  test('Should explain activating and reactivating', () => {
    expect(tipFor({})).toMatch(/^When activated/)
    expect(tipFor({ surveyHasArchivedResponses: true })).toMatch(
      /^When reactivated/
    )
  })
})
