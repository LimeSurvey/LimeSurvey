import 'tests/mocks'
import { SURVEY_MENU_TITLES } from 'helpers'

import { sharingOptions } from './sharingPanelOptions'

const getMenus = (options) => options.map((option) => option.menu)

describe('sharingOptions', () => {
  test('Should list the participant lists with participant access', () => {
    expect(getMenus(sharingOptions(123, true))).toEqual([
      SURVEY_MENU_TITLES.sharingOverview,
      SURVEY_MENU_TITLES.participantsList,
    ])
  })

  test('Should hide the participant lists without participant access', () => {
    expect(getMenus(sharingOptions(123, false))).toEqual([
      SURVEY_MENU_TITLES.sharingOverview,
    ])
  })
})
