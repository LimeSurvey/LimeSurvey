import { getTooltipMessages } from './options'

/**
 * Returns the actions of a question group's menu that the user may use.
 * Duplicating adds a group (content create), deleting needs content delete:
 * Actions without the permission are hidden, on an active survey they're disabled.
 * @param {Object} options The menu options.
 * @param {Function} options.onDuplicate Duplicates the group.
 * @param {Function} options.onDelete Deletes the group.
 * @param {boolean} options.isSurveyActive Whether the survey is active.
 * @param {boolean} options.hasCreatePermission Whether the user may add survey content.
 * @param {boolean} options.hasDeletePermission Whether the user may delete survey content.
 * @returns {Object[]} The menu entries, empty without any action.
 */
export const getQuestionGroupMenuItems = ({
  onDuplicate,
  onDelete,
  isSurveyActive,
  hasCreatePermission,
  hasDeletePermission,
}) => {
  if (!hasCreatePermission && !hasDeletePermission) {
    return []
  }

  const disabled = {
    state: isSurveyActive,
    tooltip: getTooltipMessages().ACTIVE_DISABLED,
  }

  return [
    {
      type: 'header',
      label: t('Group actions'),
    },
    hasCreatePermission && {
      type: 'item',
      label: t('Duplicate group'),
      icon: 'ri-file-copy-line',
      onClick: onDuplicate,
      testId: 'duplicate-button',
      disabled,
    },
    hasDeletePermission && {
      type: 'item',
      label: t('Delete group'),
      icon: 'ri-delete-bin-line',
      onClick: onDelete,
      className: 'text-danger',
      testId: 'delete-button',
      disabled,
    },
  ].filter(Boolean)
}
