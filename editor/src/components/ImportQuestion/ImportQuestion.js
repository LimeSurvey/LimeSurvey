import { useMemo, useRef } from 'react'

import {
  useAppState,
  useBuffer,
  useFocused,
  useQuestionImportService,
  useSurvey,
  useSurveyRequestTimestamp,
} from 'hooks'
import { getQuestionById, STATES } from 'helpers'
import { focusQuestionInserterOpener } from 'components/Survey/AddQuestion/AddQuestion'

import { ImportQuestionModal } from './ImportQuestionModal'
import {
  showQuestionImportSuccess,
  showQuestionImportWarnings,
} from './importQuestionNotifications'

const isSavedGroup = (group) => Number.isInteger(Number(group?.gid))

/**
 * Moves the keyboard focus to a question of the survey.
 * @param {number} qid The id of the question.
 * @returns {boolean} Whether the question was found.
 */
const focusQuestion = (qid) => {
  const element = document.getElementById(`${qid}-question`)
  if (!element) {
    return false
  }
  element.setAttribute('tabindex', '-1')
  element.addEventListener('blur', () => element.removeAttribute('tabindex'), {
    once: true,
  })
  element.focus({ preventScroll: true })
  return true
}

/**
 * Opens the question import dialog when the question inserter asks for it.
 * @param {Object} props Component properties.
 * @param {number} props.surveyId The id of the survey to import into.
 * @returns {JSX.Element} The dialog.
 */
export const ImportQuestion = ({ surveyId }) => {
  const { survey, language, fetchSurvey } = useSurvey(surveyId)
  const { operationsBuffer } = useBuffer()
  const { groupIndex, setFocused } = useFocused()
  const { clearSurveyRequestTimestamp } = useSurveyRequestTimestamp()
  const questionImportService = useQuestionImportService()
  const [isImportingQuestion, setIsImportingQuestion] = useAppState(
    STATES.IS_IMPORTING_QUESTION,
    false,
    { meta: { persist: false } }
  )
  const [inserterOpener, setInserterOpener] = useAppState(
    STATES.QUESTION_INSERTER_OPENER,
    null,
    { meta: { persist: false } }
  )
  const [clickedQuestionGroupIndex] = useAppState(
    STATES.CLICKED_QUESTION_GROUP_INDEX,
    0
  )
  const [isPatchSurveyRunning] = useAppState(
    STATES.IS_PATCH_SURVEY_RUNNING,
    false
  )
  const [siteSettings = {}] = useAppState(STATES.SITE_SETTINGS, {})
  const importedQuestionId = useRef(null)

  const questionGroups = survey?.questionGroups ?? []
  const groupOptions = useMemo(
    () =>
      questionGroups.filter(isSavedGroup).map((group) => ({
        value: Number(group.gid),
        label: group.l10ns?.[language]?.groupName || String(group.gid),
      })),
    [questionGroups, language]
  )
  const targetGroup =
    questionGroups[clickedQuestionGroupIndex ?? groupIndex ?? 0]
  const defaultGroupId = isSavedGroup(targetGroup)
    ? Number(targetGroup.gid)
    : null

  const close = () => setIsImportingQuestion(false)

  const handleImported = async ({ newqid, importwarnings }) => {
    try {
      clearSurveyRequestTimestamp(surveyId)
      const data = await fetchSurvey(surveyId)
      const { question, groupIndex, questionIndex } = getQuestionById(
        newqid,
        data?.survey
      )
      if (question) {
        importedQuestionId.current = question.qid
        setFocused(question, groupIndex, questionIndex)
      }
    } catch {
      // The question is saved: It shows with the next reload of the survey
    }
    if (importwarnings?.length) {
      showQuestionImportWarnings(importwarnings)
    }
    showQuestionImportSuccess()
    close()
  }

  const returnFocus = () => {
    const qid = importedQuestionId.current
    importedQuestionId.current = null
    if (!qid || !focusQuestion(qid)) {
      focusQuestionInserterOpener(inserterOpener)
    }
    setInserterOpener(null)
  }

  return (
    <ImportQuestionModal
      show={!!isImportingQuestion}
      groupOptions={groupOptions}
      defaultGroupId={defaultGroupId}
      maxFileSize={siteSettings.maximumFileUploadSize}
      isWaitingForSave={!operationsBuffer.isEmpty() || !!isPatchSurveyRunning}
      onImport={(options) =>
        questionImportService.importQuestion({ ...options, surveyId })
      }
      onImported={handleImported}
      onHide={close}
      onExited={returnFocus}
    />
  )
}
