import { act, fireEvent, screen } from '@testing-library/react'
import { EditorView } from '@codemirror/view'

import 'tests/mocks'
import { renderWithProviders, setSurveyUpdatePermission } from 'tests/testUtils'
import { endExpiredLogin } from 'helpers/authState'
import { UNSAVED_CHANGES_LOST_KEY } from 'helpers/constants/constants'
import { queryClient } from 'queryClient'

import { ConditionDesigner } from './ConditionDesigner'
import { ExpressionScript } from './ExpressionScript/ExpressionScript'

jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ focused: { qid: 1 }, setFocused: jest.fn() }),
}))

const question = { qid: 1, relevance: 'Q0 == "Y"', scenarios: [] }

const savedScenario = {
  qid: 1,
  scid: 1,
  conditions: [
    { cid: 5, qid: 1, scenario: 1, cfieldname: '', method: '==', value: '' },
  ],
}

// Whether the user is told that changes are lost when the login ends now
const isLossReported = () => {
  queryClient.setQueryData(['authCheck'], true)
  act(() => {
    endExpiredLogin({})
  })
  return queryClient.getQueryData([UNSAVED_CHANGES_LOST_KEY]) === true
}

describe('Conditions that are not applied when the login ends', () => {
  // The code editor measures its text, which jsdom doesn't support
  const { getClientRects } = Range.prototype
  beforeAll(() => {
    Range.prototype.getClientRects = () => []
  })
  afterAll(() => {
    Range.prototype.getClientRects = getClientRects
  })

  beforeEach(() => setSurveyUpdatePermission(true))

  afterEach(() => {
    queryClient.removeQueries({ queryKey: ['authCheck'] })
    queryClient.removeQueries({ queryKey: [UNSAVED_CHANGES_LOST_KEY] })
  })

  const openScenario = () =>
    renderWithProviders(
      <ConditionDesigner
        question={question}
        scenarioToPatch={savedScenario}
        survey={{ sid: 1, questionGroups: [] }}
        update={jest.fn()}
        language="en"
        groupIndex={0}
        questionIndex={0}
      />
    )

  test('are reported for a changed scenario', async () => {
    await openScenario()
    fireEvent.change(screen.getByPlaceholderText('Scenario'), {
      target: { value: '2' },
    })

    expect(isLossReported()).toBe(true)
  })

  test('are not reported for an unchanged scenario', async () => {
    await openScenario()

    expect(isLossReported()).toBe(false)
  })

  test('are reported for a changed expression', async () => {
    await renderWithProviders(<ExpressionScript question={question} />)
    const editor = EditorView.findFromDOM(
      document.querySelector('.expression-script-panel-editor .cm-editor') ??
        document.querySelector('.cm-editor')
    )
    act(() => editor.dispatch({ changes: { from: 0, insert: 'not ' } }))

    expect(isLossReported()).toBe(true)
  })

  test.each([
    ['an unchanged expression', question],
    ['a question without a condition', { qid: 1 }],
  ])('are not reported for %s', async (_, openedQuestion) => {
    await renderWithProviders(<ExpressionScript question={openedQuestion} />)

    expect(isLossReported()).toBe(false)
  })
})
