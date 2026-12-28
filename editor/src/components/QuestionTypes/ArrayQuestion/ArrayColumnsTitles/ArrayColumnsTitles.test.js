import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { SCALE_1, SCALE_2, STATES } from 'helpers'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'
import { ArrayColumnsTitles } from './ArrayColumnsTitles'

describe('ArrayColumnsTitles subquestion relevance', () => {
  const relevanceKey = ['appState', STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR]
  const relevanceBoxes = () =>
    screen.queryAllByRole('textbox', { name: /Relevance equation/ })

  afterEach(() => {
    queryClient.removeQueries({ queryKey: relevanceKey, exact: true })
  })

  const renderTitles = async ({
    questionThemeName = getQuestionTypeInfo().ARRAY_COLUMN.theme,
    subquestions = [],
    answers = [],
    isFocused = true,
    isRelevanceVisible = true,
    handleChildRelevanceUpdate = jest.fn(),
    scaleId = SCALE_1,
    isArrayDualScale = false,
  } = {}) => {
    queryClient.setQueryData(relevanceKey, isRelevanceVisible)
    await renderWithProviders(
      <ArrayColumnsTitles
        question={{ qid: 1, questionThemeName, subquestions, answers }}
        isFocused={isFocused}
        scaleId={scaleId}
        isArrayDualScale={isArrayDualScale}
        highestSubquestionWidth={100}
        arrayAnswersWidth={[]}
        setArrayAnswersWidth={jest.fn()}
        setNumberOfHorizontalEntities={jest.fn()}
        onDragEndCallback={jest.fn()}
        handleChildRelevanceUpdate={handleChildRelevanceUpdate}
      />
    )
  }

  const columnSubquestions = [
    { qid: 11, title: 'SQ001', relevance: 'Q1 == "Y"', scaleId: SCALE_1 },
    { qid: 12, title: 'SQ002', relevance: '', scaleId: SCALE_1 },
  ]

  test('shows the relevance under each column of array by column', async () => {
    await renderTitles({ subquestions: columnSubquestions })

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
    await renderTitles({ subquestions: columnSubquestions, isFocused: false })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('passes a changed relevance with its subquestion', async () => {
    const handleChildRelevanceUpdate = jest.fn()
    await renderTitles({
      subquestions: columnSubquestions,
      handleChildRelevanceUpdate,
    })

    fireEvent.change(
      screen.getByRole('textbox', {
        name: /^Relevance equation for SQ002\b/,
      }),
      { target: { value: '0' } }
    )

    expect(handleChildRelevanceUpdate).toHaveBeenCalledWith({
      newRelevance: '0',
      childIndex: 0,
      childArray: [expect.objectContaining({ title: 'SQ002' })],
    })
  })

  test('never shows a relevance on the scale 2 columns of array texts', async () => {
    await renderTitles({
      questionThemeName: getQuestionTypeInfo().ARRAY_TEXT.theme,
      subquestions: [
        { qid: 11, title: 'SQ001', relevance: '', scaleId: SCALE_1 },
        { qid: 21, title: 'SC001', relevance: '', scaleId: SCALE_2 },
      ],
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('never shows a relevance on the answer columns of an array', async () => {
    await renderTitles({
      questionThemeName: getQuestionTypeInfo().ARRAY.theme,
      subquestions: columnSubquestions,
      answers: [{ aid: 31, code: 'A1', scaleId: SCALE_1 }],
    })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test.each([
    ['shows', 'the second', SCALE_2, true],
    ['hides', 'the first', SCALE_1, false],
  ])(
    '%s the dual scale relevance header above %s scale',
    async (_, __, scaleId, isShown) => {
      await renderTitles({
        questionThemeName: getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme,
        subquestions: columnSubquestions,
        answers: [{ aid: 31, code: 'A1', scaleId }],
        scaleId,
        isArrayDualScale: true,
      })

      expect(
        screen.queryAllByRole('button', { name: 'Help for Relevance equation' })
      ).toHaveLength(isShown ? 1 : 0)
    }
  )
})
