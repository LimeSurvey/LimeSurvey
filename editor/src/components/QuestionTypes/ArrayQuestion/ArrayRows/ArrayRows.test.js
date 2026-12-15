import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { SCALE_1, SCALE_2, STATES } from 'helpers'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'
import { ArrayRows } from './ArrayRows'

describe('ArrayRows subquestion relevance', () => {
  const relevanceKey = ['appState', STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR]
  const relevanceBoxes = () =>
    screen.queryAllByRole('textbox', { name: /Relevance equation/ })

  afterEach(() => {
    queryClient.removeQueries({ queryKey: relevanceKey, exact: true })
  })

  const renderRows = async ({
    questionThemeName = getQuestionTypeInfo().ARRAY.theme,
    subquestions = [],
    answers = [],
    scaleId = SCALE_1,
    isFocused = true,
    isRelevanceVisible = true,
    handleChildRelevanceUpdate = jest.fn(),
    showRelevanceColumn,
  } = {}) => {
    queryClient.setQueryData(relevanceKey, isRelevanceVisible)
    await renderWithProviders(
      <ArrayRows
        question={{ qid: 1, questionThemeName, subquestions, answers }}
        language="en"
        isFocused={isFocused}
        scaleId={scaleId}
        highestWidth={100}
        arrayAnswersWidth={[]}
        subQuestionsHeight={[]}
        setVerticalEntitiesInfo={jest.fn()}
        onDragEndCallback={jest.fn()}
        handleChildRelevanceUpdate={handleChildRelevanceUpdate}
        showRelevanceColumn={showRelevanceColumn}
      />
    )
  }

  const pointChoiceSubquestions = [
    { qid: 11, title: 'SQ001', relevance: 'Q1 == "Y"', scaleId: SCALE_1 },
    { qid: 12, title: 'SQ002', relevance: '', scaleId: SCALE_1 },
  ]

  test('shows the relevance of each subquestion row', async () => {
    await renderRows({ subquestions: pointChoiceSubquestions })

    expect(
      screen.getByRole('textbox', {
        name: /^Relevance equation for SQ001\b/,
      })
    ).toHaveValue('Q1 == "Y"')
    expect(
      screen.getByRole('textbox', {
        name: /^Relevance equation for SQ002\b/,
      })
    ).toHaveValue('')
  })

  test('hides the relevance when the question is not focused', async () => {
    await renderRows({
      subquestions: pointChoiceSubquestions,
      isFocused: false,
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('hides the relevance on rows that leave it to another block', async () => {
    await renderRows({
      subquestions: pointChoiceSubquestions,
      showRelevanceColumn: false,
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('hides the relevance when turned off', async () => {
    await renderRows({
      subquestions: pointChoiceSubquestions,
      isRelevanceVisible: false,
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('passes the changed subquestion for array texts', async () => {
    const subquestions = [
      { qid: 11, title: 'SQ001', relevance: '', scaleId: SCALE_1 },
      { qid: 21, title: 'SC001', relevance: '', scaleId: SCALE_2 },
      { qid: 12, title: 'SQ002', relevance: '', scaleId: SCALE_1 },
    ]
    const handleChildRelevanceUpdate = jest.fn()
    await renderRows({
      questionThemeName: getQuestionTypeInfo().ARRAY_TEXT.theme,
      subquestions,
      handleChildRelevanceUpdate,
    })

    expect(relevanceBoxes()).toHaveLength(2)

    fireEvent.change(
      screen.getByRole('textbox', {
        name: /^Relevance equation for SQ002\b/,
      }),
      { target: { value: '0' } }
    )

    expect(handleChildRelevanceUpdate).toHaveBeenCalledWith({
      newRelevance: '0',
      childIndex: 0,
      childArray: [expect.objectContaining({ qid: 12, title: 'SQ002' })],
    })
  })

  test('never shows a relevance on the answer rows of array by column', async () => {
    await renderRows({
      questionThemeName: getQuestionTypeInfo().ARRAY_COLUMN.theme,
      subquestions: pointChoiceSubquestions,
      answers: [{ aid: 31, code: 'A1', scaleId: SCALE_1 }],
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })
})
