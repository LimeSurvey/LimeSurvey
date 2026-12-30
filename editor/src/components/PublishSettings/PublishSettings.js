import { useMemo } from 'react'
import { useParams } from 'react-router-dom'
import classNames from 'classnames'

import { useAppState, useSurveyArchive } from 'hooks'
import { STATES } from 'helpers'
import { Button, TooltipContainer } from 'components'
import { CheckIcon, StopIcon } from 'components/icons'

import { getActivationTip } from './getActivationTip'
import { Loader } from 'components/UIComponents/Loader/Loader'

export const PublishSettings = ({
  operationsLength = 0,
  triggerPublish,
  className = '',
}) => {
  const { surveyId } = useParams()
  const { surveyArchives } = useSurveyArchive(surveyId)
  const [surveyPublishRunning] = useAppState(
    STATES.SURVEY_PUBLISH_RUNNING,
    false
  )
  const [numberOfQuestions] = useAppState(STATES.NUMBER_OF_QUESTIONS)
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  // Activation has its own permission, independent of updating the survey
  const [hasSurveyActivationPermission] = useAppState(
    STATES.HAS_SURVEY_ACTIVATION_PERMISSION
  )
  const surveyHasArchivedResponses = useMemo(
    () => surveyArchives.length > 0,
    [surveyArchives]
  )

  const isButtonDisabled =
    surveyPublishRunning ||
    operationsLength ||
    numberOfQuestions === 0 ||
    !hasSurveyActivationPermission

  const buttonText = isSurveyActive
    ? t('Deactivate')
    : surveyHasArchivedResponses
      ? t('Reactivate')
      : t('Activate')

  // As the classic editor: Activating is offered disabled, deactivating is hidden
  if (isSurveyActive && !hasSurveyActivationPermission) {
    return null
  }

  return (
    <span data-testid="publish-settings">
      <TooltipContainer
        placement="bottom"
        showTip={true}
        tip={getActivationTip({
          isSurveyActive,
          numberOfQuestions,
          hasOperations: !!operationsLength,
          hasSurveyActivationPermission,
          surveyHasArchivedResponses,
        })}
      >
        <Button
          variant={isSurveyActive ? 'danger' : 'success'}
          className={classNames(
            'publish-button align-items-center d-flex ml-auto me-2',
            className
          )}
          onClick={() => triggerPublish()}
          disabled={isButtonDisabled}
          id="activate-survey-button"
        >
          {surveyPublishRunning ? (
            <Loader size={24} />
          ) : (
            <>
              <div
                className="d-flex align-items-center"
                style={{ width: '20px' }}
              >
                {isSurveyActive ? (
                  <StopIcon className="fill-current text-white me-1" />
                ) : (
                  <CheckIcon className="fill-current text-white me-1" />
                )}
              </div>
              <p className="m-0 text-white">{buttonText}</p>
            </>
          )}
        </Button>
      </TooltipContainer>
    </span>
  )
}
