import { cleanup, screen } from '@testing-library/react'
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
import { ConditionDesignerSection } from './ConditionDesignerSection'
import { ScenarioList } from './ScenarioList'
import { ConditionItem } from './ConditionItem'
import { ExpressionScript } from './ExpressionScript/ExpressionScript'
import { ExpressionScriptInputBox } from './ExpressionScript/ExpressionScriptInputBox'
import { ExpressionScriptEditorOverlay } from './Overlays/ExpressionScriptEditorOverlay'
import { getConditionTypeInfo } from './utils'

jest.mock('hooks/useFocused', () => ({
  useFocused: () => ({ focused: { qid: 1 }, setFocused: jest.fn() }),
}))

const question = {
  qid: 1,
  relevance: 'Q0 == "Y"',
  scenarios: [{ scid: 1, conditions: [] }],
}

const questionWithoutCondition = { qid: 1, relevance: '1', scenarios: [] }

const conditionItemProps = {
  index: 0,
  condition: {
    cid: 5,
    cfieldname: '',
    sourceType: getConditionTypeInfo().SOURCE.QUESTION,
  },
  previousQuestions: [],
  updateCondition: jest.fn(),
  removeCondition: jest.fn(),
  survey: { sid: 1, questionGroups: [] },
  isUpdateAction: true,
}

const designerProps = {
  question: { qid: 1, relevance: '1', scenarios: [] },
  survey: { sid: 1, questionGroups: [] },
  update: jest.fn(),
  language: 'en',
  groupIndex: 0,
  questionIndex: 0,
}

const savedScenario = {
  qid: 1,
  scid: 1,
  conditions: [
    {
      cid: 5,
      qid: 1,
      scenario: 1,
      cfieldname: '',
      method: '==',
      value: '',
    },
  ],
}

describe('Condition designer without survey update permission', () => {
  afterEach(async () => {
    await setSurveyUpdatePermission(true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, true)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, true)
  })

  test('hides the button to add a scenario', async () => {
    await renderWithProviders(<AddScenario onShowPanel={jest.fn()} />)
    await setSurveyUpdatePermission(false)
    // A read-only user may not add content either
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.getByText('Condition designer')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'New logic' })).toBeNull()
    expect(screen.queryByText('New logic')).toBeNull()
  })

  test('opens a scenario to view it and hides deleting it', async () => {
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
      screen.queryByRole('button', { name: 'Delete scenario 1' })
    ).toBeNull()
    await userEvent.click(screen.getByText('Scenario 1'))

    expect(setScenarioToPatch).toHaveBeenCalled()
  })

  test('opens an existing expression to view it and hides resetting it', async () => {
    const onShowPanel = jest.fn()
    await renderWithProviders(
      <ExpressionScriptInputBox question={question} onShowPanel={onShowPanel} />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.getByRole('button', { name: 'Expand expression script' })
    ).toBeEnabled()
    expect(
      screen.queryByRole('button', { name: 'Delete all conditions' })
    ).toBeNull()
    await userEvent.click(screen.getByText('Q0 == "Y"'))

    expect(onShowPanel).toHaveBeenCalled()
  })

  test('offers nothing to open for an empty expression', async () => {
    const onShowPanel = jest.fn()
    await renderWithProviders(
      <ExpressionScriptInputBox
        question={questionWithoutCondition}
        onShowPanel={onShowPanel}
      />
    )
    await setSurveyUpdatePermission(false)

    expect(
      screen.queryByRole('button', { name: 'Expand expression script' })
    ).toBeNull()
    expect(screen.queryByText('Enter expression...')).toBeNull()
    await userEvent.click(screen.getByText('None'))

    expect(onShowPanel).not.toHaveBeenCalled()
  })

  test('shows a scenario read-only in the condition designer, without actions', async () => {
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
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

    // Read-only rather than disabled, so the scenario number stays copyable
    const scenarioInput = screen.getByPlaceholderText('Scenario')
    expect(scenarioInput).toHaveAttribute('readonly')
    expect(scenarioInput).toBeEnabled()
    expect(screen.queryByRole('button', { name: 'Apply' })).toBeNull()
    expect(screen.queryByText('Add condition')).toBeNull()
  })

  test('shows the expression read-only in the expression panel, without Apply', async () => {
    await renderWithProviders(<ExpressionScript question={question} />)
    await setSurveyUpdatePermission(false)

    expect(document.querySelector('[aria-readonly="true"]')).not.toBeNull()
    expect(screen.queryByRole('button', { name: 'Apply' })).toBeNull()
  })

  test('shows the expression read-only in the expression popup, without Apply', async () => {
    await renderWithProviders(
      <ExpressionScriptEditorOverlay
        question={question}
        onApply={jest.fn()}
        readOnly={true}
      />
    )

    expect(document.querySelector('[aria-readonly="true"]')).not.toBeNull()
    expect(screen.queryByRole('button', { name: 'Apply' })).toBeNull()
    expect(screen.queryByText('Edit or copy large conditions')).toBeNull()
    expect(screen.getByRole('button', { name: 'Close' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Cancel' })).toBeNull()
  })

  test('hides deleting a scenario without the content delete permission', async () => {
    await setSurveyUpdatePermission(true)
    await renderWithProviders(
      <ScenarioList question={question} setScenarioToPatch={jest.fn()} />
    )
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

    expect(
      screen.queryByRole('button', { name: 'Delete scenario 1' })
    ).toBeNull()
  })

  test('hides adding a scenario without the content create permission', async () => {
    await setSurveyUpdatePermission(true)
    await renderWithProviders(<AddScenario onShowPanel={jest.fn()} />)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.queryByRole('button', { name: 'New logic' })).toBeNull()
  })

  test('hides deleting a saved condition without the content delete permission', async () => {
    await renderWithProviders(
      <ConditionItem {...conditionItemProps} canDelete={false} />
    )
    expect(
      screen.queryByRole('button', { name: 'Delete condition' })
    ).toBeNull()

    cleanup()
    await renderWithProviders(
      <ConditionItem {...conditionItemProps} canDelete={true} />
    )
    expect(
      screen.getByRole('button', { name: 'Delete condition' })
    ).toBeInTheDocument()
  })

  test('locks a condition whose change the user may not save', async () => {
    await renderWithProviders(
      <ConditionItem {...conditionItemProps} isLocked={true} />
    )

    expect(screen.getByRole('group', { name: 'Condition 1' })).toBeDisabled()
  })

  // The field the condition checks: A question, or a participant attribute
  const sourceFieldNames = {
    [getConditionTypeInfo().SOURCE.QUESTION]: 'Q1',
    [getConditionTypeInfo().SOURCE.PARTICIPANT_DATA]: '{TOKEN:FIRSTNAME}',
  }

  // A disabled fieldset doesn't stop the dropdowns: Their menus open in a portal.
  // A disabled dropdown ignores the pointer (pointer-events: none).
  const getDropdownControls = async (isLocked, sourceType) => {
    await renderWithProviders(
      <ConditionItem
        {...conditionItemProps}
        condition={{
          ...conditionItemProps.condition,
          sourceType,
          cfieldname: sourceFieldNames[sourceType],
          method: '==',
          targetType: getConditionTypeInfo().TARGET.ANSWER_OPTIONS,
          answers: [],
        }}
        isLocked={isLocked}
      />
    )
    const controls = document.querySelectorAll('.select__control')
    expect(controls.length).toBeGreaterThanOrEqual(3)
    return [...controls]
  }

  // A question or a participant attribute as the source of the condition
  const sourceTypes = Object.entries(getConditionTypeInfo().SOURCE)

  test.each(sourceTypes)(
    'disables the dropdowns of a locked condition on a %s source',
    async (_name, sourceType) => {
      const controls = await getDropdownControls(true, sourceType)

      controls.forEach((control) =>
        expect(control).toHaveClass('select__control--is-disabled')
      )
    }
  )

  test.each(sourceTypes)(
    'keeps the dropdowns of a condition the user may change enabled on a %s source',
    async (_name, sourceType) => {
      const controls = await getDropdownControls(false, sourceType)

      controls.forEach((control) =>
        expect(control).not.toHaveClass('select__control--is-disabled')
      )
    }
  )

  test('lets a user with only the create permission build a new scenario', async () => {
    await renderWithProviders(<ConditionDesigner {...designerProps} />)
    await setSurveyUpdatePermission(false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION, false)

    expect(screen.getByRole('group', { name: 'Scenario' })).toBeEnabled()
    expect(screen.getByRole('group', { name: 'Condition 1' })).toBeEnabled()
    expect(screen.getByText('Add condition')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Apply' })).toBeInTheDocument()
  })

  test('lets a user with only the delete permission remove saved conditions', async () => {
    await renderWithProviders(
      <ConditionDesigner {...designerProps} scenarioToPatch={savedScenario} />
    )
    await setSurveyUpdatePermission(false)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.getByRole('group', { name: 'Condition 1' })).toBeDisabled()
    expect(screen.queryByText('Add condition')).toBeNull()
    expect(
      screen.getByRole('button', { name: 'Delete condition' })
    ).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Apply' })).toBeInTheDocument()
  })

  test('hides adding conditions to a saved scenario without the create permission', async () => {
    await renderWithProviders(
      <ConditionDesigner {...designerProps} scenarioToPatch={savedScenario} />
    )
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, false)

    expect(screen.getByRole('group', { name: 'Condition 1' })).toBeEnabled()
    expect(screen.queryByText('Add condition')).toBeNull()
  })

  test('keeps the actions with all permissions', async () => {
    await renderWithProviders(<AddScenario onShowPanel={jest.fn()} />)

    expect(screen.getByRole('button', { name: 'New logic' })).toBeEnabled()
  })
})

describe('Condition designer section', () => {
  const renderSection = (sectionQuestion) =>
    renderWithProviders(
      <ConditionDesignerSection
        question={sectionQuestion}
        onShowPanel={jest.fn()}
        onNavigateBack={jest.fn()}
        setScenarioToPatch={jest.fn()}
      />
    )
  const setPermissions = async (update, create) => {
    await setSurveyUpdatePermission(update)
    await setAppState(STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION, create)
  }

  afterEach(async () => {
    await setPermissions(true, true)
  })

  test('is hidden without a condition when the user may not add one', async () => {
    await renderSection(questionWithoutCondition)
    await setPermissions(false, false)

    expect(screen.queryByText('Condition designer')).toBeNull()
  })

  test('shows the scenarios to a user who may not add conditions', async () => {
    await renderSection({
      ...questionWithoutCondition,
      scenarios: question.scenarios,
    })
    await setPermissions(false, false)

    expect(screen.getByText('Condition designer')).toBeInTheDocument()
    expect(screen.getByText('Scenario 1')).toBeInTheDocument()
  })

  test('shows the condition script to a user who may not add conditions', async () => {
    await renderSection({ ...questionWithoutCondition, relevance: 'Q0 == "Y"' })
    await setPermissions(false, false)

    expect(screen.getByText('Condition designer')).toBeInTheDocument()
    expect(screen.getByText('Q0 == "Y"')).toBeInTheDocument()
  })

  test.each([
    ['the create permission', false, true],
    ['the update permission', true, false],
  ])(
    'is shown without a condition to a user with %s',
    async (_, update, create) => {
      await renderSection(questionWithoutCondition)
      await setPermissions(update, create)

      expect(screen.getByText('Condition designer')).toBeInTheDocument()
    }
  )
})
