import { handleConditionScriptUpdate } from './handleConditionScriptUpdate'
import { replaceQuestionInSurvey, showSuccessMessage } from '../utils'

jest.mock('../utils', () => ({
  ...jest.requireActual('../utils'),
  getCurrentQuestionInfo: () => ({
    question: { qid: 5, relevance: '1', scenarios: [] },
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
})
