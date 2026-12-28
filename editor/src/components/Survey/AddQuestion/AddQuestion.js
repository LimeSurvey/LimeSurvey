import { useId } from 'react'
import { format } from 'util'
import { Button } from 'react-bootstrap'
import classnames from 'classnames'

import { useAppState } from 'hooks'
import { STATES } from 'helpers'
import { getTooltipMessages } from 'helpers/options'
import { TooltipContainer } from 'components'
import { AddIcon, CloseIcon } from 'components/icons'

/**
 * Moves the focus back to the add button that opened the question inserter.
 * @param {?string} openerId The opener id of the add button.
 * @returns {void}
 */
export const focusQuestionInserterOpener = (openerId) => {
  Array.from(document.querySelectorAll('[data-inserter-opener]'))
    .find((button) => button.dataset.inserterOpener === openerId)
    ?.focus()
}

/**
 * Renders the button that opens the question and group inserter. It is hidden
 * without the content create permission, which adding a question or a group
 * needs, and disabled on an active survey.
 * @param {Object} props Component properties.
 * @param {boolean} props.toggleDarkOnOpen Whether the button turns dark while the inserter is open.
 * @param {?number} props.groupIndex The index of the group to add the question to.
 * @param {?string} props.groupName The name of that group, to tell the add buttons apart.
 * @param {Function} props.onClick Called after the inserter was toggled.
 * @param {?string} props.id The container's id.
 * @param {string} props.className Extra classes for the container.
 * @returns {?JSX.Element} The add button, or nothing without permission.
 */
export const AddQuestion = ({
  toggleDarkOnOpen = false,
  groupIndex = null,
  groupName = null,
  onClick = () => {},
  id = null,
  className = '',
}) => {
  const openerId = useId()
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
  const [, setInserterOpener] = useAppState(
    STATES.QUESTION_INSERTER_OPENER,
    null,
    { meta: { persist: false } }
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
            setInserterOpener(openerId)
            onClick()
          }}
          variant={
            isAddingQuestionOrGroup && toggleDarkOnOpen ? 'dark' : 'primary'
          }
          className={classnames(
            'add-question-button d-flex align-items-center justify-content-center'
          )}
          aria-label={
            isAddingQuestionOrGroup
              ? t('Close')
              : groupName
                ? format(t('Add question to group %s'), groupName)
                : t('Add question')
          }
          data-inserter-opener={openerId}
          data-testid="add-question-button"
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
