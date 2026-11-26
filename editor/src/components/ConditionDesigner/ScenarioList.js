import { format } from 'util'
import React, { useCallback, useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import classNames from 'classnames'

import { useAppState, useBuffer, useFocused, useSurvey } from 'hooks'
import {
  createBufferOperation,
  QUESTION_RELEVANCE_DEFAULT_VALUE,
  STATES,
} from 'helpers'
import { Button } from 'components'
import { CloseCircleIcon } from 'components/icons'
import { getTooltipMessages } from 'helpers/options'
import { TooltipContainer } from 'components/TooltipContainer/TooltipContainer'

import {
  getApiOperationActions,
  getCurrentQuestionInfo,
  replaceQuestionInSurvey,
  showDeleteScenarioOverlay,
} from './utils'

/**
 * Lists the question's condition scenarios. A scenario opens in the condition
 * designer, read-only for users without survey update permission. Deleting it
 * needs the content delete permission.
 * @param {Object} props Component properties.
 * @param {Object} props.question The question with its scenarios.
 * @param {Function} props.setScenarioToPatch Opens a scenario in the condition designer.
 * @param {string} props.pendingScenarioName The id of a scenario that is being saved.
 * @param {Function} props.setPendingScenarioName Sets the id of the scenario that is being saved.
 * @returns {JSX.Element} The scenario list.
 */
export const ScenarioList = ({
  question,
  setScenarioToPatch,
  pendingScenarioName,
  setPendingScenarioName,
}) => {
  const { surveyId } = useParams()
  const { update } = useSurvey(surveyId)
  const { focused } = useFocused()
  const { addToBuffer } = useBuffer()
  // Deleting a scenario needs the content delete permission
  const [hasDeletePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_DELETE_PERMISSION
  )

  const scenarios = question.scenarios || []

  const [hasTempId, setHasTempId] = useState(!!pendingScenarioName)

  useEffect(() => {
    if (!pendingScenarioName) return

    const processedScenario = scenarios.find(
      (scenario) => scenario.scid === pendingScenarioName
    )

    if (processedScenario) {
      const tempIdExists = processedScenario.conditions.some((condition) =>
        condition.cid.toString().includes('temp')
      )
      setHasTempId(tempIdExists)

      if (pendingScenarioName && !tempIdExists) {
        setPendingScenarioName(null)
      }
    }
  }, [question, pendingScenarioName, scenarios])

  const handleDeleteScenario = (scenarioId) => {
    // This runs from the delete confirmation popup, which can outlive this
    // render: find the question in the current survey. Do nothing if the
    // question or the scenario is gone meanwhile, e.g. the group was deleted,
    // or a refresh replaced the scenarios with an ExpressionScript condition.
    const { question: currentQuestion } = getCurrentQuestionInfo(question.qid)
    const scenarioExists = (currentQuestion?.scenarios ?? []).some(
      (scenario) => scenario.scid === scenarioId
    )
    if (!scenarioExists) return

    const properties = {
      qid: currentQuestion.qid,
      scenarios: [
        {
          scid: scenarioId,
          action: getApiOperationActions().SCENARIO.DELETE,
        },
      ],
    }

    const operation = createBufferOperation(currentQuestion.qid)
      .questionCondition(currentQuestion.qid)
      .delete()
    operation.qid = currentQuestion.qid
    operation.props = properties
    addToBuffer(operation)

    const remainingScenarios = currentQuestion.scenarios.filter(
      (scenario) => scenario.scid !== scenarioId
    )
    // A copy: the cached survey must only change through `update`
    const updatedQuestion = {
      ...currentQuestion,
      scenarios: remainingScenarios,
      // The last scenario is removed: the question has no condition anymore
      ...(remainingScenarios.length === 0 && {
        relevance: QUESTION_RELEVANCE_DEFAULT_VALUE,
      }),
    }
    replaceQuestionInSurvey(updatedQuestion, update)
  }

  const isPendingAndHasTempId = useCallback(
    (scenario) => scenario.scid === pendingScenarioName && hasTempId,
    [pendingScenarioName, hasTempId]
  )

  return (
    <div className="d-grid gap-2">
      {scenarios.map((scenario) => {
        return (
          <div
            key={scenario.scid}
            id={`scenario-${scenario.scid}`}
            className={classNames('scenario-list-item', {
              disabled: isPendingAndHasTempId(scenario),
            })}
          >
            <span
              className="fw-medium"
              style={{ cursor: 'pointer' }}
              onClick={() =>
                setScenarioToPatch({
                  ...scenario,
                  qid: focused.qid,
                })
              }
            >
              {format(t('Scenario %s'), scenario.scid)}
            </span>
            <div className="d-flex gap-2">
              <TooltipContainer
                tip={getTooltipMessages().NO_PERMISSION}
                showTip={!hasDeletePermission}
              >
                <Button
                  className="d-flex align-items-center p-0 text-secondary"
                  variant="link"
                  onClick={() =>
                    showDeleteScenarioOverlay(
                      scenario.scid,
                      handleDeleteScenario
                    )
                  }
                  disabled={!hasDeletePermission}
                  ariaLabel={format(t('Delete scenario %s'), scenario.scid)}
                >
                  <CloseCircleIcon />
                </Button>
              </TooltipContainer>
            </div>
          </div>
        )
      })}
    </div>
  )
}
