import { STATES } from 'helpers'

import { getGeneralSettingsBlocks } from './getGeneralSettingsBlocks'

describe('Survey group setting', () => {
  const getDisableCondition = () =>
    getGeneralSettingsBlocks().GENERAL.settings.GSID.disableCondition

  const globalStatesWithCanChangeSurveyGroup = (canChangeSurveyGroup) => ({
    [STATES.SURVEY]: { survey: { canChangeSurveyGroup } },
  })

  it('is disabled when the user may not change the survey group', () => {
    expect(
      getDisableCondition().check(globalStatesWithCanChangeSurveyGroup(false))
    ).toBe(true)
  })

  it('is enabled when the user may change the survey group', () => {
    expect(
      getDisableCondition().check(globalStatesWithCanChangeSurveyGroup(true))
    ).toBe(false)
  })
})
