import { createContext, useContext } from 'react'

// From the hooks barrel, as the field components did, so tests mocking it apply
import { useAppState } from 'hooks'
import { STATES } from 'helpers/constants/constants'

// Fields outside an area belong to the survey content (questions, groups)
const PermissionAreaContext = createContext(STATES.HAS_SURVEY_UPDATE_PERMISSION)

/**
 * Marks an area of the editor that the given permission unlocks, e.g. the
 * survey settings or the survey texts. Fields inside it lock themselves by
 * that permission instead of the survey content permission.
 * @param {Object} props Component properties.
 * @param {string} props.permission The app state key of the area's permission, from STATES.
 * @param {React.ReactNode} props.children The area's content.
 * @returns {JSX.Element} The area.
 */
export const PermissionArea = ({ permission, children }) => (
  <PermissionAreaContext.Provider value={permission}>
    {children}
  </PermissionAreaContext.Provider>
)

/**
 * Returns whether the current user may change the fields of the enclosing area.
 * @returns {boolean|undefined} The area's update permission, undefined while not loaded.
 */
export const useAreaUpdatePermission = () => {
  const permission = useContext(PermissionAreaContext)
  const [hasPermission] = useAppState(permission)

  return hasPermission
}
