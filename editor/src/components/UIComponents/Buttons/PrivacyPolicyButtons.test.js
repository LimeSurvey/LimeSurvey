// Import shared mocks
import 'tests/mocks'

import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'
import { PrivacyPolicyButtons } from './PrivacyPolicyButtons'
import { fireEvent, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'

describe('PrivacyPolicyButtons', () => {
  beforeEach(async () => {
    const PrivacyPolicyButtonsWrapper = () => {
      const [value, setValue] = useState(1)
      return (
        <>
          <p className="d-none" data-testid="output">
            {value}
          </p>
          <PrivacyPolicyButtons
            labelText="Privacy Policy Buttons"
            value={value}
            update={(value) => setValue(value)}
          />
        </>
      )
    }

    await renderWithProviders(<PrivacyPolicyButtonsWrapper />)
  })

  test('Should display the label text', async () => {
    const labelText = screen.getByTestId('privacy-policy-buttons-label-text')
    expect(labelText.innerHTML).toBe('Privacy Policy Buttons')
  })

  test('Should output 1 when clicking on the inline button', async () => {
    const inlineButton = screen.getByTestId('inline-privacy-btn')
    const output = screen.getByTestId('output')

    await userEvent.click(inlineButton)
    expect(output.innerHTML).toBe('1')
  })

  test('Should output 2 when clicking on the pop-up button', async () => {
    const popupButton = screen.getByTestId('popup-privacy-btn')
    const output = screen.getByTestId('output')

    await userEvent.click(popupButton)
    expect(output.innerHTML).toBe('2')
  })

  test('Should output 0 when clicking on the no button', async () => {
    const noButton = screen.getByTestId('no-privacy-btn')
    const output = screen.getByTestId('output')

    await userEvent.click(noButton)
    expect(output.innerHTML).toBe('0')
  })
})

describe('PrivacyPolicyButtons permission lock', () => {
  const getOptions = () => screen.getAllByRole('radio')

  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should lock the options without survey update permission', async () => {
    await renderWithProviders(
      <PrivacyPolicyButtons value={0} noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(false)

    expect(getOptions()).toHaveLength(3)
    getOptions().forEach((option) => expect(option).toBeDisabled())
    // The visible buttons are announced as unavailable and skipped by Tab
    ;['inline-privacy-btn', 'popup-privacy-btn', 'no-privacy-btn'].forEach(
      (testId) => {
        expect(screen.getByTestId(testId)).toHaveAttribute(
          'aria-disabled',
          'true'
        )
        expect(screen.getByTestId(testId)).toHaveAttribute('tabindex', '-1')
      }
    )
  })

  /**
   * Renders the buttons with an update spy and the given permission.
   * @param {Function} update The update spy.
   * @param {boolean} hasPermission Whether the user may update the survey.
   * @returns {Promise<void>} Resolves after the permission is set.
   */
  const renderWithUpdate = async (update, hasPermission) => {
    // In a wrapper: The test wrapper would replace the update prop of its child
    await renderWithProviders(
      <div>
        <PrivacyPolicyButtons
          value={0}
          update={update}
          noPermissionDisabled={true}
        />
      </div>
    )
    await setSurveyUpdatePermission(hasPermission)
  }

  test('Should not change the option on a click without survey update permission', async () => {
    const update = jest.fn()
    await renderWithUpdate(update, false)

    fireEvent.click(screen.getByTestId('popup-privacy-btn'))

    expect(update).not.toHaveBeenCalled()
  })

  test('Should change the option on a click with survey update permission', async () => {
    const update = jest.fn()
    await renderWithUpdate(update, true)

    fireEvent.click(screen.getByTestId('popup-privacy-btn'))

    expect(update).toHaveBeenCalledWith(2)
  })

  test('Should keep the options editable with survey update permission', async () => {
    await renderWithProviders(
      <PrivacyPolicyButtons value={0} noPermissionDisabled={true} />
    )
    await setSurveyUpdatePermission(true)

    getOptions().forEach((option) => expect(option).toBeEnabled())
  })
})
