import { DragDropContext, Droppable } from '@hello-pangea/dnd'

import { useAppState } from '../../../hooks'
import {
  errorToast,
  runWithSyncQueryNotifications,
  STATES,
} from '../../../helpers'
import { getTooltipMessages } from 'helpers/options'

/** Droppable list wrapper that blocks dropping when the survey is active or the user lacks update permission. */
export const DragAndDrop = ({
  children,
  onDragStart,
  onDragEnd,
  droppableId,
  className,
  direction = 'vertical',
  dataTestId = 'drag-and-drop',
  isDropDisabled = false,
  surveyActiveDisable = true,
}) => {
  const [isSurveyActive] = useAppState(STATES.IS_SURVEY_ACTIVE)
  const [hasSurveyUpdatePermission] = useAppState(
    STATES.HAS_SURVEY_UPDATE_PERMISSION
  )
  const disabled =
    (isSurveyActive && surveyActiveDisable) ||
    isDropDisabled ||
    !hasSurveyUpdatePermission

  /** Shows an error toast and passes the drop on as cancelled (`destination: null`) when reordering is not allowed, so consumers can still clean up drag state. */
  const handleOnDragEnd = (result) => {
    if ((isSurveyActive && surveyActiveDisable) || !hasSurveyUpdatePermission) {
      // A missing permission comes first: Deactivating wouldn't help
      errorToast(
        hasSurveyUpdatePermission
          ? getTooltipMessages().ACTIVE_DISABLED
          : getTooltipMessages().NO_PERMISSION
      )

      onDragEnd({ ...result, destination: null })
      return
    }

    runWithSyncQueryNotifications(() => onDragEnd(result))
  }

  return (
    <div data-testid={dataTestId}>
      <DragDropContext onDragStart={onDragStart} onDragEnd={handleOnDragEnd}>
        <Droppable
          isDropDisabled={disabled}
          direction={direction}
          key={droppableId}
          droppableId={droppableId}
        >
          {(provided) => (
            <div
              className={className}
              ref={provided.innerRef}
              {...provided.droppableProps}
            >
              {children}
              {provided.placeholder}
            </div>
          )}
        </Droppable>
      </DragDropContext>
    </div>
  )
}
