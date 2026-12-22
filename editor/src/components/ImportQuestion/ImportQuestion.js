import { useMemo } from 'react'

import {
  useAppState,
  useBuffer,
  useFocused,
  useQuestionImportService,
  useSurvey,
} from 'hooks'
import { STATES } from 'helpers'
import { focusQuestionInserterOpener } from 'components/Survey/AddQuestion/AddQuestion'

import { ImportQuestionModal } from './ImportQuestionModal'

const isSavedGroup = (group) => Number.isInteger(Number(group?.gid))

/**
 * Opens the question import dialog when the question inserter asks for it.
 * @param {Object} props Component properties.
 * @param {number} props.surveyId The id of the survey to import into.
 * @returns {JSX.Element} The dialog.
 */
export const ImportQuestion = ({ surveyId }) => {
  const { survey, language } = useSurvey(surveyId)
  const { operationsBuffer } = useBuffer()
  const { groupIndex } = useFocused()
  const questionImportService = useQuestionImportService()
  const [isImportingQuestion, setIsImportingQuestion] = useAppState(
    STATES.IS_IMPORTING_QUESTION,
    false
  )
  const [inserterOpener, setInserterOpener] = useAppState(
    STATES.QUESTION_INSERTER_OPENER,
    null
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

  const returnFocus = () => {
    focusQuestionInserterOpener(inserterOpener)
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
      onImported={close}
      onHide={close}
      onExited={returnFocus}
    />
  )
}
