import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import ColorPicker from './ColorPicker'

describe('ColorPicker', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should not open the picker without survey update permission', async () => {
    await renderWithProviders(
      <ColorPicker
        value="#ff0000"
        mainText="Theme color"
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(false)

    const swatch = screen.getByRole('button', { name: 'Theme color' })
    expect(swatch).toBeDisabled()
    await userEvent.click(swatch)

    expect(screen.queryByText('Hex')).toBeNull()
  })

  test('Should open the picker with survey update permission', async () => {
    await renderWithProviders(
      <ColorPicker
        value="#ff0000"
        mainText="Theme color"
        noPermissionDisabled={true}
      />
    )
    await setSurveyUpdatePermission(true)

    await userEvent.click(screen.getByRole('button', { name: 'Theme color' }))

    expect(screen.getByText('Hex')).toBeInTheDocument()
  })

  test('Should only contain phrasing content in the swatch button', async () => {
    await renderWithProviders(
      <ColorPicker value="#ff0000" mainText="Theme color" />
    )

    const swatch = screen.getByRole('button', { name: 'Theme color' })
    expect(swatch.querySelector('div')).toBeNull()
  })
})
