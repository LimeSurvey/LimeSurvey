// Import shared mocks
import 'tests/mocks'

import { act, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import { renderWithProviders } from 'tests/testUtils'
import { FEEDBACK_TYPES, FeedbackEventHandler } from 'helpers'
import { FeedbackPopup } from './FeedbackPopup'

jest.mock('hooks/feedback/useCookieFeedbackStore', () => ({
  useCookieFeedbackStore: () => ({ updateFeedbackData: jest.fn() }),
}))

jest.mock('hooks/feedback/useFeedbackForm', () => ({
  useFeedbackForm: () => ({
    showFeedbackForm: jest.fn(),
    trackInitialLoad: jest.fn(),
    shouldShowFeedback: (feedbackType) => feedbackType === 'sharing',
  }),
}))

describe('FeedbackPopup', () => {
  const openPopup = async () => {
    await renderWithProviders(
      <>
        <button>Opener</button>
        <FeedbackPopup />
      </>
    )
    screen.getByRole('button', { name: 'Opener' }).focus()
    act(() => FeedbackEventHandler.requestFeedback(FEEDBACK_TYPES.SHARING))
  }

  test('Should be a dialog named after its title that takes the focus', async () => {
    await openPopup()

    const dialog = screen.getByRole('dialog')
    expect(dialog).toHaveAccessibleName()
    expect(dialog).toHaveAccessibleDescription()
    expect(dialog).toHaveFocus()
  })

  test('Should link the "Don\'t ask again" label to its checkbox', async () => {
    await openPopup()

    expect(
      screen.getByRole('checkbox', { name: "Don't ask again" })
    ).toBeInTheDocument()
  })

  test('Should close with its named close button and give the focus back', async () => {
    const user = userEvent.setup()
    await openPopup()

    await user.click(screen.getByRole('button', { name: 'Close' }))

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Opener' })).toHaveFocus()
  })

  test('Should keep the first opener when requested again while focused', async () => {
    const user = userEvent.setup()
    await openPopup()
    act(() => FeedbackEventHandler.requestFeedback(FEEDBACK_TYPES.SHARING))

    await user.click(screen.getByRole('button', { name: 'Close' }))

    expect(screen.getByRole('button', { name: 'Opener' })).toHaveFocus()
  })

  test('Should close with the Escape key', async () => {
    const user = userEvent.setup()
    await openPopup()

    await user.keyboard('{Escape}')

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })
})
