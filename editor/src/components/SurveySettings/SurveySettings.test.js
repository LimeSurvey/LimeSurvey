import { fireEvent, render, screen } from '@testing-library/react'

import { SurveySettings } from './SurveySettings'

const mockUpdate = jest.fn()
const mockAddToBuffer = jest.fn()
const mockSetHelperSettings = jest.fn()

jest.mock('react-router-dom', () => ({
  useParams: () => ({ panel: 'settings', menu: 'generalSettings' }),
}))

jest.mock('hooks', () => ({
  useSurvey: () => ({ survey: { sid: 1 }, update: mockUpdate }),
  useBuffer: () => ({ operationsBuffer: [], addToBuffer: mockAddToBuffer }),
  useAppState: (key) =>
    key === 'helper_settings'
      ? [{}, mockSetHelperSettings]
      : [undefined, jest.fn()],
  useGlobalStates: () => ({}),
}))

jest.mock('helpers/options', () => ({
  ...jest.requireActual('helpers/options'),
  getSurveyPanels: () => ({}),
}))
jest.mock('./AdvancedOptions', () => ({ AdvancedOptionsSettings: () => null }))
jest.mock('./utils/settingsConfig', () => ({
  getSettingsBlocksInfo: () => ({}),
}))
jest.mock('./utils/updateSettingHelpers', () => ({
  validateSettingUpdate: () => null,
  formatUpdateValue: (setting, value) => ({ updateValue: value }),
  getUpdateKey: (setting) => setting.keyPath,
  createSurveyUpdate: (setting, updateInfo) => ({
    [setting.keyPath]: updateInfo.updateValue,
  }),
  createBufferOperationForSetting: () => ({
    operation: { entity: 'survey', op: 'update', id: 1, props: {} },
    operationEntity: 'survey',
  }),
}))

// Changes a setting, as a settings field does
jest.mock('./components/SettingsBlocksRenderer', () => ({
  SettingsBlocksRenderer: ({ updateSurveySetting }) => (
    <>
      <button
        onClick={() => updateSurveySetting({ keyPath: 'anonymized' }, true)}
      >
        Change setting
      </button>
      <button
        onClick={() =>
          updateSurveySetting(
            { keyPath: 'helper', helperSetting: true },
            'value'
          )
        }
      >
        Change helper setting
      </button>
    </>
  ),
}))

describe('SurveySettings', () => {
  beforeEach(() => {
    mockUpdate.mockReset()
    mockAddToBuffer.mockReset()
  })

  test('Should show a changed setting once the change is queued', () => {
    mockAddToBuffer.mockReturnValue(true)
    render(<SurveySettings id={1} />)

    fireEvent.click(screen.getByText('Change setting'))

    expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
    expect(mockUpdate).toHaveBeenCalledWith({ anonymized: true })
  })

  // E.g. without the settings permission: The saved value stays shown
  test('Should keep showing the saved value when the change is refused', () => {
    mockAddToBuffer.mockReturnValue(false)
    render(<SurveySettings id={1} />)

    fireEvent.click(screen.getByText('Change setting'))

    expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
    expect(mockUpdate).not.toHaveBeenCalled()
  })

  test('Should show a helper setting without queueing it, as it is never saved', () => {
    render(<SurveySettings id={1} />)

    fireEvent.click(screen.getByText('Change helper setting'))

    expect(mockAddToBuffer).not.toHaveBeenCalled()
    expect(mockUpdate).toHaveBeenCalledWith({ helper: 'value' })
  })
})
