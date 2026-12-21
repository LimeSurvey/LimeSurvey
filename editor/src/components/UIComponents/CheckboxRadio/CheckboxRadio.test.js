import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'

import { CheckboxRadio } from './CheckboxRadio'

const options = [
  { label: 'One', value: 'one' },
  { label: 'Two', value: 'two' },
]

// The test wrapper replaces the update prop, so the calls are checked on onChange
const renderCheckboxRadio = (onChange) =>
  renderWithProviders(
    <CheckboxRadio
      id="checkbox-radio-test"
      options={options}
      value={{ one: true, two: false }}
      onChange={onChange}
      noPermissionDisabled={true}
    />
  )

describe('CheckboxRadio reset', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.IS_SURVEY_ACTIVE, false)
  })

  test('Should hide the reset without survey update permission', async () => {
    const onChange = jest.fn()
    await renderCheckboxRadio(onChange)
    await setSurveyUpdatePermission(false)

    expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull()
    expect(screen.getByLabelText('One')).toBeDisabled()
    expect(onChange).not.toHaveBeenCalled()
  })

  test('Should hide the reset without access to the field', async () => {
    await renderWithProviders(
      <CheckboxRadio
        id="checkbox-radio-test"
        options={options}
        value={{ one: true, two: false }}
        noAccessDisabled={true}
      />
    )

    expect(screen.queryByRole('button', { name: 'Reset' })).toBeNull()
  })

  test('Should keep the reset visible but disabled on an active survey', async () => {
    await renderWithProviders(
      <CheckboxRadio
        id="checkbox-radio-test"
        options={options}
        value={{ one: true, two: false }}
        activeDisabled={true}
      />
    )
    await setAppState(STATES.IS_SURVEY_ACTIVE, true)

    expect(screen.getByRole('button', { name: 'Reset' })).toBeDisabled()
  })

  test('Should reset the options with survey update permission', async () => {
    const onChange = jest.fn()
    await renderCheckboxRadio(onChange)
    await setSurveyUpdatePermission(true)

    await userEvent.click(screen.getByRole('button', { name: 'Reset' }))

    expect(onChange).toHaveBeenCalledWith({ one: false, two: false })
  })
})
