import 'tests/mocks'

import { DragDropContext, Droppable } from '@hello-pangea/dnd'
import { fireEvent, screen } from '@testing-library/react'
import { renderWithProviders } from 'tests/testUtils'
import { queryClient } from 'queryClient'
import { STATES } from 'helpers'
import { RankingAdvancedQuestionSubquestions } from './RankingAdvancedQuestionSubquestions'

describe('RankingAdvancedQuestionSubquestions subquestion relevance', () => {
  const relevanceKey = ['appState', STATES.SHOW_SUBQUESTION_RELEVANCE_IN_EDITOR]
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
  })

  const renderSubquestions = async ({
    isFocused = true,
    isRelevanceVisible = true,
    handleRelevanceUpdate = jest.fn(),
  } = {}) => {
    queryClient.setQueryData(relevanceKey, isRelevanceVisible)
    await renderWithProviders(
      <DragDropContext onDragEnd={jest.fn()}>
        <Droppable droppableId="ranking-advanced-subquestions">
          {(provided) => (
            <div ref={provided.innerRef} {...provided.droppableProps}>
              <RankingAdvancedQuestionSubquestions
                qid={1}
                language="en"
                subquestions={subquestions}
                isFocused={isFocused}
                handleCodeUpdate={jest.fn()}
                handleRelevanceUpdate={handleRelevanceUpdate}
              />
              {provided.placeholder}
            </div>
          )}
        </Droppable>
      </DragDropContext>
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
    const handleRelevanceUpdate = jest.fn()
    await renderSubquestions({ handleRelevanceUpdate })

    fireEvent.change(
      screen.getByRole('textbox', {
        name: 'Relevance equation of subquestion SQ002',
      }),
      { target: { value: '0' } }
    )

    expect(handleRelevanceUpdate).toHaveBeenCalledWith({
      newRelevance: '0',
      childIndex: 1,
      childArray: subquestions,
    })
  })

  test('keeps the drag handle inside the subquestion box', async () => {
    await renderSubquestions()

    const editors = document.querySelectorAll(
      '.ranking-advanced-subquestion-editor'
    )
    expect(editors).toHaveLength(2)
    editors.forEach((editor) => {
      expect(
        editor.querySelector('[data-rfd-drag-handle-draggable-id]')
      ).toBeInTheDocument()
    })
  })
})
