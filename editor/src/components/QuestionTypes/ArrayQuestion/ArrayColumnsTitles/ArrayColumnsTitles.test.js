import 'tests/mocks'

import { act } from 'react'
import { fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'
import { WithCodesShown } from 'tests/surveyEditing'
import { queryClient } from 'queryClient'
import { Entities, SCALE_1, SCALE_2, STATES } from 'helpers'
import { getQuestionTypeInfo } from 'components/QuestionTypes/getQuestionTypeInfo'

import { ArrayColumnsTitles } from './ArrayColumnsTitles'

const answer = (aid, code, scaleId) => ({
  aid,
  code,
  scaleId,
  l10ns: { en: { answer: code, language: 'en' } },
})

const answers = [
  answer(11, 'A1', SCALE_1),
  answer(12, 'A2', SCALE_1),
  answer(21, 'B1', SCALE_2),
  answer(22, 'B2', SCALE_2),
]

describe('ArrayColumnsTitles of a dual scale array', () => {
  test.each([
    ['first', SCALE_1, 'A2', 1],
    ['second', SCALE_2, 'B2', 3],
  ])(
    'recoding an answer of the %s scale passes the answers of both scales',
    async (_scaleName, scaleId, code, childIndex) => {
      const handleChildCodeUpdate = jest.fn()
      await renderWithProviders(
        <WithCodesShown>
          <ArrayColumnsTitles
            question={{
              qid: 5,
              answers,
              subquestions: [],
              attributes: {},
              questionThemeName: getQuestionTypeInfo().ARRAY_DUAL_SCALE.theme,
            }}
            isFocused={true}
            highestSubquestionWidth={0}
            dragIconSize={22}
            highestHeight={0}
            isArrayDualScale={true}
            scaleId={scaleId}
            arrayAnswersWidth={[]}
            setArrayAnswersWidth={jest.fn()}
            setNumberOfHorizontalEntities={jest.fn()}
            headersHeight={[0, 0]}
            handleChildCodeUpdate={handleChildCodeUpdate}
          />
        </WithCodesShown>
      )
      await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 0))
      })

      fireEvent.change(
        screen.getByRole('textbox', { name: `Answer code ${code}` }),
        { target: { value: 'C9' } }
      )

      expect(handleChildCodeUpdate).toHaveBeenCalledWith(
        expect.objectContaining({
          newCode: 'C9',
          childIndex,
          childArray: answers,
          entityType: Entities.answer,
        })
      )
    }
  )
})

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
