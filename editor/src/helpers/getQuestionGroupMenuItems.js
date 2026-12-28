import { getTooltipMessages } from './options'

/**
 * Returns the actions of a question group's menu that the user may use.
 * Actions the permissions don't allow are hidden (see useQuestionGroupPermissions),
 * on an active survey they're disabled.
 * @param {Object} options The menu options.
 * @param {Function} options.onDuplicate Duplicates the group.
 * @param {Function} options.onDelete Deletes the group.
 * @param {boolean} options.isSurveyActive Whether the survey is active.
 * @param {boolean} options.mayDuplicate Whether the permissions allow duplicating the group.
 * @param {boolean} options.mayDelete Whether the permissions allow deleting the group.
 * @returns {Object[]} The menu entries, empty without any action.
 */
export const getQuestionGroupMenuItems = ({
  onDuplicate,
  onDelete,
  isSurveyActive,
  mayDuplicate,
  mayDelete,
}) => {
  if (!mayDuplicate && !mayDelete) {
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
    mayDuplicate && {
      type: 'item',
      label: t('Duplicate group'),
      icon: 'ri-file-copy-line',
      onClick: onDuplicate,
      testId: 'duplicate-button',
      disabled,
    },
    mayDelete && {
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
