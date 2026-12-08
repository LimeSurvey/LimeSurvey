import { useAppState } from 'hooks'
import { QUESTION_RELEVANCE_DEFAULT_VALUE, STATES } from 'helpers'

import { AddScenario } from './AddScenario'
import { ScenarioList } from './ScenarioList'
import { ExpressionScriptInputBox } from './ExpressionScript/ExpressionScriptInputBox'

/**
 * Renders the question's condition designer section: the button to add a
 * scenario, the saved scenarios and the condition script. The section is
 * hidden when the question has no condition and the user may not add one.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question, with its scenarios and relevance.
 * @param {Function} props.onShowPanel Opens the condition designer panels.
 * @param {Function} props.onNavigateBack Closes the condition designer panels.
 * @param {Function} props.setScenarioToPatch Sets the scenario opened in the designer.
 * @param {string} [props.pendingScenarioName] The name of a scenario being added.
 * @param {Function} [props.setPendingScenarioName] Sets the name of a scenario being added.
 * @returns {JSX.Element|null} The section, or null when there is nothing to show.
 */
export const ConditionDesignerSection = ({
  question,
  onShowPanel,
  onNavigateBack,
  setScenarioToPatch,
  pendingScenarioName,
  setPendingScenarioName,
}) => {
  const [hasUpdatePermission] = useAppState(STATES.HAS_SURVEY_UPDATE_PERMISSION)
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )

  const hasScenarios = !!question.scenarios?.length
  const hasScript =
    !!question.relevance &&
    question.relevance !== QUESTION_RELEVANCE_DEFAULT_VALUE
  // A scenario needs the content create permission, a script the update one
  const mayAddCondition = !!(hasCreatePermission || hasUpdatePermission)

  if (!hasScenarios && !hasScript && !mayAddCondition) {
    return null
  }

  return (
    <>
      <AddScenario
        key={`add-scenario-${question.qid}`}
        onShowPanel={onShowPanel}
      />

      {hasScenarios && (
        <ScenarioList
          key={`scenario-list-${question.qid}-${question.scenarios.length}`}
          question={question}
          setScenarioToPatch={setScenarioToPatch}
          pendingScenarioName={pendingScenarioName}
          setPendingScenarioName={setPendingScenarioName}
        />
      )}

      {question.relevance != null && (
        <ExpressionScriptInputBox
          key={`condition-expression-trigger-${question.qid}`}
          question={question}
          onShowPanel={onShowPanel}
          onNavigateBack={onNavigateBack}
        />
      )}
    </>
  )
}
