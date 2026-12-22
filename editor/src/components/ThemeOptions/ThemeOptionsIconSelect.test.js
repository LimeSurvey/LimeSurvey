import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import ThemeOptionsIconSelect from './ThemeOptionsIconSelect'

const options = [
  { value: 'one', label: 'Option one' },
  { value: 'two', label: 'Option two' },
]

describe('ThemeOptionsIconSelect', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should not open the options without survey update permission', async () => {
    await renderWithProviders(
      <ThemeOptionsIconSelect
        options={options}
        value="one"
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(false)

    const toggle = screen.getByRole('button', { name: 'Select an option' })
    expect(toggle).toBeDisabled()
    await userEvent.click(toggle)

    expect(screen.queryByText('Option two')).toBeNull()
  })

  test('Should open the options with survey update permission', async () => {
    await renderWithProviders(
      <ThemeOptionsIconSelect
        options={options}
        value="one"
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(true)

    await userEvent.click(
      screen.getByRole('button', { name: 'Select an option' })
    )

    expect(screen.getByText('Option two')).toBeInTheDocument()
  })

  test('Should only contain phrasing content in the swatch button', async () => {
    await renderWithProviders(
      <ThemeOptionsIconSelect options={options} value="one" />
    )

    const swatch = screen.getByRole('button', { name: 'Select an option' })
    expect(swatch.querySelector('div')).toBeNull()
  })
})
