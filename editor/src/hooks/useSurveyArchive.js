import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { getApiUrl, STATES, SURVEY_ARCHIVES_QUERY_KEY_PREFIX } from 'helpers'
import { SurveyArchiveService } from 'services'

import useAuth from './useAuth'
import { useAppState } from './useAppState'

/**
 * Splits a survey's archives into what the activation offers.
 * @param {Object[]} allArchives All archives of the survey, newest first.
 * @returns {{surveyArchives: Object[], hasArchivedParticipants: boolean}} The
 *   response archives that can be restored, and whether a participant table
 *   is archived.
 */
const getArchiveInfo = (allArchives = []) => ({
  // The response archives that can be restored
  surveyArchives: allArchives.filter(
    (archive) => archive.newformat && archive.count > 0
  ),
  // Restoring responses also restores the latest archived participant table,
  // which may be archived on its own, without responses
  hasArchivedParticipants: allArchives.some((archive) =>
    archive.types?.includes('tokens')
  ),
})

/**
 * Returns whether the cached archive lookup of a survey found an archived
 * participant table. Without a lookup, none is known.
 * @param {number|string} sid The survey's id.
 * @returns {boolean} Whether a participant table is archived.
 */
export const getCachedHasArchivedParticipants = (sid) =>
  queryClient
    .getQueriesData({ queryKey: [STATES.SURVEY_ARCHIVES] })
    .some(
      ([queryKey, archives]) =>
        String(queryKey[1]) === String(sid) &&
        getArchiveInfo(archives).hasArchivedParticipants
    )

/**
 * Loads the survey's archives. Only users who may activate the survey look
 * them up: Only the activation offers them, and the server refuses the lookup
 * to most other users.
 * @param {number|string} sid The survey's id.
 * @returns {Object} The restorable response archives, whether a participant
 *   table is archived, and functions to load the archives.
 */
export const useSurveyArchive = (sid) => {
  const auth = useAuth()

  const surveyArchiveService = useMemo(() => {
    return new SurveyArchiveService(auth, sid, getApiUrl())
  }, [auth, sid])

  const [hasActivationPermission] = useAppState(
    STATES.HAS_SURVEY_ACTIVATION_PERMISSION
  )
  // The demo has no server to look the archives up on
  const isLookupEnabled =
    !!sid && !process.env.REACT_APP_DEMO_MODE && !!hasActivationPermission

  // All archives of the survey, newest first. A failed lookup is an error,
  // not an empty list, so it is never taken for a survey without archives.
  const {
    data: allArchives,
    isSuccess,
    isFetching,
    refetch,
  } = useQuery({
    queryKey: [STATES.SURVEY_ARCHIVES, sid],
    queryFn: async ({ signal }) => {
      const archives = await surveyArchiveService.getSurveyArchives(
        sid,
        signal,
        true
      )
      const archivesArray = Array.isArray(archives) ? archives : []
      return archivesArray.sort((a, b) => b.timestamp - a.timestamp)
    },
    enabled: isLookupEnabled,
    retry: false,
    staleTime: Infinity,
    // Kept also while nothing shows it: The buffer checks the restore
    // permissions against it
    gcTime: Infinity,
  })

  const { surveyArchives, hasArchivedParticipants } = useMemo(
    () => getArchiveInfo(allArchives),
    [allArchives]
  )

  /**
   * Returns the archives of a successful lookup, and looks them up first if
   * none succeeded yet. Waits for a lookup that is still running, e.g. the
   * refresh after a deactivation, so its archives are not missed.
   * @returns {Promise<{surveyArchives: Object[], hasArchivedParticipants: boolean}|null>}
   *   The archives, or null when they could not be loaded.
   */
  const loadSurveyArchives = async () => {
    if (!isLookupEnabled) {
      return getArchiveInfo([])
    }
    if (isSuccess && !isFetching) {
      return { surveyArchives, hasArchivedParticipants }
    }
    // Joins a running lookup instead of starting another one
    const result = await refetch({ cancelRefetch: false })

    return result.isSuccess ? getArchiveInfo(result.data) : null
  }

  const fetchFilteredSurveyArchivesByBase = async (
    sid,
    baseTable = 'tokens',
    signal
  ) => {
    if (!sid) return []

    try {
      const response = await surveyArchiveService.getSurveyArchivesByBaseTable(
        sid,
        baseTable,
        signal
      )

      const archivesArray = Array.isArray(response)
        ? response
        : Object.values(response || {})

      const filteredArchives = archivesArray.sort(
        (a, b) => b.timestamp - a.timestamp
      )
      const SURVEY_ARCHIVED_TOKENS_QUERY_KEY = `${SURVEY_ARCHIVES_QUERY_KEY_PREFIX}${baseTable}`

      queryClient.setQueryData(
        [SURVEY_ARCHIVED_TOKENS_QUERY_KEY],
        filteredArchives
      )
      return filteredArchives
    } catch (error) {
      return []
    }
  }

  return {
    surveyArchives,
    hasArchivedParticipants,
    // TanStack Query's refetch also runs a disabled lookup: The activation
    // refreshes the archives on every load, also for users who may not see them
    fetchSurveyArchives: () =>
      isLookupEnabled ? refetch() : Promise.resolve(undefined),
    loadSurveyArchives,
    fetchFilteredSurveyArchivesByBase,
  }
}
