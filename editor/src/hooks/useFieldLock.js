import { getTooltipMessages } from 'helpers/options'
import { useAreaUpdatePermission } from 'providers/PermissionArea'

/**
 * Resolves whether a settings field is locked and which reason its tooltip shows.
 * Callers pass activeDisabled already resolved against the survey's active state.
 * A field locked only for a missing permission is read-only: Text fields use
 * readOnly instead of disabled then, so their content can still be copied.
 * @param {Object} props The field's lock props.
 * @param {boolean} props.activeDisabled Whether the field is locked because the survey is active.
 * @param {boolean} props.disabled Whether the field is disabled for another reason.
 * @param {boolean} props.noPermissionDisabled Whether the field is locked without survey update permission.
 * @param {boolean} props.noAccessDisabled Whether the field is locked because the user has no access to it.
 * @returns {{isDisabled: boolean, isReadOnly: boolean, isPermissionLocked: boolean, toolTip: string}}
 *   Whether the field is locked, whether it is locked only for a missing permission, whether
 *   it is locked for a missing permission (whatever else locks it), and the reason to show,
 *   or '' for none.
 */
export const useFieldLock = ({
  activeDisabled = false,
  disabled = false,
  noPermissionDisabled = false,
  noAccessDisabled = false,
}) => {
  // The permission of the field's area, by default the survey content
  const hasSurveyUpdatePermission = useAreaUpdatePermission()

  const isPermissionDisabled =
    (noPermissionDisabled && !hasSurveyUpdatePermission) || noAccessDisabled
  const isDisabled = !!(activeDisabled || disabled || isPermissionDisabled)
  const isReadOnly = !!isPermissionDisabled && !activeDisabled && !disabled
  // Deactivating the survey wouldn't unlock it: A missing permission comes first
  const toolTip = isPermissionDisabled
    ? getTooltipMessages().NO_PERMISSION
    : activeDisabled
      ? getTooltipMessages().ACTIVE_DISABLED
      : ''

  // Action buttons (upload, reset) are hidden for this, not just disabled
  const isPermissionLocked = !!isPermissionDisabled

  return { isDisabled, isReadOnly, isPermissionLocked, toolTip }
}
