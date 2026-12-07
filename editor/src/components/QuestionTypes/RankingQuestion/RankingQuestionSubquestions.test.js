import 'tests/mocks'

import { fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'
import { RankingQuestionSubquestions } from './RankingQuestionSubquestions'

describe('RankingQuestionSubquestions subquestion relevance', () => {
  const relevanceKey = ['appState', STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR]
  const languageKey = ['appState', STATES.ACTIVE_LANGUAGE]
  const relevanceBoxes = () =>
    screen.queryAllByRole('textbox', { name: /Relevance equation/ })

  const subquestions = [
    {
      qid: 11,
      title: 'SQ001',
      relevance: 'Q1 == "Y"',
      l10ns: { en: { question: 'rank 1' } },
    },
    {
      qid: 12,
      title: 'SQ002',
      relevance: '',
      l10ns: { en: { question: 'rank 2' } },
    },
  ]

  afterEach(() => {
    queryClient.removeQueries({ queryKey: relevanceKey, exact: true })
    queryClient.removeQueries({ queryKey: languageKey, exact: true })
  })

  const renderSubquestions = async ({
    isFocused = true,
    isRelevanceVisible = true,
    handleChildRelevanceUpdate = jest.fn(),
  } = {}) => {
    queryClient.setQueryData(relevanceKey, isRelevanceVisible)
    queryClient.setQueryData(languageKey, 'en')
    await renderWithProviders(
      <RankingQuestionSubquestions
        question={{ qid: 1, subquestions }}
        isFocused={isFocused}
        handleChildAdd={jest.fn()}
        handleSubquestionUpdate={jest.fn()}
        handleOnDragEnd={jest.fn()}
        handleRemovingSubquestions={jest.fn()}
        handleChildCodeUpdate={jest.fn()}
        handleChildRelevanceUpdate={handleChildRelevanceUpdate}
      />
    )
  }

  test('shows the relevance of each subquestion', async () => {
    await renderSubquestions()

    expect(
      screen.getByRole('textbox', {
        name: 'Relevance equation of subquestion SQ001',
      })
    ).toHaveValue('Q1 == "Y"')
    expect(
      screen.getByRole('textbox', {
        name: 'Relevance equation of subquestion SQ002',
      })
    ).toHaveValue('')
  })

  test('hides the relevance when the question is not focused', async () => {
    await renderSubquestions({ isFocused: false })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('hides the relevance when turned off', async () => {
    await renderSubquestions({ isRelevanceVisible: false })

    expect(relevanceBoxes()).toHaveLength(0)
  })

  test('passes a changed relevance with the position of the subquestion', async () => {
    const handleChildRelevanceUpdate = jest.fn()
    await renderSubquestions({ handleChildRelevanceUpdate })

    fireEvent.change(
      screen.getByRole('textbox', {
        name: 'Relevance equation of subquestion SQ002',
      }),
      { target: { value: '0' } }
    )

    expect(handleChildRelevanceUpdate).toHaveBeenCalledWith({
      newRelevance: '0',
      childIndex: 1,
      childArray: subquestions,
    })
  })
})
