import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

import 'tests/mocks'
import {
  renderWithProviders,
  setAppState,
  setSurveyUpdatePermission,
} from 'tests/testUtils'
import { STATES } from 'helpers'

import { AddScenario } from './AddScenario'
import { ConditionDesigner } from './ConditionDesigner'
import { ScenarioList } from './ScenarioList'
import { ExpressionScript } from './ExpressionScript/ExpressionScript'
import { ExpressionScriptInputBox } from './ExpressionScript/ExpressionScriptInputBox'
import { ExpressionScriptEditorOverlay } from './Overlays/ExpressionScriptEditorOverlay'

jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ focused: { qid: 1 }, setFocused: jest.fn() }),
}))

const question = {
  qid: 1,
  relevance: 'Q0 == "Y"',
  scenarios: [{ scid: 1, conditions: [] }],
}

const questionWithoutCondition = { qid: 1, relevance: '1', scenarios: [] }

describe('Condition designer without survey update permission', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

  test('disables the button to add a scenario', async () => {
    const onShowPanel = jest.fn()
    await renderWithProviders(<AddScenario onShowPanel={onShowPanel} />)
    await setSurveyUpdatePermission(false)
    // A read-only user may not add content either
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    const add = screen.getByRole('button', { name: 'New logic' })
    expect(add).toBeDisabled()
    await userEvent.click(add)

    expect(onShowPanel).not.toHaveBeenCalled()
  })

  test('opens a scenario to view it and disables deleting it', async () => {
    const setScenarioToPatch = jest.fn()
    await renderWithProviders(
      <ScenarioList
        question={question}
        setScenarioToPatch={setScenarioToPatch}
      />
    )
    await setSurveyUpdatePermission(false)
    // A read-only user may not delete either
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

    expect(
      screen.getByRole('button', { name: 'Delete scenario 1' })
    ).toBeDisabled()
    await userEvent.click(screen.getByText('Scenario 1'))

    expect(setScenarioToPatch).toHaveBeenCalled()
  })

  test('opens an existing expression to view it and disables resetting it', async () => {
    const onShowPanel = jest.fn()
    await renderWithProviders(
      <ExpressionScriptInputBox question={question} onShowPanel={onShowPanel} />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.getByRole('button', { name: 'Expand expression script' })
    ).toBeEnabled()
    expect(
      screen.getByRole('button', { name: 'Delete all conditions' })
    ).toBeDisabled()
    await userEvent.click(screen.getByText('Q0 == "Y"'))

    expect(onShowPanel).toHaveBeenCalled()
  })

  test('does not open an empty expression', async () => {
    const onShowPanel = jest.fn()
    await renderWithProviders(
      <ExpressionScriptInputBox
        question={questionWithoutCondition}
        onShowPanel={onShowPanel}
      />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.getByRole('button', { name: 'Expand expression script' })
    ).toBeDisabled()
    await userEvent.click(screen.getByText('Enter expression...'))

    expect(onShowPanel).not.toHaveBeenCalled()
  })

  test('shows a scenario read-only in the condition designer', async () => {
    await renderWithProviders(
      <ConditionDesigner
        question={question}
        survey={{ sid: 1, questionGroups: [] }}
        update={jest.fn()}
        language="en"
        groupIndex={0}
        questionIndex={0}
      />
    )
    await setSurveyUpdatePermission(false)

    expect(screen.getByRole('group', { name: 'Scenario' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Apply' })).toBeDisabled()
  })

  test('shows the expression read-only in the expression panel', async () => {
    await renderWithProviders(<ExpressionScript question={question} />)
    await setSurveyUpdatePermission(false)

    expect(document.querySelector('[aria-readonly="true"]')).not.toBeNull()
    expect(screen.getByRole('button', { name: 'Apply' })).toBeDisabled()
  })

  test('shows the expression read-only in the expression popup', async () => {
    await renderWithProviders(
      <ExpressionScriptEditorOverlay
        question={question}
        onApply={jest.fn()}
        readOnly={true}
      />
    )

    expect(document.querySelector('[aria-readonly="true"]')).not.toBeNull()
    expect(screen.getByRole('button', { name: 'Apply' })).toBeDisabled()
  })

  test('disables deleting a scenario without the content delete permission', async () => {
    await setSurveyUpdatePermission(true)
    await renderWithProviders(
      <ScenarioList question={question} setScenarioToPatch={jest.fn()} />
    )
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

    expect(
      screen.getByRole('button', { name: 'Delete scenario 1' })
    ).toBeDisabled()
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
  })

  test('disables adding a scenario without the content create permission', async () => {
    await setSurveyUpdatePermission(true)
    await renderWithProviders(<AddScenario onShowPanel={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.getByRole('button', { name: 'New logic' })).toBeDisabled()
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })
})
