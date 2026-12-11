import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { cloneDeep } from 'lodash'

import surveyData from 'helpers/data/survey-detail.json'
import { TopBarQuestionInserter } from './TopBarQuestionInserter'

let mockSurvey = {}
const mockUpdate = jest.fn()
const mockAddToBuffer = jest.fn()

// Mock the defining files, not the hooks barrel
jest.mock('hooks/useAppState', () => ({
  // The permissions are loaded independently of the survey
  useAppState: (key, initValue) => [
    key === 'has_survey_update_permission' ? true : initValue,
    jest.fn(),
  ],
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
// The question types come from the API: Use the ones of a default installation, plus a plugin question
// type that stores its answers like a list (radio): Its question theme has the settings of listradio
jest.mock('hooks/useQuestionTypes', () => {
  const { getDefaultQuestionTypes } = jest.requireActual(
    'helpers/getDefaultQuestionTypes'
  )
  const defaults = getDefaultQuestionTypes('en')
  return {
    useQuestionTypes: () => ({
      ...defaults,
      questionTypes: {
        ...defaults.questionTypes,
        demo_list: {
          name: 'demo_list',
          type: 'demo_list',
          title: 'Demo list',
          category: null,
          sortOrder: null,
          devOnly: false,
          visible: true,
          settings: { subquestions: '0', answerscales: '1' },
        },
      },
      getTitle: () => '',
      isFetching: false,
      isLoaded: true,
    }),
  }
})
// The editor entry of the plugin question type
jest.mock('plugins/PluginManager', () => ({
  __esModule: true,
  default: {
    getPlugin: (slot) =>
      slot === 'questiontypes:components'
        ? { demo_list: { view: () => null, category: 'singleChoice' } }
        : undefined,
  },
}))

describe('TopBarQuestionInserter', () => {
  const originalT = global.t

  beforeEach(() => {
    global.t = (text) => text
    mockUpdate.mockReset()
    mockAddToBuffer.mockReset()
  })

  afterEach(() => {
    global.t = originalT
  })

  describe('While the survey is loading', () => {
    beforeEach(() => {
      // useSurvey returns an empty survey until the survey is loaded
      mockSurvey = {}
      render(<TopBarQuestionInserter surveyID={surveyData.survey.sid} />)
    })

    test('Should open with disabled question types', () => {
      expect(screen.getByTestId('question-type-listradio')).toHaveClass(
        'disabled'
      )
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
      expect(screen.getByTestId('question-type-listradio')).not.toHaveClass(
        'disabled'
      )
    })

    test('Should add a question group', async () => {
      await userEvent.click(screen.getByText('Add question group'))

      expect(mockUpdate).toHaveBeenCalled()
      expect(mockAddToBuffer).toHaveBeenCalled()
    })

    test('Should start a plugin question type with the example answers of the type it stores like', async () => {
      await userEvent.click(screen.getByTestId('question-type-demo_list'))

      const questions = mockUpdate.mock.calls[0][0].questionGroups[0].questions
      const newQuestion = questions[questions.length - 1]
      expect(newQuestion.questionThemeName).toBe('demo_list')
      expect(newQuestion.answers).toHaveLength(2)
      expect(newQuestion.subquestions).toHaveLength(0)
    })
  })
})
