import React from 'react'

import { queryClient } from 'queryClient'
import {
  Toast,
  getSiteUrl,
  ACCESS_MODES,
  SURVEY_ARCHIVES_QUERY_KEY_PREFIX,
  ARCHIVE_BASE_TABLE_TOKENS,
} from 'helpers'
import { format } from 'util'
import { ExclamationIcon, GlobalIcon, LockIcon } from 'components/icons'

export const SURVEY_ARCHIVED_TOKENS_QUERY_KEY = `${SURVEY_ARCHIVES_QUERY_KEY_PREFIX}${ARCHIVE_BASE_TABLE_TOKENS}`

/**
 * Returns access mode options for the survey
 */
export const getSurveyAccessModeOptions = () => ({
  open: {
    label: t('Anyone with link'),
    key: 'open',
    value: ACCESS_MODES.OPEN_TO_ALL,
    description: t('Anyone with the link to this survey can access.'),
    icon: <GlobalIcon className="me-2" />,
  },
  closed: {
    label: t('Link with access code'),
    key: 'closed',
    value: ACCESS_MODES.CLOSED,
    description: t(
      'Only participants with a personalized link or a general link with access code can access.'
    ),
    icon: <LockIcon className="me-2" />,
  },
})

/**
 * Opens the participants page
 */
const navigateToParticipants = (surveyId) => {
  const tokensListCorePath = getSiteUrl(
    `/admin/tokens/sa/index/surveyid/${surveyId}`
  )
  window.open(tokensListCorePath, '_self')
}

const getAccessModeChangeMessage = ({
  survey,
  isSwitchingToClosed,
  isSwitchingToOpen,
  hasAccessTokens,
  hasArchivedAccessTokens,
}) => {
  const surveyId = survey.sid
  const hasAccessTokensTables = survey.hasTokens

  if (
    isSwitchingToClosed &&
    !hasAccessTokensTables &&
    hasArchivedAccessTokens
  ) {
    const message = format(
      t(
        'You do not have participants yet. Create or restore archived participants under %sparticipants%s'
      ),
      '<span class="grape-link">',
      '</span>'
    )

    return (
      <p
        data-testid="toast-no-participants-closed-mode"
        dangerouslySetInnerHTML={{ __html: message }}
        onClick={(e) => {
          if (e.target.classList.contains('grape-link')) {
            navigateToParticipants(surveyId)
          }
        }}
      />
    )
  } else if (isSwitchingToOpen && hasAccessTokens) {
    const message = format(
      t(
        'You still have a participants list for your survey. You can remove it under %sparticipants%s'
      ),
      '<span class="grape-link">',
      '</span>'
    )

    return (
      <p
        data-testid="toast-open-mode-with-participants"
        dangerouslySetInnerHTML={{ __html: message }}
        onClick={(e) => {
          if (e.target.classList.contains('grape-link')) {
            navigateToParticipants(surveyId)
          }
        }}
      />
    )
  }

  return null
}

const checkHasAccessTokens = () => {
  const surveyTokens =
    queryClient.getQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY]) || {}
  return Object.values(surveyTokens).some((token) => {
    const { types = [], timestamp = 0, hastokens = false } = token
    return types.length === 0 && timestamp === 0 && hastokens
  })
}

const checkHasAccessArchivedTokens = () => {
  const surveyArchivedTokens =
    queryClient.getQueryData([SURVEY_ARCHIVED_TOKENS_QUERY_KEY]) || {}
  return Object.values(surveyArchivedTokens).some((token) => {
    const { types = [], count = 0 } = token
    return types.includes(ARCHIVE_BASE_TABLE_TOKENS) && count > 0
  })
}

/**
 * Handles change of survey access mode
 * @param {Object} params The survey, the modes and the callbacks of the change.
 * @param {boolean} [params.showMessage=true] Whether to show the hint about
 *   the participants, e.g. not when only a queued switch is taken back.
 * @param {boolean} [params.restoredHasTokens] Whether the survey had a
 *   participant table before the queued switch that is taken back: It has
 *   it again, as nothing changed on the server.
 * @returns {boolean} Whether the switch is shown: Not if the save queue
 *   refused it, e.g. without the permission it needs.
 */
export const handleSurveyAccessModeChange = ({
  survey,
  currentSurveyAccessMode,
  newAccessMode,
  onSurveyAccessModeChange,
  setSelectedAccessMode,
  createBufferOperation,
  addToBuffer,
  update,
  showMessage = true,
  restoredHasTokens,
}) => {
  const isSwitchingToClosed = newAccessMode.value === ACCESS_MODES.CLOSED
  const isSwitchingToOpen = newAccessMode.value === ACCESS_MODES.OPEN_TO_ALL
  const hasAccessTokens = checkHasAccessTokens()
  const hasArchivedAccessTokens = checkHasAccessArchivedTokens()

  if (!newAccessMode || newAccessMode.value === currentSurveyAccessMode) {
    return false
  }

  const operation = createBufferOperation(survey.sid).accessMode().update({
    accessMode: newAccessMode.value,
  })

  // Refused, e.g. without the permission: The survey keeps its access mode
  // on the server, so the screen keeps it as well
  if (addToBuffer(operation) === false) {
    return false
  }

  onSurveyAccessModeChange(newAccessMode.value)
  setSelectedAccessMode(newAccessMode.key)
  survey.access_mode = newAccessMode.value

  const message = getAccessModeChangeMessage({
    survey,
    isSwitchingToClosed,
    isSwitchingToOpen,
    hasAccessTokens,
    hasArchivedAccessTokens,
  })

  if (restoredHasTokens !== undefined) {
    survey.hasTokens = restoredHasTokens
  } else if (isSwitchingToClosed && !survey.hasTokens) {
    survey.hasTokens = true
  } else if (isSwitchingToOpen && !hasAccessTokens) {
    survey.hasTokens = false
  }

  update({ ...survey })

  if (message && showMessage) {
    Toast({
      message,
      'position': 'top-center',
      'className': 'generic-toast yellow-left-mark mt-2',
      'leftIcon': (
        <ExclamationIcon className="fill-current text-white rounded-circle bg-dark me-1" />
      ),
      'data-testid': 'toast-access-mode-changed',
    })
  }

  return true
}
