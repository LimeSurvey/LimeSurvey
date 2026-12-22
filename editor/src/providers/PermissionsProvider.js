import { useEffect, useRef, useState } from 'react'
import { useParams, useLocation } from 'react-router-dom'

import { useAppState, useAuth, useCanViewResults, useUserService } from 'hooks'
import { STATES } from 'helpers'
import { EFFECTIVE_PERMISSION_STATES } from 'helpers/constants/constants'
import { queryClient } from 'queryClient'
import {
  markSurveyPermissionsHashOutdated,
  rememberLoadedPermissionsHash,
} from 'helpers/surveyPermissionsHash'

/**
 * Sets the app states of the effective permissions, all false while none are loaded.
 * @param {Object|undefined} effective The effective permissions of the permissions endpoint.
 * @returns {void}
 */
const setEffectivePermissionStates = (effective) => {
  Object.entries(EFFECTIVE_PERMISSION_STATES).forEach(([flag, state]) => {
    queryClient.setQueryData(['appState', state], !!effective?.[flag])
  })
}

/**
 * Gives the demo every permission: It has no server to load them from, and
 * saves nothing.
 * @param {Object} props Component properties.
 * @param {JSX.Element} props.children The demo editor.
 * @returns {JSX.Element} The children.
 */
export const DemoPermissionsProvider = ({ children }) => {
  // Set before the first render of the children, so no field shows as locked
  useState(() =>
    setEffectivePermissionStates(
      Object.fromEntries(
        Object.keys(EFFECTIVE_PERMISSION_STATES).map((flag) => [flag, true])
      )
    )
  )

  return children
}

export const PermissionsProvider = ({ children }) => {
  const auth = useAuth()
  const { surveyId } = useParams()
  const { pathname } = useLocation()
  const userService = useUserService()
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const canViewResults = useCanViewResults()
  const [permissions, setPermissions] = useAppState(
    STATES.USER_PERMISSIONS,
    null
  )
  // Not kept across page loads: A request only reloads the permissions once
  const [permissionsReloadRequest] = useAppState(
    STATES.PERMISSIONS_RELOAD_REQUEST,
    null,
    { meta: { persist: false } }
  )
  // A request made before this provider mounted is already covered by the
  // permissions it loads on mount
  const handledReloadRequestRef = useRef(permissionsReloadRequest)
  // The load and the reload may overlap, e.g. when a sign-in refresh loads
  // again while an access mode switch is saved: Each request is numbered, and
  // an answer is only applied if no newer one was applied already
  const requestCountRef = useRef(0)
  const appliedRequestRef = useRef(0)

  /**
   * Applies the permissions of a request, unless a newer request's were applied.
   * The permission states are set right away, so no render uses those of
   * another survey.
   * @param {number} request The number of the request.
   * @param {Object} permissions The global, survey and effective permissions.
   * @param {string} forSurveyId The survey the permissions were loaded for.
   * @param {string|undefined} permissionsHash The fingerprint of these
   *   permissions: The survey checks are compared with it.
   * @returns {void}
   */
  const applyPermissions = (
    request,
    permissions,
    forSurveyId,
    permissionsHash
  ) => {
    if (request < appliedRequestRef.current) {
      return
    }
    appliedRequestRef.current = request
    rememberLoadedPermissionsHash(forSurveyId, permissionsHash)
    // A newer load succeeded: An earlier failure no longer applies
    setError(null)
    setEffectivePermissionStates(permissions.effective)
    setPermissions({ ...permissions, surveyId: forSurveyId })
  }

  // Fetch permissions if we have auth token but no permissions yet
  useEffect(() => {
    const controller = new AbortController()
    const request = ++requestCountRef.current
    setPermissions(null)
    setError(null)
    userService
      .getUserPermissions(surveyId, controller.signal)
      .then(
        ({ permissions: { global, survey, effective }, permissionsHash }) => {
          if (controller.signal.aborted) {
            return
          }
          applyPermissions(
            request,
            { global, survey, effective },
            surveyId,
            permissionsHash
          )
        }
      )
      .catch(() => {
        // A newer request loaded the permissions already
        if (controller.signal.aborted || request < appliedRequestRef.current) {
          return
        }
        setError(
          t('Failed to load permissions. Please try again or contact support.')
        )
        setLoading(false)
      })

    return () => controller.abort()
  }, [auth?.token, surveyId])

  // Reloads the permissions in the background, e.g. after deleting the
  // participant table changed what the user may export: The editor stays
  // shown, and the loaded permissions are kept if the reload fails
  useEffect(() => {
    if (
      !permissionsReloadRequest ||
      permissionsReloadRequest === handledReloadRequestRef.current
    ) {
      return
    }
    handledReloadRequestRef.current = permissionsReloadRequest
    const controller = new AbortController()
    const request = ++requestCountRef.current
    userService
      .getUserPermissions(surveyId, controller.signal)
      .then(
        ({ permissions: { global, survey, effective }, permissionsHash }) => {
          if (!controller.signal.aborted) {
            applyPermissions(
              request,
              { global, survey, effective },
              surveyId,
              permissionsHash
            )
          }
        }
      )
      // Tried again with the next survey check, if it found them changed
      .catch(() => markSurveyPermissionsHashOutdated(surveyId))

    // Aborted as well when the load above starts again, e.g. on a survey
    // switch: A late reload would replace the new survey's permissions
    return () => controller.abort()
  }, [permissionsReloadRequest, auth?.token, surveyId])

  useEffect(() => {
    // Resolved by the backend, incl. survey group inheritance. Cleared while
    // the permissions are reset.
    setEffectivePermissionStates(permissions?.effective)

    if (permissions) {
      setLoading(false)
    }
  }, [permissions])

  // Checked first: After a failed request, permissions stay null
  if (error) {
    return (
      <div className="d-flex vh-100 flex-column justify-content-center align-items-center text-danger">
        <h1>{error}</h1>
      </div>
    )
  }

  // Also while the loaded permissions are those of another survey, until the
  // open survey's load answers
  const isOtherSurvey =
    !!permissions && String(permissions.surveyId) !== String(surveyId)
  if (loading || !permissions || isOtherSurvey) {
    return (
      <>
        <div className="d-flex vh-100 flex-column justify-content-center align-items-center">
          <span
            style={{ width: 48, height: 48 }}
            className="loader mb-4"
          ></span>
          <h1>{t('Checking permissions...')}</h1>
        </div>
      </>
    )
  }

  const noPermission = (
    <h1 className="d-flex vh-100 justify-content-center align-items-center">
      {t(`You don't have permission to access this page.`)}
    </h1>
  )

  // The results pages show responses: Reading the survey isn't enough
  if (pathname.startsWith('/responses/')) {
    return canViewResults ? children : noPermission
  }

  // Read from the loaded permissions, not from an effect, so the first render
  // after a load already uses them. surveyUpdate: The user may change at least
  // one area of the survey
  if (
    permissions.effective?.surveyRead ||
    permissions?.effective?.surveyUpdate ||
    surveyId === '-1'
  ) {
    return children
  }

  return noPermission
}
