import { render } from '@testing-library/react'

import SurveyStatusSwitchPopup from './surveyStatusSwitchPopup'
import SurveyStatusSwitchPopupFooter from './SurveyStatusSwitchPopupFooter'
import { SURVEY_STATUS_SWITCH_TYPES } from './SurveyStatusSwitchConfig'

global.t = (message) => message

jest.mock('./SurveyStatusSwitchPopupFooter', () => jest.fn(() => null))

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

  describe('archived response table selector', () => {
    const responseTableSelectionOptions = { options: [], onChange: jest.fn() }

    const getFooterProps = () =>
      SurveyStatusSwitchPopupFooter.mock.calls.at(-1)[0]

    test('is left out when keeping the responses is hidden', () => {
      render(
        <SurveyStatusSwitchPopup
          title="Title"
          getCards={getCards}
          onConfirm={jest.fn()}
          responseTableSelectionOptions={responseTableSelectionOptions}
          hiddenChoices={[SURVEY_STATUS_SWITCH_TYPES.KEEP_RESPONSES]}
        />
      )

      expect(getFooterProps().responseTableSelectionOptions).toBeUndefined()
    })

    test('is shown when keeping the responses is allowed', () => {
      render(
        <SurveyStatusSwitchPopup
          title="Title"
          getCards={getCards}
          onConfirm={jest.fn()}
          responseTableSelectionOptions={responseTableSelectionOptions}
        />
      )

      expect(getFooterProps().responseTableSelectionOptions).toBe(
        responseTableSelectionOptions
      )
    })
  })
})
