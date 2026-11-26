import { render } from '@testing-library/react'

import SurveyStatusSwitchPopup from './surveyStatusSwitchPopup'
import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'

global.t = (message) => message

jest.mock('./SurveyStatusSwitchPopupFooter', () => () => null)

const getCards = () => [
  {
    choice: SURVEY_STATUS_SWITCH_TYPES.PAUSE,
    elements: [{ type: 'title', text: 'Pause' }],
  },
  {
    choice: SURVEY_STATUS_SWITCH_TYPES.START_FROM_SCRATCH,
    elements: [{ type: 'title', text: 'Start over' }],
  },
]

describe('SurveyStatusSwitchPopup', () => {
  test('leaves out the hidden choices', () => {
    render(
      <SurveyStatusSwitchPopup
        title="Title"
        getCards={getCards}
        onConfirm={jest.fn()}
        hiddenChoices={[SURVEY_STATUS_SWITCH_TYPES.PAUSE]}
      />
    )

    expect(
      document.querySelectorAll('.survey-status-switch-popup-card')
    ).toHaveLength(1)
  })

  test('shows every choice by default', () => {
    render(
      <SurveyStatusSwitchPopup
        title="Title"
        getCards={getCards}
        onConfirm={jest.fn()}
      />
    )

    expect(
      document.querySelectorAll('.survey-status-switch-popup-card')
    ).toHaveLength(2)
  })
})
