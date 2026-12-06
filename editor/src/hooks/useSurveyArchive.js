import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'

import { queryClient } from 'queryClient'
import { getApiUrl, STATES, SURVEY_ARCHIVES_QUERY_KEY_PREFIX } from 'helpers'
import { SurveyArchiveService } from 'services'

import useAuth from './useAuth'

export const useSurveyArchive = (sid) => {
  const auth = useAuth()

  const surveyArchiveService = useMemo(() => {
    return new SurveyArchiveService(auth, sid, getApiUrl())
  }, [auth, sid])

  // All archives of the survey, newest first
  const { data: allArchives, refetch } = useQuery({
    queryKey: [STATES.SURVEY_ARCHIVES, sid],
    queryFn: async ({ signal }) => {
      const archives = await surveyArchiveService.getSurveyArchives(sid, signal)
      const archivesArray = Array.isArray(archives) ? archives : []
      return archivesArray.sort((a, b) => b.timestamp - a.timestamp)
    },
    enabled: !!sid && !process.env.REACT_APP_DEMO_MODE,
    initialData: [],
    staleTime: Infinity,
    cacheTime: Infinity,
  })

  // The response archives that can be restored
  const surveyArchives = useMemo(
    () =>
      (allArchives || []).filter(
        (archive) => archive.newformat && archive.count > 0
      ),
    [allArchives]
  )

  // Restoring responses also restores the latest archived participant table,
  // which may be archived on its own, without responses
  const hasArchivedParticipants = useMemo(
    () =>
      (allArchives || []).some((archive) => archive.types?.includes('tokens')),
    [allArchives]
  )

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
    fetchSurveyArchives: refetch,
    fetchFilteredSurveyArchivesByBase,
  }
}
