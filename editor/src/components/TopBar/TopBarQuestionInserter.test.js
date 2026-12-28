import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { cloneDeep } from 'lodash'

import surveyData from 'helpers/data/survey-detail.json'
import { STATES } from 'helpers/constants/constants'
import { TopBarQuestionInserter } from './TopBarQuestionInserter'

let mockSurvey = {}
const mockUpdate = jest.fn()
const mockAddToBuffer = jest.fn()

// The permissions a test takes away: All others are granted
let mockRevokedPermissions = []
// Other app state values a test sets, and the values set by the inserter
let mockAppStateValues = {}
let mockAppStateConfigs = {}
const mockSetAppState = jest.fn()

// Mock the defining files, not the hooks barrel
jest.mock('hooks/useAppState', () => ({
  // The permissions are loaded independently of the survey
  useAppState: (key, initValue, config) => {
    mockAppStateConfigs[key] = config
    return [
      key.startsWith('has_survey_')
        ? !mockRevokedPermissions.includes(key)
        : (mockAppStateValues[key] ?? initValue),
      (value) => mockSetAppState(key, value),
    ]
  },
}))
jest.mock('hooks/useSurvey', () => ({
  useSurvey: () => ({ survey: mockSurvey, update: mockUpdate, language: 'en' }),
}))
jest.mock('hooks/useBuffer', () => ({
  useBuffer: () => ({ addToBuffer: mockAddToBuffer }),
}))
jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ setFocused: jest.fn(), groupIndex: undefined }),
}))

describe('TopBarQuestionInserter', () => {
  const originalT = global.t

  beforeEach(() => {
    global.t = (text) => text
    mockRevokedPermissions = []
    mockAppStateValues = {}
    mockSetAppState.mockReset()
    mockUpdate.mockReset()
    mockAddToBuffer.mockReset()
  })

  afterEach(() => {
    global.t = originalT
  })

  test('Should not keep the import request or the opener after a reload', () => {
    mockSurvey = cloneDeep(surveyData.survey)
    render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)

    expect(mockAppStateConfigs[STATES.IS_IMPORTING_QUESTION]).toEqual({
      meta: { persist: false },
    })
    expect(mockAppStateConfigs[STATES.QUESTION_INSERTER_OPENER]).toEqual({
      meta: { persist: false },
    })
  })

  describe('While the survey is loading', () => {
    beforeEach(() => {
      // useSurvey returns an empty survey until the survey is loaded
      mockSurvey = {}
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should open with disabled question types', () => {
      expect(screen.getByTestId('question-type-listradio')).toBeDisabled()
    })

    test('Should not add a question group', async () => {
      await userEvent.click(screen.getByText('Add question group'))

      expect(mockUpdate).not.toHaveBeenCalled()
      expect(mockAddToBuffer).not.toHaveBeenCalled()
    })
  })

  describe('Once the survey is loaded', () => {
    beforeEach(() => {
      // The inserter changes the survey object it adds to
      mockSurvey = cloneDeep(surveyData.survey)
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should enable the question types', () => {
      expect(screen.getByTestId('question-type-listradio')).toBeEnabled()
    })

    test('Should be a dialog named by its title', () => {
      expect(
        screen.getByRole('dialog', { name: 'Add question' })
      ).toBeInTheDocument()
    })

    test('Should add a question type on Enter', async () => {
      await userEvent.keyboard('[ArrowDown]')
      expect(screen.getByTestId('question-type-listradio')).toHaveFocus()

      await userEvent.keyboard('[Enter]')

      expect(mockAddToBuffer).toHaveBeenCalledTimes(1)
      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_ADDING_QUESTION_OR_GROUP,
        false
      )
    })

    test('Should close the inserter and open the import question modal', async () => {
      await userEvent.click(screen.getByTestId('question-inserter-import'))

      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_ADDING_QUESTION_OR_GROUP,
        false
      )
      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.IS_IMPORTING_QUESTION,
        true
      )
    })

    test('Should add a question group', async () => {
      await userEvent.click(screen.getByText('Add question group'))

      expect(mockUpdate).toHaveBeenCalled()
      expect(mockAddToBuffer).toHaveBeenCalled()
    })
  })

  describe('Closing', () => {
    let opener

    beforeEach(() => {
      mockSurvey = cloneDeep(surveyData.survey)
      mockAppStateValues = { [STATES.QUESTION_INSERTER_OPENER]: ':r5:' }
      opener = document.createElement('button')
      opener.dataset.inserterOpener = ':r5:'
      document.body.appendChild(opener)
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    afterEach(() => {
      opener.remove()
    })

    test('Should forget the add button that opened it when closed', () => {
      cleanup()

      expect(mockSetAppState).toHaveBeenCalledWith(
        STATES.QUESTION_INSERTER_OPENER,
        null
      )
    })

    test('Should keep the add button for the import modal to focus', async () => {
      await userEvent.click(screen.getByTestId('question-inserter-import'))
      cleanup()

      expect(mockSetAppState).not.toHaveBeenCalledWith(
        STATES.QUESTION_INSERTER_OPENER,
        null
      )
    })

    test('Should focus the search field when opened', () => {
      expect(screen.getByTestId('question-type-search')).toHaveFocus()
    })

    test.each([
      [
        'the close button',
        () => userEvent.click(screen.getByLabelText('Close')),
      ],
      ['Escape', () => userEvent.keyboard('[Escape]')],
    ])(
      'Should close with %s and focus the add button that opened it',
      async (_, close) => {
        await close()

        expect(mockSetAppState).toHaveBeenCalledWith(
          STATES.IS_ADDING_QUESTION_OR_GROUP,
          false
        )
        expect(opener).toHaveFocus()
      }
    )

    test('Should stay open on Escape pressed outside of it', async () => {
      opener.focus()
      await userEvent.keyboard('[Escape]')

      expect(mockSetAppState).not.toHaveBeenCalledWith(
        STATES.IS_ADDING_QUESTION_OR_GROUP,
        false
      )
    })
  })

  describe('Without the permission to import survey content', () => {
    beforeEach(() => {
      mockRevokedPermissions = [STATES.HAS_SURVEY_CONTENT_IMPORT_PERMISSION]
      mockSurvey = cloneDeep(surveyData.survey)
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should hide importing a question', () => {
      expect(screen.queryByText('Import question')).toBeNull()
      expect(screen.getByText('Add question group')).toBeInTheDocument()
    })
  })

  describe('Without the permission to add survey content', () => {
    beforeEach(() => {
      mockRevokedPermissions = [STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION]
      mockSurvey = cloneDeep(surveyData.survey)
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should hide adding a question group', () => {
      expect(screen.queryByText('Add question group')).toBeNull()
    })
  })

  describe('With the permission to add survey content only', () => {
    beforeEach(() => {
      // Adding a group needs the create permission, not the update one
      mockRevokedPermissions = [STATES.HAS_SURVEY_UPDATE_PERMISSION]
      mockSurvey = cloneDeep(surveyData.survey)
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should add a question group', async () => {
      await userEvent.click(screen.getByText('Add question group'))

      expect(mockUpdate).toHaveBeenCalled()
      expect(mockAddToBuffer).toHaveBeenCalled()
    })
  })
})
