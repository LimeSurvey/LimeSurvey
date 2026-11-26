import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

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
  })

  test('Should not reset the options without survey update permission', async () => {
    const onChange = jest.fn()
    await renderCheckboxRadio(onChange)
    await setSurveyUpdatePermission(false)

    const reset = screen.getByRole('button', { name: 'Reset' })
    expect(reset).toBeDisabled()
    await userEvent.click(reset)

    expect(onChange).not.toHaveBeenCalled()
  })

  test('Should reset the options with survey update permission', async () => {
    const onChange = jest.fn()
    await renderCheckboxRadio(onChange)
    await setSurveyUpdatePermission(true)

    await userEvent.click(screen.getByRole('button', { name: 'Reset' }))

    expect(onChange).toHaveBeenCalledWith({ one: false, two: false })
  })
})
