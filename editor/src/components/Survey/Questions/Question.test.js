import { screen } from '@testing-library/react'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'

import { Question } from './Question'

const question = {
  qid: 63,
  gid: 1,
  sid: 1,
  type: 'T',
  questionThemeName: 'longfreetext',
  title: 'Q1',
  l10ns: { en: { question: 'Question text' } },
  attributes: {},
}

// The question is focused and in view, so its move buttons are rendered
jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ focused: { qid: 63 }, setFocused: jest.fn() }),
}))
jest.mock('hooks/useInViewport', () => ({
  useIsInViewport: () => [{ current: null }, true],
}))
jest.mock('./QuestionHeader', () => ({ QuestionHeader: () => null }))
jest.mock('./QuestionBody', () => ({ QuestionBody: () => null }))
jest.mock('./QuestionFooter', () => ({
  QuestionFooter: () => <div data-testid="question-footer" />,
}))

const renderQuestion = () =>
  renderWithProviders(
    <Question
      language="en"
      question={question}
      update={jest.fn()}
      handleRemove={jest.fn()}
      handleDuplicate={jest.fn()}
      handleSwapQuestionPosition={jest.fn()}
      groupIndex={0}
      questionIndex={1}
      lastQuestionIndex={2}
      questionNumber={2}
      questionGroupIsOpen={true}
    />
  )

describe('Question move buttons', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should be hidden without survey update permission', async () => {
    await renderQuestion()
    await setSurveyUpdatePermission(false)

    expect(screen.queryByTestId('question-arrow-up-button')).toBeNull()
    expect(screen.queryByTestId('question-arrow-down-button')).toBeNull()
  })

  test('Should be shown and named with survey update permission', async () => {
    await renderQuestion()
    await setSurveyUpdatePermission(true)

    expect(screen.getByRole('button', { name: 'Move up' })).toBeEnabled()
    expect(screen.getByRole('button', { name: 'Move down' })).toBeEnabled()
  })
})

describe('Question footer', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
  })

  test('Should be shown without survey update permission: Its actions check their own', async () => {
    await renderQuestion()
    await setSurveyUpdatePermission(false)

    expect(screen.getByTestId('question-footer')).toBeInTheDocument()
    // Only the texts show the locked cursor, not the footer's actions
    expect(screen.getByTestId('question-locked-content')).toHaveClass(
      'cursor-not-allowed'
    )
    expect(
      screen.getByTestId('question-footer').closest('.cursor-not-allowed')
    ).toBeNull()
  })
})
