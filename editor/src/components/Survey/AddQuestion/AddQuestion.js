import { Button } from 'react-bootstrap'
import classnames from 'classnames'

import { useAppState } from 'hooks'
import { STATES } from 'helpers'
import { getTooltipMessages } from 'helpers/options'
import { TooltipContainer } from 'components'
import { AddIcon, CloseIcon } from 'components/icons'

/**
 * Renders the button that opens the question and group inserter. It is hidden
 * without the content create permission, which adding a question or a group
 * needs, and disabled on an active survey.
 * @param {Object} props Component properties.
 * @param {boolean} props.toggleDarkOnOpen Whether the button turns dark while the inserter is open.
 * @param {?number} props.groupIndex The index of the group to add the question to.
 * @param {Function} props.onClick Called after the inserter was toggled.
 * @param {?string} props.id The container's id.
 * @param {string} props.className Extra classes for the container.
 * @returns {?JSX.Element} The add button, or nothing without permission.
 */
export const AddQuestion = ({
  toggleDarkOnOpen = false,
  groupIndex = null,
  onClick = () => {},
  id = null,
  className = '',
}) => {
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE, false)
  // Adding a question or a group needs the content create permission
  const [hasCreatePermission] = useAppState(
    STATES.HAS_SURVEY_CONTENT_CREATE_PERMISSION
  )
  const [isAddingQuestionOrGroup, setIsAddingQuestionOrGroup] = useAppState(
    STATES.IS_ADDING_QUESTION_OR_GROUP,
    false
  )
  const [, setClickedQuestionGroupIndex] = useAppState(
    STATES.CLICKED_QUESTION_GROUP_INDEX,
    0
  )
  // Users who may add nothing don't see the button at all
  if (!hasCreatePermission) {
    return null
  }

  return (
    <div className={classnames('add-question-container', className)} id={id}>
      <TooltipContainer
        placement="bottom"
        tip={getTooltipMessages().ACTIVE_DISABLED}
        showTip={isSurveyActive}
      >
        <Button
          disabled={isSurveyActive}
          onClick={() => {
            setIsAddingQuestionOrGroup(!isAddingQuestionOrGroup)
            setClickedQuestionGroupIndex(groupIndex)
            onClick()
          }}
          variant={
            isAddingQuestionOrGroup && toggleDarkOnOpen ? 'dark' : 'primary'
          }
          className={classnames(
            'add-question-button d-flex align-items-center justify-content-center'
          )}
          data-testid="add-question-button"
          aria-label={
            isAddingQuestionOrGroup ? t('Close') : t('Add question or group')
          }
          aria-expanded={!!isAddingQuestionOrGroup}
        >
          {isAddingQuestionOrGroup ? (
            <CloseIcon className="text-white fill-current" />
          ) : (
            <AddIcon />
          )}
        </Button>
      </TooltipContainer>
    </div>
  )
}
