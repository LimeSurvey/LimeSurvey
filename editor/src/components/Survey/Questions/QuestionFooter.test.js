// Import shared mocks
import 'tests/mocks'

import { screen, fireEvent } from '@testing-library/react'

import { renderWithProviders, setAppState } from 'tests/testUtils'
import { getSiteUrl, STATES } from 'helpers'
import surveyData from 'helpers/data/survey-detail.json'

import { QuestionFooter } from './QuestionFooter'

const mockHandleRemove = jest.fn()

describe('QuestionFooter', () => {
  const question = { qid: 42, gid: 7 }
  let openSpy

  beforeEach(async () => {
    openSpy = jest.spyOn(window, 'open').mockImplementation(() => {})
    await renderWithProviders(
      <QuestionFooter
        question={question}
        handleRemove={mockHandleRemove}
        handleDuplicate={() => {}}
        isFocused
      />
    )
  })

  afterEach(() => {
    openSpy.mockRestore()
  })

  test('Opens the question preview URL in a new tab when the preview icon is clicked', async () => {
    const previewIcon = await screen.findByTestId(
      'question-footer-preview-icon'
    )

    fireEvent.click(previewIcon)

    expect(openSpy).toHaveBeenCalledTimes(1)
    const [url, target] = openSpy.mock.calls[0]
    expect(target).toBe('_blank')
    expect(url).toContain(
      getSiteUrl(
        `/survey/index/action/previewquestion/sid/${surveyData.surveyId}/gid/${question.gid}/qid/${question.qid}/lang/`
      )
    )
  })

  describe('delete permission', () => {
    afterEach(async () => {
      await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    })

    test('Hides the delete icon without the content delete permission', async () => {
      await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

      expect(screen.queryByTestId('question-footer-delete-icon')).toBeNull()
      expect(
        screen.getByTestId('question-footer-copy-icon')
      ).toBeInTheDocument()
    })

    test('Shows the delete icon with the content delete permission only', async () => {
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, false)
      await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

      expect(
        screen.getByTestId('question-footer-delete-icon')
      ).toBeInTheDocument()
    })

    test('Keeps the question when the deletion is refused', async () => {
      fireEvent.click(screen.getByTestId('question-footer-delete-icon'))
      // E.g. taken away while the confirmation was open: The save queue
      // refuses the deletion
      await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

      fireEvent.click(await screen.findByRole('button', { name: 'Delete' }))

      expect(mockHandleRemove).not.toHaveBeenCalled()
    })

    test('Removes the question once the deletion is queued', async () => {
      fireEvent.click(screen.getByTestId('question-footer-delete-icon'))

      fireEvent.click(await screen.findByRole('button', { name: 'Delete' }))

      expect(mockHandleRemove).toHaveBeenCalledTimes(1)
    })
  })

  describe('copy permission', () => {
    afterEach(async () => {
      await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
      await setAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION, true)
    })

    // A copy is a new question, and the questions after it move down
    test.each([
      ['create', STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION],
      ['update', STATES.HAS_SURVEY_UPDATE_PERMISSION],
    ])(
      'Hides the copy icon without the content %s permission',
      async (_name, state) => {
        await setAppState(state, false)

        expect(screen.queryByTestId('question-footer-copy-icon')).toBeNull()
        expect(
          screen.getByTestId('question-footer-preview-icon')
        ).toBeInTheDocument()
      }
    )

    test('Shows the copy icon with the create and update permissions', () => {
      expect(
        screen.getByTestId('question-footer-copy-icon')
      ).toBeInTheDocument()
    })
  })
})
