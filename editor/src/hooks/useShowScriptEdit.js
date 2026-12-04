import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'

import { getApiUrl, STATES } from 'helpers'
import { UserSettingsService } from 'services'

import useAuth from './useAuth'

const SHOW_SCRIPT_EDIT_SETTING = 'showScriptEdit'

/**
 * Whether the user wants to edit question scripts: The "Show script field"
 * setting of the personal settings, as in the classic question editor.
 * A setting that was never saved counts as on, like the classic default.
 * Loaded once and shared by all questions.
 *
 * @returns {boolean}
 */
export const useShowScriptEdit = () => {
  const auth = useAuth()

  const userSettingsService = useMemo(
    () => new UserSettingsService(auth, getApiUrl()),
    [auth]
  )

  const { data: showScriptEdit = false } = useQuery({
    queryKey: [STATES.SHOW_SCRIPT_EDIT],
    queryFn: async () => {
      const response = await userSettingsService.getUserSettingByName(
        SHOW_SCRIPT_EDIT_SETTING
      )

      // A failed request comes back as an object with httpStatus: 404 is a
      // setting that was never saved, other errors hide the script editor
      if (response?.httpStatus !== undefined) {
        return response.httpStatus === 404
      }

      return String(response) !== '0'
    },
    enabled: process.env.REACT_APP_DEMO_MODE !== 'true',
    staleTime: Infinity,
    cacheTime: Infinity,
  })

  return showScriptEdit
}
