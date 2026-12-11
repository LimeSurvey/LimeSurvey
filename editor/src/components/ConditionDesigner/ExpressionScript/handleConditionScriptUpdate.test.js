import { handleConditionScriptUpdate } from './handleConditionScriptUpdate'
import { replaceQuestionInSurvey, showSuccessMessage } from '../utils'

jest.mock('../utils', () => ({
  ...jest.requireActual('../utils'),
  // Question 5 has no condition, question 6 one; any other question is gone
  getCurrentQuestionInfo: (qid) => ({
    question: {
      5: { qid: 5, relevance: '1', scenarios: [] },
      6: { qid: 6, relevance: 'Q2 == "N"', scenarios: [] },
    }[qid],
  }),
  replaceQuestionInSurvey: jest.fn(),
  showSuccessMessage: jest.fn(),
}))

describe('handleConditionScriptUpdate', () => {
  beforeEach(() => {
    replaceQuestionInSurvey.mockClear()
    showSuccessMessage.mockClear()
  })

  // E.g. without the permission: The popup stays open with the draft
  test('Keeps the condition and the popup when the change is refused', () => {
    const onNavigateBack = jest.fn()

    const applied = handleConditionScriptUpdate(
      'Q1 == "Y"',
      5,
      () => false,
      jest.fn(),
      onNavigateBack
    )

    expect(applied).toBe(false)
    expect(replaceQuestionInSurvey).not.toHaveBeenCalled()
    expect(onNavigateBack).not.toHaveBeenCalled()
    expect(showSuccessMessage).not.toHaveBeenCalled()
  })

  test('Applies the condition and closes the popup once the change is queued', () => {
    const onNavigateBack = jest.fn()

    const applied = handleConditionScriptUpdate(
      'Q1 == "Y"',
      5,
      () => true,
      jest.fn(),
      onNavigateBack
    )

    expect(applied).toBe(true)
    expect(replaceQuestionInSurvey).toHaveBeenCalledTimes(1)
    expect(onNavigateBack).toHaveBeenCalledTimes(1)
    expect(showSuccessMessage).toHaveBeenCalledTimes(1)
  })

  // Nothing to apply: The popup closes and the editor goes back, as nothing
  // is refused
  test.each([
    ['the script is unchanged', 'Q2 == "N"', 6],
    ['the question is gone, e.g. deleted by a refresh', 'Q1 == "Y"', 99],
  ])('Closes the popup without a change when %s', (_case, script, qid) => {
    const addToBuffer = jest.fn(() => true)
    const onNavigateBack = jest.fn()

    const canClose = handleConditionScriptUpdate(
      script,
      qid,
      addToBuffer,
      jest.fn(),
      onNavigateBack
    )

    expect(canClose).toBe(true)
    expect(onNavigateBack).toHaveBeenCalledTimes(1)
    expect(addToBuffer).not.toHaveBeenCalled()
    expect(replaceQuestionInSurvey).not.toHaveBeenCalled()
    expect(showSuccessMessage).not.toHaveBeenCalled()
  })
})
