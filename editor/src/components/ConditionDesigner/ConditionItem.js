import React, { useState } from 'react'
import { format } from 'util'

import { Button } from 'components'
import { DeleteIcon, RecoverIcon } from 'components/icons'

import {
  AnswerOptionsSelect,
  AnswerTypeSelect,
  ConstantInput,
  OperatorSelect,
  ParticipantDataSelect,
  QuestionsAsAnswerSelect,
  QuestionsSelect,
  QuestionTypeToggle,
  RegexInput,
} from './ConditionFormFields'
import { getConditionTypeInfo } from './utils'

/**
 * Renders one condition of a scenario in the condition designer.
 * @param {Object} props Component properties.
 * @param {number} props.index The condition's position in the scenario.
 * @param {Object} props.condition The condition.
 * @param {Object} props.pervCondition The condition before it, for the AND/OR label.
 * @param {Array} props.previousQuestions The questions the condition can refer to.
 * @param {Function} props.updateCondition Changes a field of the condition.
 * @param {Function} props.removeCondition Removes an unsaved condition.
 * @param {boolean} props.isFirstQuestion Whether the question is the survey's first one.
 * @param {Object} props.survey The survey.
 * @param {boolean} props.isUpdateAction Whether a saved scenario is edited.
 * @param {boolean} props.isLocked Whether the user may not change the condition's fields.
 * @param {boolean} props.canDelete Whether the user may delete or remove the condition.
 * @returns {JSX.Element} The condition.
 */
export const ConditionItem = ({
  index,
  condition,
  pervCondition,
  previousQuestions,
  updateCondition,
  removeCondition,
  isFirstQuestion,
  survey,
  isUpdateAction,
  isLocked = false,
  canDelete = true,
}) => {
  const [isDeleted, setIsDeleted] = useState(condition.isDeleted || false)
  const conditionTypeInfo = getConditionTypeInfo()

  const handleToggleDelete = () => {
    if (condition.cid) {
      const newIsDeleted = !isDeleted
      setIsDeleted(newIsDeleted)
      updateCondition(index, 'isDeleted', newIsDeleted)
    } else {
      removeCondition(index)
    }
  }

  return (
    <div key={`condition-item-${index}`}>
      {index > 0 && (
        <div className="text-center text-muted mb-2">
          <strong>
            {pervCondition.cfieldname === condition.cfieldname
              ? t('OR')
              : t('AND')}
          </strong>
        </div>
      )}

      <div className="d-flex justify-content-between align-items-center mb-2">
        <span className="text-start text-muted fw-bold">
          {t('Display only if')}
        </span>
        {canDelete && (
          <Button
            variant="btn bg-transparent border-0 shadow-none p-0"
            onClick={handleToggleDelete}
            ariaLabel={
              isUpdateAction && isDeleted ? t('Restore') : t('Delete condition')
            }
          >
            {isUpdateAction && isDeleted ? (
              <RecoverIcon width="18" height="18" className="fill-current" />
            ) : (
              <DeleteIcon className="fill-current" />
            )}
          </Button>
        )}
      </div>

      <fieldset
        className={`${isDeleted ? 'disabled' : ''}`}
        disabled={isLocked}
        aria-label={format(t('Condition %s'), index + 1)}
      >
        <QuestionTypeToggle
          index={index}
          condition={condition}
          updateCondition={updateCondition}
          isFirstQuestion={isFirstQuestion}
          isLocked={isLocked}
        />

        <div className="mb-4">
          {condition.sourceType === conditionTypeInfo.SOURCE.QUESTION ? (
            <QuestionsSelect
              disabled={isLocked}
              index={index}
              condition={condition}
              updateCondition={updateCondition}
              previousQuestions={previousQuestions}
            />
          ) : (
            <ParticipantDataSelect
              disabled={isLocked}
              index={index}
              condition={condition}
              updateCondition={updateCondition}
              survey={survey}
            />
          )}
        </div>

        {condition.cfieldname !== '' && (
          <div className="mb-4">
            <OperatorSelect
              disabled={isLocked}
              index={index}
              condition={condition}
              updateCondition={updateCondition}
              survey={survey}
              previousQuestions={previousQuestions}
            />
          </div>
        )}

        {condition.cfieldname !== '' && condition.method !== '' && (
          <>
            <div className="mb-3">
              <span className="text-start text-muted fw-bold mb-2 d-block">
                {t('Reference value')}
              </span>
              <AnswerTypeSelect
                disabled={isLocked}
                index={index}
                condition={condition}
                updateCondition={updateCondition}
                previousQuestions={previousQuestions}
              />
            </div>

            {condition.targetType === conditionTypeInfo.TARGET.CONSTANT && (
              <ConstantInput
                index={index}
                condition={condition}
                updateCondition={updateCondition}
              />
            )}
            {condition.targetType ===
              conditionTypeInfo.TARGET.ANSWER_OPTIONS && (
              <AnswerOptionsSelect
                disabled={isLocked}
                index={index}
                condition={condition}
                updateCondition={updateCondition}
              />
            )}
            {condition.targetType ===
              conditionTypeInfo.TARGET.ANSWER_OF_OTHER_QUESTION && (
              <QuestionsAsAnswerSelect
                disabled={isLocked}
                index={index}
                condition={condition}
                updateCondition={updateCondition}
                previousQuestions={previousQuestions}
              />
            )}
            {condition.targetType ===
              conditionTypeInfo.TARGET.PARTICIPANT_DATA && (
              <ParticipantDataSelect
                disabled={isLocked}
                index={index}
                condition={condition}
                updateCondition={updateCondition}
                type="target"
                survey={survey}
              />
            )}
            {condition.targetType === conditionTypeInfo.TARGET.REGEX && (
              <RegexInput
                index={index}
                condition={condition}
                updateCondition={updateCondition}
              />
            )}
          </>
        )}
      </fieldset>
    </div>
  )
}
