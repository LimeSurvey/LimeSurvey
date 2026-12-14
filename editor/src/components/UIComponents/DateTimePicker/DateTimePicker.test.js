import { fireEvent, screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import { DateTimePickerComponent } from './DateTimePicker'

// The test wrapper passes its own update to the component it renders: The
// picker gets the test's props from here instead
const PickerWithProps = ({ pickerProps }) => (
  <DateTimePickerComponent
    defaultValue="2026-05-01 10:00:00"
    noPermissionDisabled={true}
    {...pickerProps}
  />
)

describe('DateTimePicker clear button', () => {
  // jsdom has no matchMedia, which MUI uses to choose the desktop picker
  beforeAll(() => {
    window.matchMedia = (query) => ({
      matches: query.includes('pointer: fine'),
      media: query,
      addListener: () => {},
      removeListener: () => {},
      addEventListener: () => {},
      removeEventListener: () => {},
    })
  })

  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  /**
   * Renders a picker with a date that follows the survey update permission.
   * @param {Object} props The picker props.
   * @returns {Promise<void>} Resolves after rendering.
   */
  const renderPicker = (props) =>
    renderWithProviders(<PickerWithProps pickerProps={props} />)

  test('Should clear the date of an editable field', async () => {
    const update = jest.fn()
    await renderPicker({ update })
    await setSurveyUpdatePermission(true)

    fireEvent.click(screen.getByRole('button', { name: 'Clear' }))

    expect(update).toHaveBeenCalledWith(null)
    expect(screen.queryByRole('button', { name: 'Clear' })).toBeNull()
  })

  test('Should not offer clearing the date without the permission', async () => {
    await renderPicker({ update: jest.fn() })
    await setSurveyUpdatePermission(false)

    expect(screen.queryByRole('button', { name: 'Clear' })).toBeNull()
  })

  test('Should not offer clearing the date of a preview', async () => {
    await renderPicker({ update: jest.fn(), previewDisabled: true })
    await setSurveyUpdatePermission(true)

    expect(screen.queryByRole('button', { name: 'Clear' })).toBeNull()
  })

  test('Should not offer clearing an empty field', async () => {
    await renderPicker({ update: jest.fn(), defaultValue: null })
    await setSurveyUpdatePermission(true)

    expect(screen.queryByRole('button', { name: 'Clear' })).toBeNull()
  })

  test('Should not open the calendar without the permission', async () => {
    await renderPicker({ update: jest.fn() })
    await setSurveyUpdatePermission(false)

    const openButton = screen.getByRole('button', { name: 'Open calendar' })
    // Announced as unavailable
    expect(openButton).toBeDisabled()
    fireEvent.click(openButton)

    expect(screen.queryByRole('dialog')).toBeNull()
  })
})
